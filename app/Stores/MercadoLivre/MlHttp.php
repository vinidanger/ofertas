<?php

namespace App\Stores\MercadoLivre;

use App\Exceptions\IntegrationException;
use App\Services\Logging\IntegrationLogger;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * HTTP para o site do Mercado Livre imitando o navegador, com cookies de sessão.
 * O ML bloqueia acesso anônimo ("suspicious traffic"), por isso os cookies são obrigatórios.
 */
class MlHttp
{
    public function __construct(protected string $cookies = '')
    {
    }

    public static function normalizeCookies(string $raw): string
    {
        $raw = trim($raw);
        // aceita "cookie: a=b; c=d", JSON exportado por extensão ou linhas
        if (str_starts_with($raw, '[')) {
            $list = json_decode($raw, true);
            if (is_array($list)) {
                return implode('; ', array_map(fn ($c) => ($c['name'] ?? '') . '=' . ($c['value'] ?? ''), array_filter($list, fn ($c) => !empty($c['name']))));
            }
        }
        $raw = preg_replace('/^cookie:\s*/i', '', $raw);
        $parts = preg_split('/;\s*|\r?\n/', $raw);
        $parts = array_filter(array_map('trim', $parts), fn ($p) => str_contains($p, '='));
        return implode('; ', $parts);
    }

    public function cookie(string $name): ?string
    {
        foreach (explode(';', $this->cookies) as $pair) {
            [$k, $v] = array_pad(explode('=', trim($pair), 2), 2, null);
            if ($k === $name) {
                return $v;
            }
        }
        return null;
    }

    public function request(): PendingRequest
    {
        $headers = [
            'User-Agent' => config('ofertas.ml.user_agent'),
            'Accept-Language' => 'pt-BR,pt;q=0.9',
        ];
        if ($this->cookies !== '') {
            $headers['Cookie'] = $this->cookies;
        }
        return Http::timeout(30)->withHeaders($headers);
    }

    public function getHtml(string $url): string
    {
        $log = IntegrationLogger::begin('ml', 'page', $url);
        try {
            $response = $this->request()
                ->withHeaders(['Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8'])
                ->get($url);
        } catch (\Throwable $e) {
            $log->fail('Sem conexão: ' . $e->getMessage());
            throw new IntegrationException('Não foi possível acessar o Mercado Livre: ' . $e->getMessage(), false, $e);
        }
        try {
            $this->assertNotBlocked($response);
        } catch (IntegrationException $e) {
            $log->fail($e->getMessage(), $response->status());
            throw $e;
        }
        $log->ok($response->status(), strlen($response->body()) . ' bytes de HTML');
        return $response->body();
    }

    public function assertNotBlocked(Response $response): void
    {
        $body = $response->body();
        if (str_contains($body, 'suspicious-traffic-frontend') || str_contains($body, 'account-verification')) {
            throw new IntegrationException('O Mercado Livre pediu verificação de segurança (tráfego suspeito). Os cookies estão ausentes ou expiraram — faça login novamente e cole os cookies.', true);
        }
        // "Estamos realizando uma verificação de segurança" (reCAPTCHA): bloqueio de robô, não é sessão expirada
        if (str_contains($body, 'abuse-wall')) {
            throw new IntegrationException('O Mercado Livre exibiu a verificação de segurança com reCAPTCHA para esta página (bloqueio anti-robô). A leitura de páginas HTML do ML não funciona a partir do servidor.');
        }
        if (in_array($response->status(), [401, 403], true)) {
            throw new IntegrationException('Mercado Livre recusou o acesso (HTTP ' . $response->status() . '). Sessão expirada ou sem permissão.', true);
        }
    }
}
