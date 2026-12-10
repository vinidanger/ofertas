<?php

namespace App\Stores\MercadoLivre;

use App\Exceptions\IntegrationException;
use App\Models\Store;
use App\Services\Logging\IntegrationLogger;
use App\Support\RawOffer;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * API oficial do Mercado Livre (developers.mercadolivre.com.br) com OAuth da aplicação da plataforma.
 *
 * Credenciais ficam em stores.platform_credentials (criptografado) da loja 'ml':
 *   api_client_id, api_client_secret, api_redirect_uri, api_access_token, api_refresh_token, api_expires_at, api_user
 *
 * Serve para COLETAR ofertas e conferir preço sem ler páginas HTML (que o ML bloqueia com reCAPTCHA).
 * Link de afiliado NÃO existe na API pública: continua no MlLinkGenerator.
 */
class MlApi
{
    public const BASE = 'https://api.mercadolibre.com';
    public const AUTH_URL = 'https://auth.mercadolivre.com.br/authorization';

    /** Marcado quando a busca pública responde 403 (app sem permissão de busca): usa os mais vendidos. */
    public bool $searchBlocked = false;

    public function __construct(protected Store $store)
    {
    }

    public static function platform(): self
    {
        $store = Store::byKey('ml');
        if (!$store) {
            throw new IntegrationException('Loja Mercado Livre não cadastrada.');
        }
        return new self($store);
    }

    /** Atalho seguro: a API oficial está conectada? (false se a loja nem existir) */
    public static function connected(): bool
    {
        $store = Store::byKey('ml');
        return $store ? (new self($store))->isConnected() : false;
    }

    public function creds(): array
    {
        return $this->store->platform_credentials ?? [];
    }

    public function isConfigured(): bool
    {
        $c = $this->creds();
        return !empty($c['api_client_id']) && !empty($c['api_client_secret']);
    }

    public function isConnected(): bool
    {
        return $this->isConfigured() && !empty($this->creds()['api_refresh_token'] ?? $this->creds()['api_access_token'] ?? null);
    }

    public function redirectUri(): string
    {
        return $this->creds()['api_redirect_uri'] ?? route('admin.ml.callback');
    }

    public function authorizeUrl(string $state): string
    {
        return self::AUTH_URL . '?' . http_build_query([
            'response_type' => 'code',
            'client_id' => $this->creds()['api_client_id'] ?? '',
            'redirect_uri' => $this->redirectUri(),
            'state' => $state,
        ]);
    }

    /** Troca o "code" do retorno do OAuth por tokens e salva. */
    public function exchangeCode(string $code): array
    {
        $data = $this->tokenRequest([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $this->redirectUri(),
        ]);
        $this->saveTokens($data);
        try {
            $me = $this->get('/users/me');
            $this->saveCreds(['api_user' => ($me['nickname'] ?? '') . ' (#' . ($me['id'] ?? '?') . ')']);
        } catch (\Throwable) {
            // nome é só informativo
        }
        return $data;
    }

    public function disconnect(): void
    {
        $this->saveCreds(['api_access_token' => null, 'api_refresh_token' => null, 'api_expires_at' => null, 'api_user' => null]);
    }

    public function accessToken(): string
    {
        $c = $this->creds();
        if (!$this->isConfigured()) {
            throw new IntegrationException('Aplicação do Mercado Livre não configurada (ADM → Saúde → Mercado Livre → API oficial).', true);
        }
        $expires = !empty($c['api_expires_at']) ? Carbon::parse($c['api_expires_at']) : null;
        if (!empty($c['api_access_token']) && $expires && $expires->isAfter(now()->addMinutes(5))) {
            return $c['api_access_token'];
        }
        return $this->refresh();
    }

