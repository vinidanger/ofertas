<?php

namespace App\Stores\MercadoLivre;

use App\Exceptions\IntegrationException;
use App\Services\Logging\IntegrationLogger;
use Illuminate\Support\Facades\Cache;

/**
 * Gera link de afiliado (meli.la) usando a sessão logada do painel de afiliados.
 * Não existe API pública: chamamos o mesmo endpoint do "Gerador de links" (capturado em 2026-11-24):
 *
 *   POST /affiliate-program/api/v2/affiliates/linkbuilder/createLink
 *   headers: cookie (sessão), x-csrf-token (vem do HTML da página do gerador), origin, referer
 *   body:    {"urls": ["https://..."], "tag": "etiqueta"}
 *   retorno: {"urls": [{"short_url": "https://meli.la/xxx", "long_url": "...", "origin_url": "...", ...}], "total_error": 0}
 *
 * Isolado aqui para facilitar ajuste se o ML mudar o endpoint.
 */
class MlLinkGenerator
{
    public const BUILDER_PAGE = 'https://www.mercadolivre.com.br/afiliados/linkbuilder';

    public function __construct(protected MlHttp $http, protected string $tag)
    {
    }

    public function generate(string $productUrl): string
    {
        $links = $this->generateMany([$productUrl]);
        return reset($links);
    }

    /**
     * Gera vários links numa chamada só (o gerador aceita lista).
     * @return array<string, string> URL enviada => link curto
     */
    public function generateMany(array $productUrls): array
    {
        $urls = array_values(array_unique(array_map(fn ($u) => $this->clean($this->expand($u)), $productUrls)));
        if (!$urls) {
            throw new IntegrationException('Nenhuma URL do Mercado Livre para gerar link.');
        }

        $response = $this->post($urls, $this->csrf());
        // token de CSRF velho: busca outro e tenta de novo uma vez
        if (in_array($response->status(), [401, 403], true) && !$this->isBlocked($response)) {
            Cache::forget($this->csrfCacheKey());
            $response = $this->post($urls, $this->csrf(), retry: true);
        }
        return $this->parse($response, $urls);
    }

    protected function post(array $urls, string $csrf, bool $retry = false)
    {
        $endpoint = config('ofertas.ml.link_endpoint');
        $log = IntegrationLogger::begin('ml', 'generate_link', $endpoint, ['urls' => $urls, 'tag' => $this->tag, 'nova_tentativa' => $retry ?: null]);
        try {
            $response = $this->http->request()
                ->withHeaders([
                    'Accept' => 'application/json, text/plain, */*',
                    'Content-Type' => 'application/json',
                    'x-csrf-token' => $csrf,
                    'Origin' => 'https://www.mercadolivre.com.br',
                    'Referer' => self::BUILDER_PAGE,
                ])
                ->post($endpoint, ['urls' => $urls, 'tag' => $this->tag]);
        } catch (\Throwable $e) {
            $log->fail('Sem conexão: ' . $e->getMessage());
            throw new IntegrationException('Falha ao falar com o gerador de links do Mercado Livre: ' . $e->getMessage(), false, $e);
        }

        if ($response->successful()) {
            $log->ok($response->status(), [
                'total_success' => $response->json('total_success'),
                'total_error' => $response->json('total_error'),
                'links' => array_map(fn ($u) => $u['short_url'] ?? ($u['error'] ?? $u['message'] ?? null), (array) $response->json('urls', [])),
                'csrf_encontrado' => $csrf !== '',
            ]);
        } else {
            $log->fail('HTTP ' . $response->status() . ': ' . mb_substr($response->body(), 0, 300), $response->status(), mb_substr($response->body(), 0, 1000));
        }
        return $response;
    }

