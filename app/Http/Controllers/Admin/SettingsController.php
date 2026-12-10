<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\PlatformSetting;
use App\Support\Settings;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    /** chave => [rótulo, grupo, secreto?] */
    public const FIELDS = [
        'shopee_app_id' => ['App ID (coleta)', 'Shopee — conta da plataforma', false],
        'shopee_secret' => ['Secret (coleta)', 'Shopee — conta da plataforma', true],
        'shopee_collect_keywords' => ['Palavras-chave da coleta (vírgula; vazio = mais vendidos)', 'Shopee — conta da plataforma', false],
        'shopee_collect_pages' => ['Páginas por busca', 'Shopee — conta da plataforma', false],
        'ml_collect_pages' => ['Páginas de ofertas por coleta', 'Mercado Livre', false],
        'admin_alert_phone' => ['Seu celular para alertas da plataforma (com DDD)', 'Plataforma', false],
        'support_whatsapp' => ['WhatsApp de suporte exibido na landing page', 'Plataforma', false],
        'support_email' => ['E-mail de suporte', 'Plataforma', false],
        'mail_host' => ['Servidor SMTP (host)', 'E-mail (SMTP)', false],
        'mail_port' => ['Porta', 'E-mail (SMTP)', false],
        'mail_encryption' => ['Criptografia (tls, ssl ou vazio)', 'E-mail (SMTP)', false],
        'mail_username' => ['Usuário', 'E-mail (SMTP)', false],
        'mail_password' => ['Senha', 'E-mail (SMTP)', true],
        'mail_from_address' => ['E-mail remetente', 'E-mail (SMTP)', false],
        'mercadopago_access_token' => ['Access Token', 'Mercado Pago', true],
        'mercadopago_webhook_secret' => ['Secret do webhook (assinatura)', 'Mercado Pago', true],
    ];

    public function edit()
    {
        $values = [];
        foreach (self::FIELDS as $key => [$label, $group, $secret]) {
            $path = preg_replace('/_/', '.', $key, 1);
            $value = Settings::get($path);
            $values[$key] = $secret ? ($value ? '••••••••' . substr((string) $value, -4) : '') : $value;
        }
        return view('admin.settings', [
            'fields' => self::FIELDS,
            'values' => $values,
            'webhookUrl' => route('webhooks.mercadopago'),
        ]);
    }

    public function update(Request $request)
    {
        foreach (self::FIELDS as $key => [$label, $group, $secret]) {
            if (!$request->has($key)) {
                continue;
            }
            $value = trim((string) $request->input($key));
            if ($secret && ($value === '' || str_starts_with($value, '••••'))) {
                continue; // mantém o atual
            }
            PlatformSetting::setValue($key, $value === '' ? null : $value);
        }
        AdminAuditLog::record('settings.update');
        return back()->with('success', 'Configurações salvas.');
    }
}