    public function refresh(): string
    {
        $refresh = $this->creds()['api_refresh_token'] ?? null;
        if (!$refresh) {
            throw new IntegrationException('Mercado Livre não conectado: clique em "Conectar com Mercado Livre" no ADM → Saúde.', true);
        }
        $data = $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $refresh]);
        $this->saveTokens($data);
        return $data['access_token'];
    }

    /** GET autenticado na API. Renova o token uma vez se vier 401. */
    public function get(string $path, array $query = [], bool $retried = false): array
    {
        $url = self::BASE . $path;
        $log = IntegrationLogger::begin('ml', 'api', $url, $query ?: null);
        try {
            $response = Http::timeout(20)->acceptJson()->withToken($this->accessToken())->get($url, $query);
        } catch (IntegrationException $e) {
            $log->fail($e->getMessage());
            throw $e;
        } catch (\Throwable $e) {
            $log->fail('Sem conexão: ' . $e->getMessage());
            throw new IntegrationException('Não foi possível acessar a API do Mercado Livre: ' . $e->getMessage(), false, $e);
        }

        if ($response->status() === 401 && !$retried) {
            $log->fail('Token expirado, renovando', 401);
            $this->refresh();
            return $this->get($path, $query, true);
        }
        if ($response->failed()) {
            $msg = $response->json('message') ?: $response->json('error') ?: 'HTTP ' . $response->status();
            $log->fail($msg, $response->status());
            throw new MlApiException('API do Mercado Livre: ' . $msg, $response->status());
        }
        $log->ok($response->status(), strlen($response->body()) . ' bytes');
        return $response->json() ?? [];
    }

    /* ----------------------------- ofertas ----------------------------- */

    /** Categorias de primeiro nível do Brasil (ou as escolhidas no ADM). @return string[] */
    public function categories(): array
    {
        $chosen = array_filter(array_map('trim', explode(',', (string) ($this->creds()['api_categories'] ?? ''))));
        if ($chosen) {
            return array_values($chosen);
        }
        return array_column($this->get('/sites/MLB/categories'), 'id');
    }

    /**
     * Ofertas de uma categoria: busca com desconto; se a busca for proibida para o app, usa os mais vendidos.
     * @return RawOffer[]
     */
    public function categoryOffers(string $categoryId, int $limit = 50): array
    {
        if (!$this->searchBlocked) {
            try {
                $data = $this->get('/sites/MLB/search', ['category' => $categoryId, 'discount' => '5-100', 'limit' => min(50, $limit)]);
                return array_values(array_filter(array_map(fn ($r) => $this->mapItem($r, 'ml_api_busca'), $data['results'] ?? [])));
            } catch (MlApiException $e) {
                if (!in_array($e->status, [403, 401], true)) {
                    throw $e;
                }
                $this->searchBlocked = true;
            }
        }
        return $this->highlights($categoryId, $limit);
    }

    /** Mais vendidos da categoria (endpoint de destaques), resolvidos em itens com preço. @return RawOffer[] */
    public function highlights(string $categoryId, int $limit = 50): array
    {
        $content = array_slice($this->get('/highlights/MLB/category/' . $categoryId)['content'] ?? [], 0, $limit);
        $items = [];
        $offers = [];
        foreach ($content as $entry) {
            if (($entry['type'] ?? '') === 'ITEM') {
                $items[] = $entry['id'];
            } elseif (($entry['type'] ?? '') === 'PRODUCT') {
                if ($o = $this->catalogProduct($entry['id'], 'ml_api_mais_vendidos')) {
                    $offers[] = $o;
                }
            }
        }
        return array_merge($offers, $this->items($items, 'ml_api_mais_vendidos'));
    }

    /** Vários anúncios por id (até 20 por chamada). @return RawOffer[] */
    public function items(array $ids, string $source = 'ml_api'): array
    {
        $offers = [];
        foreach (array_chunk(array_values(array_unique($ids)), 20) as $chunk) {
            $rows = $this->get('/items', ['ids' => implode(',', $chunk)]);
            foreach ($rows as $row) {
                if (($row['code'] ?? 200) === 200 && ($o = $this->mapItem($row['body'] ?? [], $source))) {
                    $offers[] = $o;
                }
            }
        }
        return $offers;
    }

    /** Produto de catálogo (/p/MLB...): preço do vencedor da buy box. */
    public function catalogProduct(string $productId, string $source = 'ml_api'): ?RawOffer
    {
        $p = $this->get('/products/' . $productId);
        $winner = $p['buy_box_winner'] ?? null;
        if (!$winner || empty($winner['price'])) {
            try {
                $winner = $this->get('/products/' . $productId . '/items', ['limit' => 1])['results'][0] ?? null;
            } catch (MlApiException) {
                $winner = null;
            }
        }
        if (!$winner || empty($winner['price'])) {
            return null;
        }
        $price = (float) $winner['price'];
        $original = isset($winner['original_price']) ? (float) $winner['original_price'] : null;
        return new RawOffer(
            storeKey: 'ml',
            externalId: $productId,
            title: (string) ($p['name'] ?? ''),
            url: $p['permalink'] ?? ('https://www.mercadolivre.com.br/p/' . $productId),
            price: $price,
            originalPrice: $original && $original > $price ? $original : null,
            imageUrl: self::bigImage($p['pictures'][0]['url'] ?? null),
            category: $p['domain_id'] ?? null,
            inStock: ($p['status'] ?? 'active') === 'active',
            source: $source,
        );
    }

    /** Lê um produto (anúncio MLB-123 ou catálogo /p/MLB123) a partir da URL. */
    public function byUrl(string $url, string $source = 'manual'): ?RawOffer
    {
        if (preg_match('~/p/(MLB\d+)~i', $url, $m)) {
            return $this->catalogProduct(strtoupper($m[1]), $source);
        }
        $id = MlPageParser::extractId($url);
        if (!$id) {
            return null;
        }
        return $this->items([$id], $source)[0] ?? null;
    }

    public function mapItem(array $r, string $source): ?RawOffer
    {
        if (empty($r['id']) || empty($r['price']) || empty($r['title'])) {
            return null;
        }
        $price = (float) $r['price'];
        $original = isset($r['original_price']) ? (float) $r['original_price'] : null;
        // item de catálogo: usa o link do produto (/p/), que o gerador de links aceita
        $url = !empty($r['catalog_product_id']) && ($r['catalog_listing'] ?? false)
            ? 'https://www.mercadolivre.com.br/p/' . $r['catalog_product_id']
            : MlPageParser::cleanUrl((string) ($r['permalink'] ?? ''));
        if ($url === '') {
            return null;
        }
        return new RawOffer(
            storeKey: 'ml',
            externalId: (string) $r['id'],
            title: (string) $r['title'],
            url: $url,
            price: $price,
            originalPrice: $original && $original > $price ? $original : null,
            imageUrl: self::bigImage($r['pictures'][0]['secure_url'] ?? $r['thumbnail'] ?? null),
            category: $r['category_id'] ?? null,
            salesCount: isset($r['sold_quantity']) ? (int) $r['sold_quantity'] : null,
            inStock: ($r['status'] ?? 'active') === 'active' && ($r['available_quantity'] ?? 1) > 0,
            source: $source,
        );
    }

    /** Miniatura "-I" (90px) → "-O" (500px), sempre https. */
    public static function bigImage(?string $url): ?string
    {
        if (!$url) {
            return null;
        }
        $url = preg_replace('~^http://~', 'https://', $url);
        return preg_replace('~-I\.(jpg|webp|png)$~i', '-O.$1', $url);
    }

    /* ----------------------------- interno ----------------------------- */

    protected function tokenRequest(array $params): array
    {
        $c = $this->creds();
        $log = IntegrationLogger::begin('ml', 'oauth_' . $params['grant_type'], self::BASE . '/oauth/token');
        try {
            $response = Http::asForm()->acceptJson()->timeout(20)->post(self::BASE . '/oauth/token', $params + [
                'client_id' => $c['api_client_id'] ?? '',
                'client_secret' => $c['api_client_secret'] ?? '',
            ]);
        } catch (\Throwable $e) {
            $log->fail('Sem conexão: ' . $e->getMessage());
            throw new IntegrationException('Não foi possível falar com o OAuth do Mercado Livre: ' . $e->getMessage(), false, $e);
        }
        if ($response->failed() || !$response->json('access_token')) {
            $msg = $response->json('message') ?: $response->json('error_description') ?: $response->json('error') ?: 'HTTP ' . $response->status();
            $log->fail($msg, $response->status());
            if ($params['grant_type'] === 'refresh_token' && in_array($response->json('error'), ['invalid_grant'], true)) {
                $this->disconnect();
                throw new IntegrationException('A autorização do Mercado Livre expirou ou foi revogada. Clique em "Conectar com Mercado Livre" de novo.', true);
            }
            throw new IntegrationException('OAuth do Mercado Livre recusou: ' . $msg, true);
        }
        $log->ok($response->status(), 'token recebido');
        return $response->json();
    }

    protected function saveTokens(array $data): void
    {
        $this->saveCreds([
            'api_access_token' => $data['access_token'],
            // o ML gira o refresh token a cada uso: sempre guardar o novo
            'api_refresh_token' => $data['refresh_token'] ?? ($this->creds()['api_refresh_token'] ?? null),
            'api_expires_at' => now()->addSeconds((int) ($data['expires_in'] ?? 21600))->toIso8601String(),
        ]);
    }

    protected function saveCreds(array $values): void
    {
        $this->store->refresh();
        $this->store->update(['platform_credentials' => array_merge($this->creds(), $values)]);
    }
}
