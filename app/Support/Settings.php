<?php

namespace App\Support;

use App\Models\PlatformSetting;

/**
 * Lê configuração: primeiro o que foi salvo no ADM, depois config/ofertas.php.
 * Ex.: Settings::get('shopee.app_id') → platform_settings 'shopee_app_id' ou config('ofertas.shopee.app_id').
 */
class Settings
{
    public static function get(string $path, mixed $default = null): mixed
    {
        $key = str_replace('.', '_', $path);
        $value = PlatformSetting::getValue($key);
        if ($value !== null && $value !== '') {
            return $value;
        }
        return config('ofertas.' . $path, $default);
    }
}
