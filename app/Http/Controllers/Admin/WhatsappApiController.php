<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Whatsapp\HttpWhatsappGateway;
use App\Whatsapp\WhatsappApiConfig;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** ADM configura a API de WhatsApp pelo painel (sem mexer em arquivo). */
class WhatsappApiController extends Controller
{
    public function edit()
    {
        $cfg = WhatsappApiConfig::get();
        return view('admin.whatsapp-api', [
            'cfg' => $cfg,
            'antiban' => app(\App\Whatsapp\AntibanPolicy::class)->config(),
            'presets' => \App\Whatsapp\AntibanPolicy::presets(),
            'hasToken' => ($cfg['token'] ?? '') !== '',
            'tokenHint' => ($cfg['token'] ?? '') !== '' ? '••••••' . substr($cfg['token'], -4) : '',
            'driver' => WhatsappApiConfig::driver(),
            'wzaxTokenHint' => WhatsappApiConfig::wzaxToken() !== '' ? '••••••' . substr(WhatsappApiConfig::wzaxToken(), -4) : '',
            'wzaxWebhook' => WhatsappApiConfig::wzaxWebhookUrl(),
            'wzaxWebhookLocal' => route('webhooks.wzax', '***'),
        ]);
    }

    /** wZax (padrão): só o token da conta e alguns ajustes. */
    public function wzax(Request $request)
    {
        $data = $request->validate([
            'wzax_base_url' => ['required', 'url', 'max:255'],
            'wzax_token' => ['nullable', 'string', 'max:500'],
            'notify_instance' => ['nullable', 'string', 'max:120'],
            'timeout' => ['required', 'integer', 'min:5', 'max:120'],
        ]);
        WhatsappApiConfig::saveWzax([
            'driver' => 'wzax',
            'wzax' => ['base_url' => rtrim($data['wzax_base_url'], '/'), 'webhook_enabled' => $request->boolean('webhook_enabled')],
            'notify_instance' => trim((string) ($data['notify_instance'] ?? '')),
            'notify_chat_format' => '{phone}',
            'timeout' => (int) $data['timeout'],
        ], $data['wzax_token'] ?? null);
        AdminAuditLog::record('whatsapp_api.wzax', null, ['base_url' => $data['wzax_base_url'], 'token_changed' => !empty($data['wzax_token'])]);
        $msg = 'wZax configurado como provedor de WhatsApp.';
        // números criados antes de haver URL pública passam a receber os eventos
        if ($request->boolean('webhook_enabled') && WhatsappApiConfig::wzaxWebhookUrl()) {
            $r = app(\App\Whatsapp\WzaxGateway::class)->syncWebhooks();
            $msg .= " Webhook configurado em {$r['updated']} número(s)" . ($r['failed'] ? ", {$r['failed']} falharam (veja os logs)." : '.');
        }
        return back()->with('success', $msg);
    }

    /** Troca de provedor sem mexer no resto da configuração. */
    public function driver(Request $request)
    {
        $data = $request->validate(['driver' => ['required', Rule::in(['wzax', 'custom'])]]);
        WhatsappApiConfig::saveWzax(['driver' => $data['driver']], null);
        AdminAuditLog::record('whatsapp_api.driver', null, $data);
        return back()->with('success', $data['driver'] === 'wzax' ? 'Usando o wZax (padrão).' : 'Usando a sua API própria. Confira as rotas e campos abaixo.');
    }

    public function update(Request $request)
    {
        $routeRules = [];
        foreach (array_keys(WhatsappApiConfig::ROUTES) as $r) {
            $routeRules["routes.{$r}.method"] = ['required', Rule::in(['GET', 'POST', 'PUT', 'PATCH', 'DELETE'])];
            $routeRules["routes.{$r}.path"] = [in_array($r, WhatsappApiConfig::OPTIONAL_ROUTES, true) ? 'nullable' : 'required', 'string', 'max:255'];
        }
        $fieldRules = [];
        foreach (array_keys(WhatsappApiConfig::REQUEST_FIELDS + WhatsappApiConfig::RESPONSE_FIELDS) as $f) {
            $fieldRules["fields.{$f}"] = ['nullable', 'string', 'max:120'];
        }

        $data = $request->validate([
            'base_url' => ['required', 'url', 'max:255'],
            'token' => ['nullable', 'string', 'max:2000'],
            'auth_location' => ['required', Rule::in(['header', 'query'])],
            'auth_header' => ['nullable', 'string', 'max:60'],
            'auth_prefix' => ['nullable', 'string', 'max:30'],
            'auth_query_param' => ['nullable', 'string', 'max:60'],
            'timeout' => ['required', 'integer', 'min:5', 'max:120'],
            'connected_values' => ['nullable', 'string', 'max:300'],
            'notify_instance' => ['nullable', 'string', 'max:120'],
            'notify_chat_format' => ['required', 'string', 'max:120'],
        ] + $routeRules + $fieldRules, [
            'base_url.required' => 'Informe a URL base da sua API.',
        ]);

        $routes = [];
        foreach (array_keys(WhatsappApiConfig::ROUTES) as $r) {
            $routes[$r] = [$data['routes'][$r]['method'], (string) ($data['routes'][$r]['path'] ?? '')];
        }
        $fields = [];
        foreach (array_keys(WhatsappApiConfig::REQUEST_FIELDS + WhatsappApiConfig::RESPONSE_FIELDS) as $f) {
            $fields[$f] = trim((string) ($data['fields'][$f] ?? ''));
        }

        WhatsappApiConfig::save([
            'driver' => 'custom',
            'wzax' => WhatsappApiConfig::value('wzax', []),
            'base_url' => rtrim($data['base_url'], '/'),
            'auth_location' => $data['auth_location'],
            'auth_header' => ($data['auth_header'] ?? null) ?: 'Authorization',
            // prefixo pode ter espaço no fim ("Bearer ") — não usar trim
            'auth_prefix' => (string) $request->input('auth_prefix', ''),
            'auth_query_param' => ($data['auth_query_param'] ?? null) ?: 'token',
            'timeout' => (int) $data['timeout'],
            'routes' => $routes,
            'fields' => $fields,
            'connected_values' => array_values(array_filter(array_map('trim', explode(',', (string) ($data['connected_values'] ?? ''))))),
            'notify_instance' => trim((string) ($data['notify_instance'] ?? '')),
            'notify_chat_format' => trim($data['notify_chat_format']),
        ], $data['token'] ?? null);

        AdminAuditLog::record('whatsapp_api.update', null, ['base_url' => $data['base_url'], 'token_changed' => !empty($data['token'])]);
        return back()->with('success', 'Configuração da API de WhatsApp salva.');
    }

