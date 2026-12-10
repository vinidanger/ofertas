<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\WhatsappInstance;
use App\Services\AccountNotifier;
use App\Services\Logging\IntegrationLogger;
use App\Whatsapp\AntibanPolicy;
use App\Whatsapp\WhatsappApiConfig;
use App\Whatsapp\WzaxGateway;
use Illuminate\Http\Request;

/**
 * Eventos do wZax sobre os números: conectado, desconectado, deslogado, QR e ban temporário.
 * Envelope: {"event": "...", "instance_id": "TOKEN_DA_INSTÂNCIA", "data": {...}}
 */
class WzaxWebhookController extends Controller
{
    public function __invoke(Request $request, string $secret, AntibanPolicy $antiban, AccountNotifier $notifier)
    {
        abort_unless(hash_equals(WhatsappApiConfig::wzaxWebhookSecret(), $secret), 404);

        $event = (string) $request->input('event');
        $token = (string) $request->input('instance_id');
        $data = (array) $request->input('data', []);
        $log = IntegrationLogger::begin('whatsapp', 'webhook', 'wzax:' . $event, ['event' => $event, 'instance' => WzaxGateway::maskToken($token), 'data' => $data], 'in');

        $instance = $token !== '' ? WhatsappInstance::withoutGlobalScopes()->where('external_instance_id', $token)->first() : null;
        if (!$instance) {
            $log->ok(200, 'instância desconhecida — ignorado');
            return response()->json(['ok' => true]);
        }
        $log->with(['account_id' => $instance->account_id]);
        $account = Account::find($instance->account_id);
        $wasConnected = $instance->status === 'connected';

        switch ($event) {
            case 'instance.connected':
                $instance->update([
                    'status' => 'connected',
                    'phone' => $data['phone'] ?? $instance->phone,
                    'connected_at' => $instance->connected_at ?? now(),
                    'last_seen_at' => now(),
                ]);
                break;
            case 'instance.qrcode':
                $instance->update(['status' => 'qr_pending', 'last_seen_at' => now()]);
                break;
            case 'instance.disconnected':
            case 'instance.logged_out':
                $instance->update(['status' => 'disconnected', 'last_seen_at' => now()]);
                if ($wasConnected && $account) {
                    $notifier->notify($account, 'WhatsApp desconectado', "O número \"{$instance->name}\" " . ($event === 'instance.logged_out' ? 'foi deslogado' : 'desconectou') . '. Abra o painel e leia o QR Code novamente.', 'warning', 'wa-' . $instance->id);
                }
                break;
            case 'instance.temporary_ban':
                $seconds = (int) ($data['expire_seconds'] ?? 86400);
                $antiban->pause($instance, (int) ceil($seconds / 60), 'Bloqueio temporário do WhatsApp: ' . ($data['reason'] ?? 'muitas mensagens'), true);
                break;
        }

        $log->ok(200, $event);
        return response()->json(['ok' => true]);
    }
}
