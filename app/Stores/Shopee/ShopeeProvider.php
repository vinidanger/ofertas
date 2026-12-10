<?php

namespace App\Stores\Shopee;

use App\Contracts\StoreProvider;
use App\Exceptions\IntegrationException;
use App\Models\Product;
use App\Models\StoreConnection;
use App\Support\RawOffer;
use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;

class ShopeeProvider implements StoreProvider
{
    public function key(): string
    {
        return 'shopee';
    }

    public function collect(): iterable
    {
        $client = ShopeeClient::platform();
        $keywords = array_filter(array_map('trim', explode(',', (string) Settings::get('shopee.collect_keywords', ''))));
        if (!$keywords) {
            $keywords = [null]; // sem palavra-chave = ranking geral
        }
        $pages = max(1, (int) Settings::get('shopee.collect_pages', 3));

        foreach ($keywords as $keyword) {
            // mais vendidos e maior comissão
            foreach ([2, 5] as $sortType) {
                for ($page = 1; $page <= $pages; $page++) {
                    $result = $client->productOffers(['keyword' => $keyword, 'sortType' => $sortType, 'page' => $page, 'limit' => 50]);
                    foreach ($result['nodes'] ?? [] as $node) {
                        if ($offer = $this->mapNode($node, 'shopee_api')) {
                            yield $offer;
                        }
                    }
                    if (empty($result['pageInfo']['hasNextPage'])) {
                        break;
                    }
                    usleep(300_000);
                }
            }
        }
    }

    public function mapNode(array $node, string $source): ?RawOffer
    {
        if (empty($node['itemId']) || empty($node['productLink'])) {
            return null;
        }
        $price = (float) ($node['priceMin'] ?? $node['price'] ?? 0);
        if ($price <= 0) {
            return null;
        }
        $rate = (float) ($node['priceDiscountRate'] ?? 0); // inteiro em %
        $original = $rate > 0 && $rate < 100 ? round($price / (1 - $rate / 100), 2) : null;

        return new RawOffer(
            storeKey: 'shopee',
            externalId: (string) $node['itemId'],
            title: trim((string) ($node['productName'] ?? '')),
            url: $this->cleanUrl((string) $node['productLink']),
            price: $price,
            originalPrice: $original,
            imageUrl: $node['imageUrl'] ?? null,
            category: isset($node['productCatIds'][0]) ? (string) end($node['productCatIds']) : null,
            rating: isset($node['ratingStar']) ? (float) $node['ratingStar'] : null,
            salesCount: isset($node['sales']) ? (int) $node['sales'] : null,
            commissionRate: isset($node['commissionRate']) ? round((float) $node['commissionRate'] * 100, 2) : null,
            source: $source,
            // a Shopee usa 31/12/2999 para "sem prazo"; data além de 2 anos = sem validade (o banco não aceita após 2038)
            expiresAt: !empty($node['periodEndTime']) && (int) $node['periodEndTime'] < now()->addYears(2)->timestamp
                ? Carbon::createFromTimestamp((int) $node['periodEndTime']) : null,
        );
    }

    public function affiliateLink(StoreConnection $connection, Product $product, string $subId = ''): string
    {
        return $this->clientFor($connection)->generateShortLink($product->url, $subId !== '' ? [$subId] : []);
    }

    public function refresh(Product $product): ?RawOffer
    {
        $result = ShopeeClient::platform()->productOffers(['itemId' => (int) $product->external_id, 'limit' => 1]);
        $node = $result['nodes'][0] ?? null;
        return $node ? $this->mapNode($node, 'refresh') : null;
    }

    public function supportsUrl(string $url): bool
    {
        return (bool) preg_match('~(^|\.)shopee\.com\.br|shp\.ee~i', parse_url($url, PHP_URL_HOST) ?? '');
    }

    public function resolveUrl(string $url): ?RawOffer
    {
        $url = $this->expandShortLink($url);
        [, $itemId] = $this->parseIds($url);
        if (!$itemId) {
            throw new IntegrationException('Não reconheci o produto nesta URL da Shopee.');
        }
        $result = ShopeeClient::platform()->productOffers(['itemId' => (int) $itemId, 'limit' => 1]);
        $node = $result['nodes'][0] ?? null;
        if (!$node) {
            throw new IntegrationException('Produto não encontrado no programa de afiliados da Shopee (pode não ter comissão).');
        }
        return $this->mapNode($node, 'manual');
    }

    public function testConnection(StoreConnection $connection): string
    {
        // Gera link de um produto qualquer para validar App ID/Secret do cliente
        return $this->clientFor($connection)->generateShortLink('https://shopee.com.br/', ['teste']);
    }

    protected function clientFor(StoreConnection $connection): ShopeeClient
    {
        $appId = (string) $connection->credential('app_id');
        $secret = (string) $connection->credential('secret');
        if ($appId === '' || $secret === '') {
            throw new IntegrationException('Informe o App ID e o Secret da sua conta Shopee Afiliados.', true);
        }
        return new ShopeeClient($appId, $secret);
    }

    /** @return array{0: ?string, 1: ?string} [shopId, itemId] */
    public function parseIds(string $url): array
    {
        if (preg_match('~-i\.(\d+)\.(\d+)~', $url, $m)) {
            return [$m[1], $m[2]];
        }
        if (preg_match('~/product/(\d+)/(\d+)~', $url, $m)) {
            return [$m[1], $m[2]];
        }
        return [null, null];
    }

    protected function cleanUrl(string $url): string
    {
        return strtok($url, '?') ?: $url;
    }

    protected function expandShortLink(string $url): string
    {
        $host = parse_url($url, PHP_URL_HOST) ?? '';
        if (!preg_match('~^(s\.shopee\.com\.br|shp\.ee|shope\.ee)$~i', $host)) {
            return $url;
        }
        try {
            $response = Http::withOptions(['allow_redirects' => ['max' => 5, 'track_redirects' => true]])->timeout(15)->get($url);
            $history = $response->header('X-Guzzle-Redirect-History');
            if ($history) {
                $list = array_map('trim', explode(',', $history));
                return end($list);
            }
        } catch (\Throwable) {
        }
        return $url;
    }
}
