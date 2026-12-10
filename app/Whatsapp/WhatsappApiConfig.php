<?php

namespace App\Whatsapp;

use App\Models\PlatformSetting;

/**
 * Configuração da API de WhatsApp, editada pelo ADM no painel (ADM → API do WhatsApp).
 * Fica no banco (platform_settings): 'whatsapp_api' = JSON com rotas/campos, 'whatsapp_token' = criptografado.
 * config/ofertas.php só fornece os valores iniciais.
 */
class WhatsappApiConfig
{
    public const ROUTES = [
        'create_instance' => 'Criar número (instância)',
        'qr_code' => 'Obter QR Code',
        'status' => 'Status do número',
        'groups' => 'Listar grupos',
        'send_image' => 'Enviar imagem com legenda',
        'send_text' => 'Enviar texto',
        'delete_instance' => 'Remover número',
        'send_typing' => '"Digitando…" (opcional — deixe o caminho vazio se não tiver)',
    ];

    /** Rotas que podem ficar sem caminho. */
    public const OPTIONAL_ROUTES = ['send_typing'];

    public const REQUEST_FIELDS = [
        'instance_name' => 'Nome da instância (ao criar)',
        'chat_id' => 'ID do grupo/contato',
        'image_url' => 'URL da imagem',
        'caption' => 'Legenda da imagem',
        'text' => 'Texto da mensagem',
        'instance_body' => 'ID da instância no corpo (deixe vazio se vai na URL)',
        'typing_ms' => 'Duração do "digitando" em ms (rota opcional)',
    ];

    public const RESPONSE_FIELDS = [
        'res_instance_id' => 'ID da instância criada',
        'res_qr' => 'QR Code (base64 ou URL)',
        'res_status' => 'Status da conexão',
        'res_phone' => 'Telefone conectado',
        'res_groups' => 'Lista de grupos',
        'res_group_id' => 'ID do grupo (dentro da lista)',
        'res_group_name' => 'Nome do grupo (dentro da lista)',
        'res_message_id' => 'ID da mensagem enviada',
    ];

    protected static ?array $cache = null;

    public static function get(): array
    {
        if (static::$cache !== null) {
            return static::$cache;
        }
        $defaults = config('ofertas.whatsapp');
        $saved = json_decode((string) PlatformSetting::getValue('whatsapp_api', ''), true) ?: [];

        $config = array_replace_recursive($defaults, $saved);
        $config['token'] = (string) (PlatformSetting::getValue('whatsapp_token') ?? $defaults['token'] ?? '');
        return static::$cache = $config;
    }

    public static function value(string $path, mixed $default = null): mixed
    {
        return data_get(static::get(), $path, $default);
    }

    public static function save(array $data, ?string $token): void
    {
        // preserva a seção antiban (salva em outro formulário)
        $saved = json_decode((string) PlatformSetting::getValue('whatsapp_api', ''), true) ?: [];
        if (isset($saved['antiban']) && !isset($data['antiban'])) {
            $data['antiban'] = $saved['antiban'];
        }
        PlatformSetting::setValue('whatsapp_api', json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        if ($token !== null && $token !== '') {
            PlatformSetting::setValue('whatsapp_token', $token);
        }
        static::flush();
    }

    /** Regras antiban salvas pelo ADM (sem os padrões). */
    public static function savedAntiban(): array
    {
        $saved = json_decode((string) PlatformSetting::getValue('whatsapp_api', ''), true) ?: [];
        return (array) ($saved['antiban'] ?? []);
    }

    /** Salva só as regras antiban. */
    public static function saveAntiban(array $rules): void
    {
        $saved = json_decode((string) PlatformSetting::getValue('whatsapp_api', ''), true) ?: [];
        $saved['antiban'] = $rules;
        PlatformSetting::setValue('whatsapp_api', json_encode($saved, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        static::flush();
    }

    public static function flush(): void
    {
        static::$cache = null;
    }

    public static function driver(): string
    {
        return static::value('driver', 'wzax') === 'custom' ? 'custom' : 'wzax';
    }

    public static function wzaxToken(): string
    {
        return (string) (PlatformSetting::getValue('wzax_token') ?? '');
    }

    public static function saveWzax(array $data, ?string $token): void
    {
        $saved = json_decode((string) PlatformSetting::getValue('whatsapp_api', ''), true) ?: [];
        $saved['driver'] = $data['driver'];
        $saved['wzax'] = array_merge((array) ($saved['wzax'] ?? []), $data['wzax'] ?? []);
        foreach (['notify_instance', 'notify_chat_format', 'timeout'] as $k) {
            if (array_key_exists($k, $data)) {
                $saved[$k] = $data[$k];
            }
        }
        PlatformSetting::setValue('whatsapp_api', json_encode($saved, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        if ($token !== null && $token !== '') {
            PlatformSetting::setValue('wzax_token', $token);
        }
        static::flush();
    }

    /** Segredo que vai na URL do webhook do wZax (gerado uma vez). */
    public static function wzaxWebhookSecret(): string
    {
        $secret = (string) (PlatformSetting::getValue('wzax_webhook_secret') ?? '');
        if ($secret === '') {
            $secret = \Illuminate\Support\Str::random(40);
            PlatformSetting::setValue('wzax_webhook_secret', $secret);
        }
        return $secret;
    }

    /** URL do webhook (só quando o sistema está num endereço público HTTPS). */
    public static function wzaxWebhookUrl(): ?string
    {
        if (!static::value('wzax.webhook_enabled', true)) {
            return null;
        }
        $url = route('webhooks.wzax', static::wzaxWebhookSecret());
        return str_starts_with($url, 'https://') ? $url : null;
    }

    public static function isConfigured(): bool
    {
        if (static::driver() === 'wzax') {
            return static::wzaxToken() !== '';
        }
        return trim((string) static::value('base_url')) !== '';
    }
}
