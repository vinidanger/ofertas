<?php

namespace App\Whatsapp;

use App\Contracts\WhatsappGateway;
use App\Exceptions\IntegrationException;
use App\Services\Logging\IntegrationLogger;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Driver nativo do wZax (https://wzax.cloud/docs) — padrão da plataforma.
 *
 * Autenticação:
 *  - Token da CONTA wZax (Bearer) → criar/remover números (instâncias).
 *  - Token da INSTÂNCIA (vai na URL) → status, QR, grupos, envio.
 *
 * O "external_instance_id" de cada número é o token da instância devolvido na criação.
 */
class WzaxGateway implements WhatsappGateway
{
    public ?array $lastResponse = null;

    public function __construct(protected MediaFetcher $media)
    {
    }

    protected function baseUrl(): string
    {
        return rtrim((string) WhatsappApiConfig::value('wzax.base_url', 'https://wzax.cloud'), '/') . '/api/v1';
    }

    protected function http(bool $bearer = false): PendingRequest
    {
        $request = Http::acceptJson()->asJson()->timeout((int) WhatsappApiConfig::value('timeout', 30));
        if ($bearer) {
            $token = WhatsappApiConfig::wzaxToken();
            if ($token === '') {
                throw new IntegrationException('Token da conta wZax não configurado (ADM → API do WhatsApp).');
            }
            $request = $request->withToken($token);
        }
        return $request;
    }

    /** Mascara o token da instância para logs. */
    public static function maskToken(string $token): string
    {
        return strlen($token) > 8 ? substr($token, 0, 6) . '***' : '***';
    }

    protected function call(string $action, string $method, string $path, array $body = [], bool $bearer = false, ?string $instance = null, bool $logSuccess = true): array
    {
        $url = $this->baseUrl() . $path;
        $log = IntegrationLogger::begin('whatsapp', $action, $url, $body)->with(['driver' => 'wzax', 'instance' => $instance ? self::maskToken($instance) : null]);

        try {
            $http = $this->http($bearer);
            $response = match ($method) {
                'GET' => $http->get($url),
                'DELETE' => $http->delete($url),
                'PUT' => $http->put($url, $body),
                default => $http->post($url, $body),
            };
        } catch (IntegrationException $e) {
            $log->fail($e->getMessage());
            throw $e;
        } catch (\Throwable $e) {
            $log->fail('wZax indisponível: ' . $e->getMessage());
            throw new IntegrationException('wZax indisponível: ' . $e->getMessage(), false, $e);
        }

        $json = $response->json() ?? [];
        $this->lastResponse = ['status' => $response->status(), 'body' => $json ?: mb_substr($response->body(), 0, 2000)];

        if (!$response->successful()) {
            $status = $response->status();
            $error = $json['error'] ?? $json['message'] ?? mb_substr($response->body(), 0, 200);
            if (isset($json['errors']) && is_array($json['errors'])) {
                $error = collect($json['errors'])->flatten()->implode(' ');
            }
            $text = match (true) {
                $status === 401 => 'Token da conta wZax inválido ou ausente.',
                $status === 403 => 'O plano da sua conta wZax não permite esta operação: ' . $error,
                $status === 404 && $action !== 'qr_code' => 'Número (instância) não encontrado no wZax ou inativo.',
                $status === 429 => 'Antiban do wZax segurou o envio: ' . ($json['reason'] ?? $error),
                default => "wZax respondeu HTTP {$status}: {$error}",
            };
            $retryAfter = $status === 429 ? (int) ($json['retry_after'] ?? $response->header('Retry-After') ?: 60) : null;
            $log->fail($text, $status, $json ?: $response->body());
            throw new IntegrationException($text . ($status === 429 ? " (HTTP 429, tentar em {$retryAfter}s)" : ''), $status === 401, null, $retryAfter, $status);
        }
        if ($logSuccess) {
            $log->ok($response->status(), $json);
        }
        return $json;
    }

    protected function inst(string $token): string
    {
        return '/instances/' . rawurlencode($token);
    }

    public function createInstance(string $name): string
    {
        $body = [
            'name' => mb_substr($name, 0, 255),
            'timezone' => config('app.timezone', 'America/Sao_Paulo'),
            'mark_messages_read' => false,
        ];
        if ($webhook = WhatsappApiConfig::wzaxWebhookUrl()) {
            $body['webhook_url'] = $webhook;
        }
        $data = $this->call('create_instance', 'POST', '/instances', $body, bearer: true);
        $token = $data['data']['token'] ?? null;
        if (!$token) {
            throw new IntegrationException('wZax não devolveu o token da instância criada.');
        }
        // inicia a conexão para gerar o QR Code
        try {
            $this->reconnect($token);
        } catch (\Throwable) {
        }
        return (string) $token;
    }

    public function reconnect(string $instanceId): void
    {
        $this->call('reconnect', 'POST', $this->inst($instanceId) . '/reconnect', [], instance: $instanceId);
    }

    public function getQrCode(string $instanceId): ?string
    {
        try {
            $data = $this->call('qr_code', 'GET', $this->inst($instanceId) . '/qrcode', instance: $instanceId, logSuccess: false);
        } catch (IntegrationException $e) {
            // sem QR disponível: desconectado/deslogado → pede nova conexão e tenta no próximo ciclo
            if (($this->lastResponse['status'] ?? null) === 404) {
                // QR expirou sem leitura → instância volta a "disconnected": pede nova conexão (no máx. a cada 20s)
                $status = is_array($this->lastResponse['body'] ?? null) ? ($this->lastResponse['body']['status'] ?? null) : null;
                if ($status === null) {
                    try {
                        $status = $this->status($instanceId)['status'];
                    } catch (\Throwable) {
                        $status = null;
                    }
                }
                if (in_array($status, ['disconnected', 'logged_out'], true) && \Illuminate\Support\Facades\Cache::add('wzax-reconnect:' . md5($instanceId), 1, 20)) {
                    try {
                        $this->reconnect($instanceId);
                    } catch (\Throwable) {
                    }
                }
                return null;
            }
            throw $e;
        }
        return QrValue::normalize($data['qrcode'] ?? null);
    }

    public function status(string $instanceId): array
    {
        $data = $this->call('status', 'GET', $this->inst($instanceId) . '/status', instance: $instanceId, logSuccess: false);
        $status = (string) ($data['status'] ?? '');
        return [
            'connected' => $status === 'connected' || ($data['connected'] ?? false) === true,
            'status' => $status,
            'phone' => $data['phone'] ?? null,
        ];
    }

    public function listGroups(string $instanceId): array
    {
        $data = $this->call('groups', 'GET', $this->inst($instanceId) . '/groups', instance: $instanceId);
        $groups = [];
        foreach ((array) ($data['data'] ?? []) as $g) {
            if (!empty($g['jid'])) {
                $groups[] = [
                    'id' => (string) $g['jid'],
                    'name' => (string) ($g['name'] ?? $g['jid']),
                    'announce' => !empty($g['is_announce']),
                    'participants' => $g['participant_count'] ?? null,
                ];
            }
        }
        return $groups;
    }

    public function sendText(string $instanceId, string $chatId, string $text): string
    {
        $data = $this->call('send_text', 'POST', $this->inst($instanceId) . '/send/text', ['to' => $chatId, 'message' => $text], instance: $instanceId);
        return (string) ($data['messageId'] ?? $data['message_id'] ?? '');
    }

    /** wZax só aceita mídia em base64: baixa a imagem do produto e converte (webp/png → jpeg). */
    public function sendImage(string $instanceId, string $chatId, string $imageUrl, string $caption): string
    {
        $image = $this->media->imageAsBase64($imageUrl);
        if (!$image) {
            // sem imagem não perde a oferta: manda só o texto
            return $this->sendText($instanceId, $chatId, $caption);
        }
        $data = $this->call('send_image', 'POST', $this->inst($instanceId) . '/send/media', [
            'to' => $chatId,
            'type' => 'image',
            'data' => $image['data'],
            'mimetype' => $image['mimetype'],
            'caption' => $caption,
        ], instance: $instanceId);
        return (string) ($data['messageId'] ?? $data['message_id'] ?? '');
    }

    public function deleteInstance(string $instanceId): void
    {
        $this->call('delete_instance', 'DELETE', $this->inst($instanceId), [], bearer: true, instance: $instanceId);
    }

    /** O envio avulso do wZax não tem "digitando"; o antiban só espera o tempo equivalente. */
    public function sendTyping(string $instanceId, string $chatId, int $milliseconds): void
    {
    }

    /** Aponta o webhook de uma instância já existente para este sistema. */
    public function updateWebhook(string $instanceId, string $webhookUrl): void
    {
        $this->call('update_instance', 'PUT', $this->inst($instanceId), ['webhook_url' => $webhookUrl], bearer: true, instance: $instanceId);
    }

    /**
     * Garante o webhook em TODOS os números do sistema (os criados antes de haver URL pública não tinham).
     * @return array{updated: int, failed: int, skipped: ?string}
     */
    public function syncWebhooks(): array
    {
        $url = WhatsappApiConfig::wzaxWebhookUrl();
        if (!$url) {
            return ['updated' => 0, 'failed' => 0, 'skipped' => 'Sem URL pública HTTPS (APP_URL) ou webhook desligado.'];
        }
        $stats = ['updated' => 0, 'failed' => 0, 'skipped' => null];
        \App\Models\WhatsappInstance::withoutGlobalScopes()->whereNotNull('external_instance_id')->each(function ($i) use ($url, &$stats) {
            try {
                $this->updateWebhook($i->external_instance_id, $url);
                $stats['updated']++;
            } catch (\Throwable) {
                $stats['failed']++;
            }
        });
        return $stats;
    }

    /** Lista as instâncias da conta wZax (teste do token no painel ADM). */
    public function listInstances(): array
    {
        return (array) ($this->call('list_instances', 'GET', '/instances', [], bearer: true)['data'] ?? []);
    }
}
