<?php

namespace App\Services\Logging;

use App\Models\IntegrationLog;
use App\Tenancy\CurrentAccount;

/**
 * Registra toda chamada externa (WhatsApp, Shopee, ML, Mercado Pago) em integration_logs.
 *
 *   $log = IntegrationLogger::begin('whatsapp', 'send_image', $url, $body);
 *   ... chamada ...
 *   $log->ok($httpStatus, $responseBody);   ou   $log->fail($erro, $httpStatus, $responseBody);
 *
 * Segredos (token, secret, cookie, senha...) são mascarados antes de gravar.
 */
class IntegrationLogger
{
    /** Contexto extra anexado a todos os logs dentro de withContext() (ex.: account_offer_id, group_id). */
    protected static array $context = [];

    /** Desliga a gravação (testes de performance, comandos em massa). */
    public static bool $enabled = true;

    protected const SECRET_KEYS = ['token', 'secret', 'password', 'senha', 'cookie', 'cookies', 'authorization', 'x-csrf-token', 'access_token', 'app_secret', 'signature', 'x-signature', 'api_key', 'apikey'];

    protected const MAX_LEN = 4000;

    public static function withContext(array $context, callable $callback): mixed
    {
        $previous = static::$context;
        static::$context = array_merge(static::$context, $context);
        try {
            return $callback();
        } finally {
            static::$context = $previous;
        }
    }

    public static function context(): array
    {
        return static::$context;
    }

    public static function begin(string $service, string $action, ?string $endpoint = null, mixed $request = null, string $direction = 'out'): IntegrationLogScope
    {
        return new IntegrationLogScope($service, $action, $endpoint, $request, $direction, hrtime(true));
    }

    public static function write(array $data): void
    {
        if (!static::$enabled) {
            return;
        }
        try {
            $context = array_filter(array_merge(static::$context, $data['context'] ?? []), fn ($v) => $v !== null);
            $accountId = $data['account_id'] ?? $context['account_id'] ?? CurrentAccount::id();
            unset($context['account_id']);

            IntegrationLog::create([
                'account_id' => $accountId,
                'service' => $data['service'],
                'action' => $data['action'],
                'direction' => $data['direction'] ?? 'out',
                'status' => $data['status'],
                'http_status' => $data['http_status'] ?? null,
                'duration_ms' => $data['duration_ms'] ?? null,
                'endpoint' => isset($data['endpoint']) ? mb_substr(static::stripQuerySecrets($data['endpoint']), 0, 255) : null,
                'request' => static::sanitize($data['request'] ?? null),
                'response' => static::sanitize($data['response'] ?? null),
                'error' => isset($data['error']) ? mb_substr((string) $data['error'], 0, 2000) : null,
                'context' => $context ?: null,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // log nunca pode derrubar o fluxo principal
            report($e);
        }
    }

    public static function sanitize(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                $value = $decoded;
            }
        }
        if (is_array($value)) {
            $value = static::maskArray($value);
            $text = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } else {
            $text = static::maskText((string) $value);
        }
        return mb_strlen($text) > self::MAX_LEN ? mb_substr($text, 0, self::MAX_LEN) . '…[cortado]' : $text;
    }

    protected static function maskArray(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::SECRET_KEYS, true)) {
                $data[$key] = static::mask(is_scalar($value) ? (string) $value : '');
            } elseif (is_array($value)) {
                $data[$key] = static::maskArray($value);
            } elseif (is_string($value) && mb_strlen($value) > 1500) {
                // base64 de imagem/QR etc.
                $data[$key] = mb_substr($value, 0, 80) . '…[' . mb_strlen($value) . ' caracteres]';
            }
        }
        return $data;
    }

    protected static function maskText(string $text): string
    {
        // "Bearer xxx", "token=xxx", "_csrf=xxx; ssid=yyy"
        $text = preg_replace('/(Bearer\s+)[A-Za-z0-9._\-]+/i', '$1***', $text);
        $text = preg_replace('/((?:token|secret|password|ssid|_csrf|access_token)=)[^&;\s"]+/i', '$1***', $text);
        return $text;
    }

    protected static function mask(string $value): string
    {
        $len = mb_strlen($value);
        return $len <= 6 ? '***' : '***' . mb_substr($value, -4);
    }

    protected static function stripQuerySecrets(string $url): string
    {
        $url = preg_replace('/((?:token|access_token|secret|key|apikey)=)[^&]+/i', '$1***', $url);
        // token de instância na URL (ex.: wZax /api/v1/instances/{token}/send/text)
        $url = preg_replace('~(/instances/)([A-Za-z0-9_-]{6})[A-Za-z0-9_-]{4,}~', '$1$2***', $url);
        // segredo do webhook na URL
        return preg_replace('~(/webhooks/wzax/)[^/?]+~', '$1***', $url);
    }
}
