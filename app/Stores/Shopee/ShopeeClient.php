<?php

namespace App\Stores\Shopee;

use App\Exceptions\IntegrationException;
use App\Services\Logging\IntegrationLogger;
use App\Support\Settings;
use Illuminate\Support\Facades\Http;

/**
 * Cliente da Shopee Affiliate Open API (GraphQL).
 * Assinatura: SHA256(AppId + Timestamp + Payload + Secret).
 */
class ShopeeClient
{
    public function __construct(protected string $appId, protected string $secret)
    {
    }

    public static function platform(): self
    {
        $appId = (string) Settings::get('shopee.app_id');
        $secret = (string) Settings::get('shopee.secret');
        if ($appId === '' || $secret === '') {
            throw new IntegrationException('Credenciais da Shopee da plataforma não configuradas (ADM → Configurações).');
        }
        return new self($appId, $secret);
    }

    public function query(string $query, array $variables = [], string $action = 'query', int $attempt = 1): array
    {
        $payload = json_encode(['query' => $query, 'variables' => (object) $variables], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $timestamp = time();
        $signature = hash('sha256', $this->appId . $timestamp . $payload . $this->secret);

        $endpoint = config('ofertas.shopee.endpoint');
        $log = IntegrationLogger::begin('shopee', $action, $endpoint, ['variables' => $variables, 'app_id' => $this->appId]);

        try {
            $response = Http::timeout(30)
                ->withHeaders([
                    'Authorization' => "SHA256 Credential={$this->appId}, Timestamp={$timestamp}, Signature={$signature}",
                    'Content-Type' => 'application/json',
                ])
                ->withBody($payload, 'application/json')
                ->post($endpoint);
        } catch (\Throwable $e) {
            $log->fail('Sem conexão: ' . $e->getMessage());
            throw new IntegrationException('Não foi possível conectar à Shopee: ' . $e->getMessage(), false, $e);
        }

        $json = $response->json() ?? [];
        if (!empty($json['errors'])) {
            $err = $json['errors'][0];
            $code = $err['extensions']['code'] ?? null;
            $msg = $err['message'] ?? 'erro desconhecido';
            // 10020 = assinatura/credencial inválida, 10031 = sem permissão
            $auth = in_array($code, [10020, 10031, 10035], true) || str_contains(strtolower($msg), 'signature') || str_contains(strtolower($msg), 'credential');
            $log->fail("[{$code}] {$msg}", $response->status(), $json['errors']);
            // 10000 = "System Error" passageiro da Shopee: tenta de novo até 2 vezes
            if ($code === 10000 && $attempt < 3) {
                usleep(800000 * $attempt);
                return $this->query($query, $variables, $action, $attempt + 1);
            }
            throw new IntegrationException($auth ? 'App ID ou Secret da Shopee inválidos (ou Open API não liberada na conta).' : "Shopee recusou a requisição: {$msg}", $auth);
        }
        if (!$response->successful()) {
            $log->fail('HTTP ' . $response->status(), $response->status(), $response->body());
            throw new IntegrationException('Shopee respondeu HTTP ' . $response->status());
        }
        $log->ok($response->status(), $this->summarize($json['data'] ?? []));
        return $json['data'] ?? [];
    }

    /**
     * @param array{keyword?:string, sortType?:int, page?:int, limit?:int, itemId?:int, shopId?:int, productCatId?:int} $args
     *  sortType: 1 relevância, 2 mais vendidos, 3 maior preço, 4 menor preço, 5 maior comissão
     */
    public function productOffers(array $args): array
    {
        $params = [];
        $types = ['keyword' => 'String', 'sortType' => 'Int', 'page' => 'Int', 'limit' => 'Int', 'itemId' => 'Int64', 'shopId' => 'Int64', 'productCatId' => 'Int'];
        $defs = [];
        foreach ($args as $k => $v) {
            if ($v === null || !isset($types[$k])) {
                continue;
            }
            $defs[] = "\${$k}: {$types[$k]}";
            $params[] = "{$k}: \${$k}";
        }
        $defsStr = $defs ? '(' . implode(', ', $defs) . ')' : '';
        $paramsStr = $params ? '(' . implode(', ', $params) . ')' : '';

        $query = <<<GQL
query ProductOffers{$defsStr} {
  productOfferV2{$paramsStr} {
    nodes {
      itemId
      productName
      productLink
      offerLink
      imageUrl
      price
      priceMin
      priceMax
      priceDiscountRate
      commissionRate
      ratingStar
      sales
      shopName
      productCatIds
      periodEndTime
    }
    pageInfo { page limit hasNextPage }
  }
}
GQL;
        $data = $this->query($query, array_filter($args, fn ($v) => $v !== null), 'product_offers');
        return $data['productOfferV2'] ?? ['nodes' => [], 'pageInfo' => ['hasNextPage' => false]];
    }

    public function generateShortLink(string $originUrl, array $subIds = []): string
    {
        // A API declara subIds como [String!]: a variável precisa ter o mesmo tipo, senão a Shopee recusa.
        $subIds = array_values(array_filter(array_map(fn ($s) => preg_replace('/[^A-Za-z0-9]/', '', (string) $s), $subIds)));
        if ($subIds) {
            $query = 'mutation GenLink($originUrl: String!, $subIds: [String!]) { generateShortLink(input: {originUrl: $originUrl, subIds: $subIds}) { shortLink } }';
            $vars = ['originUrl' => $originUrl, 'subIds' => $subIds];
        } else {
            $query = 'mutation GenLink($originUrl: String!) { generateShortLink(input: {originUrl: $originUrl}) { shortLink } }';
            $vars = ['originUrl' => $originUrl];
        }
        $data = $this->query($query, $vars, 'generate_link');
        $link = $data['generateShortLink']['shortLink'] ?? null;
        if (!$link) {
            throw new IntegrationException('Shopee não devolveu o link curto.');
        }
        return $link;
    }

    /**
     * Relatório de conversões (vendas) do afiliado. Janela máxima da Shopee: ~3 meses.
     * utmContent traz os subIds usados no link (ex.: "g12").
     */
    public function conversionReport(int $startTs, int $endTs, ?string $scrollId = null, int $limit = 500): array
    {
        $query = <<<'GQL'
query Conversions($purchaseTimeStart: Int64, $purchaseTimeEnd: Int64, $scrollId: String, $limit: Int) {
  conversionReport(purchaseTimeStart: $purchaseTimeStart, purchaseTimeEnd: $purchaseTimeEnd, scrollId: $scrollId, limit: $limit) {
    nodes {
      conversionId
      purchaseTime
      clickTime
      totalCommission
      utmContent
      orders {
        orderId
        orderStatus
        items { itemId itemName itemPrice qty actualAmount itemTotalCommission }
      }
    }
    pageInfo { limit hasNextPage scrollId }
  }
}
GQL;
        $vars = array_filter([
            'purchaseTimeStart' => $startTs,
            'purchaseTimeEnd' => $endTs,
            'scrollId' => $scrollId,
            'limit' => $limit,
        ], fn ($v) => $v !== null);
        $data = $this->query($query, $vars, 'conversion_report');
        return $data['conversionReport'] ?? ['nodes' => [], 'pageInfo' => ['hasNextPage' => false]];
    }

    /** Resumo da resposta para o log (evita gravar 50 produtos inteiros). */
    protected function summarize(array $data): array
    {
        foreach ($data as $key => $value) {
            if (isset($value['nodes']) && is_array($value['nodes'])) {
                $data[$key] = [
                    'nodes' => count($value['nodes']),
                    'first' => $value['nodes'][0]['productName'] ?? $value['nodes'][0]['conversionId'] ?? null,
                    'pageInfo' => $value['pageInfo'] ?? null,
                ];
            }
        }
        return $data;
    }
}
