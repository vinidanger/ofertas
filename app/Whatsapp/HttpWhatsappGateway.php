<?php

namespace App\Whatsapp;

use App\Contracts\WhatsappGateway;
use App\Exceptions\IntegrationException;
use App\Services\Logging\IntegrationLogger;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;

/**
 * Driver genérico para a API própria de WhatsApp.
 * Rotas, autenticação e nomes de campos vêm do painel ADM (WhatsappApiConfig).
 */
class HttpWhatsappGateway implements WhatsappGateway
{
    /** Última resposta bruta (usada no "Testar" do ADM). */
    public ?array $lastResponse = null;

    protected function call(string $route, string $instance = '', array $body = []): array
    {
        $cfg = WhatsappApiConfig::get();
        $baseUrl = rtrim((string) ($cfg['base_url'] ?? ''), '/');
        if ($baseUrl === '') {
            throw new IntegrationException('API de WhatsApp não configurada (ADM → API do WhatsApp).');
        }
        [$method, $path] = $cfg['routes'][$route] ?? throw new IntegrationException("Rota \"{$route}\" da API de WhatsApp não configurada.");
        $url = $baseUrl . '/' . ltrim(str_replace('{instance}', rawurlencode($instance), (string) $path), '/');

        $instanceField = (string) ($cfg['fields']['instance_body'] ?? '');
        if ($instanceField !== '' && $instance !== '') {
            $body[$instanceField] = $instance;
        }

        $request = Http::timeout((int) ($cfg['timeout'] ?? 30))->acceptJson();
        $token = (string) ($cfg['token'] ?? '');
        if ($token !== '') {
            if (($cfg['auth_location'] ?? 'header') === 'query') {
                $url .= (str_contains($url, '?') ? '&' : '?') . rawurlencode($cfg['auth_query_param'] ?: 'token') . '=' . rawurlencode($token);
            } else {
                $request = $request->withHeaders([($cfg['auth_header'] ?: 'Authorization') => ($cfg['auth_prefix'] ?? '') . $token]);
            }
        }

        // status e QR são consultados a cada poucos segundos: só registra falha
        $noisy = in_array($route, ['status', 'qr_code'], true);
        $log = IntegrationLogger::begin('whatsapp', $route, $url, $body)->with(['instance' => $instance ?: null]);

        try {
            /** @var Response $response */
            $response = match (strtoupper((string) $method)) {
                'GET' => $request->get($url, $body),
                'DELETE' => $request->delete($url, $body),
                'PUT' => $request->put($url, $body),
                'PATCH' => $request->patch($url, $body),
                default => $request->post($url, $body),
            };
        } catch (\Throwable $e) {
            $log->fail('API indisponível: ' . $e->getMessage());
            throw new IntegrationException('API de WhatsApp indisponível: ' . $e->getMessage(), false, $e);
        }

        $this->lastResponse = ['status' => $response->status(), 'body' => $response->json() ?? mb_substr($response->body(), 0, 2000)];

        if (!$response->successful()) {
            $msg = $response->json('message') ?? $response->json('error') ?? mb_substr($response->body(), 0, 200);
            $text = 'API de WhatsApp respondeu HTTP ' . $response->status() . ': ' . (is_string($msg) ? $msg : json_encode($msg));
            $log->fail($text, $response->status(), $response->body());
            throw new IntegrationException($text);
        }
        if (!$noisy) {
            $log->ok($response->status(), $response->json() ?? $response->body());
        }
        return $response->json() ?? [];
    }

    protected function f(string $key): string
    {
        return (string) WhatsappApiConfig::value("fields.{$key}", '');
    }

    public function createInstance(string $name): string
    {
        $data = $this->call('create_instance', '', [$this->f('instance_name') ?: 'name' => $name]);
        $id = Arr::get($data, $this->f('res_instance_id')) ?? Arr::get($data, 'id') ?? Arr::get($data, 'instance');
        if (!$id || !is_scalar($id)) {
            throw new IntegrationException('API de WhatsApp não devolveu o ID da instância (confira "ID da instância criada" em ADM → API do WhatsApp).');
        }
        return (string) $id;
    }

    public function getQrCode(string $instanceId): ?string
    {
        $data = $this->call('qr_code', $instanceId);
        $qr = Arr::get($data, $this->f('res_qr')) ?? Arr::get($data, 'base64') ?? Arr::get($data, 'qr');
        return QrValue::normalize($qr);
    }

    public function status(string $instanceId): array
    {
        $data = $this->call('status', $instanceId);
        $status = Arr::get($data, $this->f('res_status'));
        $statusText = is_scalar($status) ? (string) $status : json_encode($status);
        $connectedValues = array_map('strtolower', (array) WhatsappApiConfig::value('connected_values', []));
        $connected = $status === true || in_array(strtolower($statusText), $connectedValues, true) || Arr::get($data, 'connected') === true;
        return [
            'connected' => $connected,
            'status' => $statusText,
            'phone' => Arr::get($data, $this->f('res_phone')),
        ];
    }

    public function listGroups(string $instanceId): array
    {
        $data = $this->call('groups', $instanceId);
        $list = $this->f('res_groups') !== '' ? Arr::get($data, $this->f('res_groups')) : null;
        if ($list === null && array_is_list($data)) {
            $list = $data;
        }
        $groups = [];
        foreach ((array) $list as $g) {
            $id = Arr::get($g, $this->f('res_group_id'));
            if ($id) {
                $groups[] = ['id' => (string) $id, 'name' => (string) (Arr::get($g, $this->f('res_group_name')) ?? $id)];
            }
        }
        return $groups;
    }

    public function sendImage(string $instanceId, string $chatId, string $imageUrl, string $caption): string
    {
        $data = $this->call('send_image', $instanceId, [
            $this->f('chat_id') => $chatId,
            $this->f('image_url') => $imageUrl,
            $this->f('caption') => $caption,
        ]);
        return (string) (Arr::get($data, $this->f('res_message_id')) ?? '');
    }

    public function sendText(string $instanceId, string $chatId, string $text): string
    {
        $data = $this->call('send_text', $instanceId, [
            $this->f('chat_id') => $chatId,
            $this->f('text') => $text,
        ]);
        return (string) (Arr::get($data, $this->f('res_message_id')) ?? '');
    }

    public function deleteInstance(string $instanceId): void
    {
        $this->call('delete_instance', $instanceId);
    }

    public function sendTyping(string $instanceId, string $chatId, int $milliseconds): void
    {
        $route = WhatsappApiConfig::value('routes.send_typing');
        if (!is_array($route) || trim((string) ($route[1] ?? '')) === '') {
            return;
        }
        $body = [$this->f('chat_id') => $chatId];
        if ($this->f('typing_ms') !== '') {
            $body[$this->f('typing_ms')] = $milliseconds;
        }
        $this->call('send_typing', $instanceId, $body);
    }
}
