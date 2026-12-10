<?php

namespace App\Stores\MercadoLivre;

use App\Contracts\StoreProvider;
use App\Exceptions\IntegrationException;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreConnection;
use App\Support\RawOffer;
use App\Support\Settings;

class MercadoLivreProvider implements StoreProvider
{
    /** Produto usado no teste de conexão quando ainda não há catálogo do ML. */
    public const TEST_PRODUCT_URL = 'https://www.mercadolivre.com.br/placa-de-video-clanm-amd-radeon-rx-580-8gb-gddr5-256-bits/p/MLB63690358';

    public function __construct(protected MlPageParser $parser = new MlPageParser())
    {
    }

    public function key(): string
    {
        return 'ml';
    }

    /**
     * Coleta: pela API oficial quando a aplicação está conectada (ADM → Saúde);
     * senão, leitura das páginas com os cookies da plataforma (bloqueada por reCAPTCHA no servidor).
     */
    public function collect(): iterable
    {
        $api = MlApi::platform();
        if ($api->isConnected()) {
            yield from $this->collectFromApi($api);
            return;
        }

        $http = $this->platformHttp();
        $pages = max(1, (int) Settings::get('ml.collect_pages', 3));
        $delay = (int) config('ofertas.ml.request_delay_ms', 1500) * 1000;

        foreach (config('ofertas.ml.offer_pages') as $source => $baseUrl) {
            for ($page = 1; $page <= $pages; $page++) {
                $url = $baseUrl . (str_contains($baseUrl, '?') ? '&' : '?') . 'page=' . $page;
                $offers = $this->parser->parseOfferList($http->getHtml($url), $source);
                foreach ($offers as $offer) {
                    yield $offer;
                }
                if (!$offers) {
                    break;
                }
                usleep($delay);
            }
        }
    }

    protected function collectFromApi(MlApi $api): iterable
    {
        $perCategory = max(10, (int) Settings::get('ml.api_per_category', 50));
        $seen = [];
        foreach ($api->categories() as $category) {
            try {
                $offers = $api->categoryOffers($category, $perCategory);
            } catch (MlApiException $e) {
                // categoria sem destaques/sem permissão: segue para a próxima
                if (in_array($e->status, [403, 404], true)) {
                    continue;
                }
                throw $e;
            }
            foreach ($offers as $offer) {
                // só interessa o que está com desconto de verdade
                if (!$offer->originalPrice || isset($seen[$offer->externalId])) {
                    continue;
                }
                $seen[$offer->externalId] = true;
                yield $offer;
            }
        }
    }

    public function affiliateLink(StoreConnection $connection, Product $product, string $subId = ''): string
    {
        return $this->generatorFor($connection)->generate($product->url);
    }

    /** Conferência de preço: pela API oficial; sem ela, só se a leitura de páginas estiver ligada. */
    public function refresh(Product $product): ?RawOffer
    {
        $api = MlApi::platform();
        if ($api->isConnected()) {
            return $api->byUrl($product->url, 'refresh');
        }
        if (!Settings::get('ml.auto_collect')) {
            return null;
        }
        $html = $this->platformHttp()->getHtml($product->url);
        return $this->parser->parseProductPage($html, $product->url);
    }

    public function supportsUrl(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST) ?? '';
        return (bool) preg_match('~(mercadolivre\.com\.br|mercadolibre\.com|meli\.la)$~i', $host);
    }

    public function resolveUrl(string $url): ?RawOffer
    {
        $api = MlApi::platform();
        // com a API, o meli.la só precisa do redirect (não exige sessão)
        $http = $api->isConnected() ? new MlHttp() : $this->platformHttp();
        if (str_contains(parse_url($url, PHP_URL_HOST) ?? '', 'meli.la')) {
            $response = $http->request()->withOptions(['allow_redirects' => ['max' => 5, 'track_redirects' => true]])->get($url);
            $history = $response->header('X-Guzzle-Redirect-History');
            $url = $history ? trim(last(explode(',', $history))) : $url;
        }
        $offer = $api->isConnected()
            ? $api->byUrl($url)
            : $this->parser->parseProductPage($http->getHtml($url), $url);
        if (!$offer) {
            throw new IntegrationException('Não consegui ler o produto nesta URL do Mercado Livre.');
        }
        $offer->source = 'manual';
        return $offer;
    }

    public function testConnection(StoreConnection $connection): string
    {
        // O gerador só aceita página de produto (ITEM/PRODUCT/USER_PRODUCT), não listas como /ofertas.
        // Usa um produto do catálogo; sem catálogo ainda, um produto fixo conhecido.
        $store = Store::byKey('ml');
        $url = Product::where('store_id', $store?->id)->where('in_stock', true)->latest('last_seen_at')->value('url')
            ?? self::TEST_PRODUCT_URL;
        return $this->generatorFor($connection)->generate($url);
    }

    protected function generatorFor(StoreConnection $connection): MlLinkGenerator
    {
        $cookies = (string) $connection->credential('cookies');
        $tag = (string) $connection->credential('tag');
        if ($cookies === '' || $tag === '') {
            throw new IntegrationException('Cole os cookies do painel de afiliados e informe sua etiqueta (tag) do Mercado Livre.', true);
        }
        return new MlLinkGenerator(new MlHttp($cookies), $tag);
    }

    protected function platformHttp(): MlHttp
    {
        $store = Store::byKey('ml');
        $cookies = (string) (($store?->platform_credentials ?? [])['cookies'] ?? '');
        if ($cookies === '') {
            throw new IntegrationException('Cookies do Mercado Livre da plataforma não configurados (ADM → Lojas). Sem eles o ML bloqueia a coleta.');
        }
        return new MlHttp($cookies);
    }
}