    /** Regras antiban (ritmo humano por número). */
    public function antiban(Request $request)
    {
        $int = fn (int $min, int $max) => ['required', 'integer', "min:{$min}", "max:{$max}"];
        $data = $request->validate([
            'quiet_start' => ['nullable', 'date_format:H:i'],
            'quiet_end' => ['nullable', 'date_format:H:i'],
            'gap_min_seconds' => $int(0, 3600),
            'gap_max_seconds' => array_merge($int(0, 7200), ['gte:gap_min_seconds']),
            'group_interval_floor' => $int(1, 240),
            'group_interval_jitter_pct' => $int(0, 300),
            'same_product_gap_minutes' => $int(0, 1440),
            'max_per_hour' => $int(0, 1000),
            'max_per_day' => $int(1, 10000),
            'burst_size' => $int(0, 500),
            'burst_pause_min_minutes' => $int(1, 600),
            'burst_pause_max_minutes' => array_merge($int(1, 1200), ['gte:burst_pause_min_minutes']),
            'warmup_days' => $int(1, 90),
            'warmup_start_per_day' => $int(1, 10000),
            'typing_chars_per_second' => $int(5, 100),
            'typing_max_seconds' => $int(0, 30),
            'failure_pause_after' => $int(0, 50),
            'failure_pause_minutes' => $int(1, 1440),
            'rate_limit_pause_minutes' => $int(1, 1440),
        ], [
            'gap_max_seconds.gte' => 'O intervalo máximo entre mensagens precisa ser maior ou igual ao mínimo.',
            'burst_pause_max_minutes.gte' => 'A pausa máxima precisa ser maior ou igual à mínima.',
        ]);
        foreach (['enabled', 'warmup_enabled', 'typing_enabled', 'rotate_templates'] as $flag) {
            $data[$flag] = $request->boolean($flag);
        }
        $data['quiet_start'] = $data['quiet_start'] ?? '';
        $data['quiet_end'] = $data['quiet_end'] ?? '';
        WhatsappApiConfig::saveAntiban($data);
        AdminAuditLog::record('whatsapp_api.antiban', null, $data);
        return back()->with('success', 'Regras antiban salvas. Valem a partir do próximo envio.');
    }

    /** Testa a configuração: status de uma instância ou envio de texto para um número. */
    public function test(Request $request)
    {
        /** @var \App\Whatsapp\WzaxGateway|HttpWhatsappGateway $gateway */
        $gateway = app(\App\Contracts\WhatsappGateway::class);
        $data = $request->validate([
            'test' => ['required', Rule::in(['status', 'groups', 'send_text', 'account'])],
            'instance' => ['required_unless:test,account', 'nullable', 'string', 'max:120'],
            'to' => ['required_if:test,send_text', 'nullable', 'string', 'max:120'],
        ]);

        try {
            $result = match ($data['test']) {
                'account' => method_exists($gateway, 'listInstances')
                    ? ['instancias_na_conta' => count($list = $gateway->listInstances()), 'nomes' => array_slice(array_map(fn ($i) => ($i['name'] ?? '?') . ' — ' . ($i['status'] ?? '?'), $list), 0, 10)]
                    : throw new \App\Exceptions\IntegrationException('Teste disponível só no wZax.'),
                'status' => $gateway->status($data['instance']),
                'groups' => ['grupos_encontrados' => count($list = $gateway->listGroups($data['instance'])), 'primeiros' => array_slice($list, 0, 5)],
                'send_text' => ['message_id' => $gateway->sendText($data['instance'], $data['to'], '✅ Teste da API de WhatsApp — ' . config('app.name'))],
            };
            $ok = true;
            $message = 'Funcionou.';
        } catch (\Throwable $e) {
            $ok = false;
            $result = null;
            $message = $e->getMessage();
        }

        return back()->withInput()->with('wa_test', [
            'ok' => $ok,
            'message' => $message,
            'interpreted' => $result,
            'raw' => $gateway->lastResponse,
        ]);
    }
}