    /** @return array<string, string> */
    protected function parse($response, array $urls): array
    {
        if (in_array($response->status(), [401, 403], true)) {
            throw new IntegrationException('Sessão do Mercado Livre expirada ou inválida. Entre no painel de afiliados e cole os cookies novamente.', true);
        }
        $this->http->assertNotBlocked($response);
        if (!$response->successful()) {
            $msg = $response->json('message') ?? $response->json('error') ?? mb_substr($response->body(), 0, 200);
            throw new IntegrationException('Gerador de links do ML respondeu HTTP ' . $response->status() . ': ' . (is_string($msg) ? $msg : json_encode($msg)));
        }

        $out = [];
        foreach ((array) $response->json('urls', []) as $i => $item) {
            $link = $item['short_url'] ?? $item['long_url'] ?? null;
            if ($link) {
                $out[$urls[$i] ?? ($item['origin_url'] ?? (string) $i)] = $link;
            }
        }
        if (!$out) {
            $first = $response->json('urls.0') ?? [];
            $reason = $first['error'] ?? $first['message'] ?? $first['cause'] ?? null;
            throw new IntegrationException('O Mercado Livre não gerou o link' . ($reason ? ': ' . (is_string($reason) ? $reason : json_encode($reason)) : ' (produto sem comissão, URL inválida ou formato da resposta mudou).'));
        }
        return $out;
    }

    /** x-csrf-token: fica no HTML da página do gerador (não é o valor do cookie _csrf). */
    protected function csrf(): string
    {
        return Cache::remember($this->csrfCacheKey(), now()->addMinutes(20), function () {
            $log = IntegrationLogger::begin('ml', 'page', self::BUILDER_PAGE)->with(['etapa' => 'csrf']);
            try {
                $response = $this->http->request()->withHeaders(['Accept' => 'text/html'])->get(self::BUILDER_PAGE);
            } catch (\Throwable $e) {
                $log->fail('Sem conexão: ' . $e->getMessage());
                return (string) ($this->http->cookie('_csrf') ?? '');
            }
            $token = self::extractCsrf($response->body());
            $token ? $log->ok($response->status(), 'token de CSRF encontrado') : $log->fail('Token de CSRF não encontrado no HTML do gerador', $response->status());
            return $token ?? (string) ($this->http->cookie('_csrf') ?? '');
        });
    }

    public static function extractCsrf(string $html): ?string
    {
        $patterns = [
            '/<meta[^>]+name=["\']csrf-token["\'][^>]+content=["\']([^"\']+)["\']/i',
            '/<meta[^>]+content=["\']([^"\']+)["\'][^>]+name=["\']csrf-token["\']/i',
            '/["\']csrfToken["\']\s*:\s*["\']([^"\']+)["\']/i',
            '/["\']_?csrf["\']\s*:\s*["\']([^"\']{16,})["\']/i',
            '/csrf[_-]?token["\']?\s*[:=]\s*["\']([^"\']+)["\']/i',
        ];
        foreach ($patterns as $p) {
            if (preg_match($p, $html, $m)) {
                return $m[1];
            }
        }
        return null;
    }

    protected function csrfCacheKey(): string
    {
        return 'ml-csrf:' . sha1($this->http->cookie('ssid') ?? $this->http->cookie('_csrf') ?? $this->tag);
    }

    protected function isBlocked($response): bool
    {
        try {
            $this->http->assertNotBlocked($response);
            return false;
        } catch (IntegrationException) {
            return true;
        }
    }

    /** Remove rastreio (#reco..., ?tracking) e barra final. */
    protected function clean(string $url): string
    {
        $url = strtok($url, '#') ?: $url;
        if (preg_match('~/p/MLB\d+|MLB-?\d{6,}~i', $url)) {
            $url = strtok($url, '?') ?: $url;
        }
        return rtrim($url, '/');
    }

    /** Expande meli.la / links sociais para a URL do produto. */
    protected function expand(string $url): string
    {
        $host = parse_url($url, PHP_URL_HOST) ?? '';
        if (!str_contains($host, 'meli.la') && !str_contains($url, '/social/')) {
            return $url;
        }
        try {
            $response = $this->http->request()->withOptions(['allow_redirects' => ['max' => 5, 'track_redirects' => true]])->get($url);
            $history = $response->header('X-Guzzle-Redirect-History');
            $final = $history ? trim(last(explode(',', $history))) : $url;
            if (str_contains($final, '/social/') && preg_match('~https://(?:produto|www)\.mercadolivre\.com\.br/[^\s"?#]+~', $response->body(), $m)) {
                return $m[0];
            }
            return $final;
        } catch (\Throwable) {
            return $url;
        }
    }
}
