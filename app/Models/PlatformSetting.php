<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/**
 * Configurações da plataforma editáveis no ADM (sobrepõem o .env).
 * Chaves sensíveis são gravadas criptografadas.
 */
class PlatformSetting extends Model
{
    public const SECRET_KEYS = ['shopee_secret', 'ml_access_token', 'mercadopago_access_token', 'mercadopago_webhook_secret', 'whatsapp_token', 'wzax_token', 'wzax_webhook_secret', 'mail_password'];

    protected $fillable = ['key', 'value'];

    public static function getValue(string $key, mixed $default = null): mixed
    {
        try {
            $all = Cache::rememberForever('platform_settings', fn () => static::pluck('value', 'key')->all());
        } catch (\Throwable) {
            return $default;
        }
        $value = $all[$key] ?? null;
        if ($value === null || $value === '') {
            return $default;
        }
        if (in_array($key, self::SECRET_KEYS, true)) {
            try {
                return Crypt::decryptString($value);
            } catch (\Throwable) {
                return $default;
            }
        }
        return $value;
    }

    public static function setValue(string $key, mixed $value): void
    {
        if ($value !== null && $value !== '' && in_array($key, self::SECRET_KEYS, true)) {
            $value = Crypt::encryptString((string) $value);
        }
        static::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget('platform_settings');
    }
}
