<?php

namespace App\Services;

use App\Contracts\WhatsappGateway;
use App\Models\CollectRun;
use App\Models\IntegrationLog;
use App\Models\Store;
use App\Support\Settings;
use App\Whatsapp\WhatsappApiConfig;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Vigia a plataforma e avisa o ADM (WhatsApp + painel) quando algo foge do normal:
 * coleta parada, muitas falhas no WhatsApp, gerador de links do ML quebrado, fila travada.
 * Cada alerta repete no máximo a cada 2 horas.
 */
class PlatformAlerts
{
    public function __construct(protected WhatsappGateway $whatsapp)
    {
    }

    /** @return array<int, array{key: string, level: string, title: string, message: string}> */
    public function detect(): array
    {
        $alerts = [];
        $hourAgo = now()->subHour();

        foreach (Store::where('active', true)->get() as $store) {
            if ($store->last_collect_status === 'skipped' || app(\App\Services\Catalog\CatalogCollector::class)->skipReason($store->key)) {
                continue;
            }
            $last = CollectRun::where('store_id', $store->id)->latest('started_at')->first();
            if ($last && $last->status === 'error') {
                $alerts[] = ['key' => "collect-error-{$store->key}", 'level' => 'danger', 'title' => "Coleta {$store->name} falhando",
                    'message' => mb_substr((string) $last->error, 0, 200)];
            } elseif ($store->last_collect_at && $store->last_collect_at->lt(now()->subHours(3))) {
                $alerts[] = ['key' => "collect-stale-{$store->key}", 'level' => 'warning', 'title' => "Coleta {$store->name} parada",
                    'message' => 'Última coleta ' . $store->last_collect_at->diffForHumans() . '. O agendador e a fila estão rodando?'];
            }
        }

        $wa = IntegrationLog::where('service', 'whatsapp')->whereIn('action', ['send_image', 'send_text'])->where('created_at', '>=', $hourAgo)
            ->selectRaw("SUM(status = 'error') errors, COUNT(*) total")->first();
        if ($wa && (int) $wa->errors >= 5 && $wa->errors / max(1, $wa->total) >= 0.3) {
            $alerts[] = ['key' => 'whatsapp-errors', 'level' => 'danger', 'title' => 'Muitas falhas no envio de WhatsApp',
                'message' => "{$wa->errors} de {$wa->total} envios falharam na última hora."];
        }

        $ml = IntegrationLog::where('service', 'ml')->where('action', 'generate_link')->where('status', 'error')->where('created_at', '>=', $hourAgo)
            ->selectRaw('COUNT(*) total, COUNT(DISTINCT account_id) accounts')->first();
        if ($ml && (int) $ml->total >= 5 && (int) $ml->accounts >= 2) {
            $alerts[] = ['key' => 'ml-link-errors', 'level' => 'danger', 'title' => 'Gerador de links do ML com erro em várias contas',
                'message' => "{$ml->total} falhas em {$ml->accounts} contas na última hora. O Mercado Livre pode ter mudado o gerador."];
        }

        $failedJobs = DB::table('failed_jobs')->where('failed_at', '>=', $hourAgo)->count();
        if ($failedJobs >= 3) {
            $alerts[] = ['key' => 'failed-jobs', 'level' => 'warning', 'title' => 'Tarefas com falha na fila',
                'message' => "{$failedJobs} tarefas falharam na última hora (ADM → Sistema)."];
        }
        $stuck = DB::table('jobs')->where('created_at', '<', now()->subMinutes(30)->timestamp)->count();
        if ($stuck >= 10) {
            $alerts[] = ['key' => 'queue-stuck', 'level' => 'danger', 'title' => 'Fila parada',
                'message' => "{$stuck} tarefas esperando há mais de 30 minutos. O worker (php artisan queue:work) está rodando?"];
        }

        $mp = IntegrationLog::where('service', 'mercadopago')->where('status', 'error')->where('created_at', '>=', $hourAgo)->count();
        if ($mp >= 3) {
            $alerts[] = ['key' => 'mercadopago-errors', 'level' => 'warning', 'title' => 'Erros no Mercado Pago',
                'message' => "{$mp} chamadas/webhooks com erro na última hora."];
        }

        return $alerts;
    }

    /** Detecta, registra no painel e avisa por WhatsApp (com limite de repetição). */
    public function run(): array
    {
        $alerts = $this->detect();
        $sent = [];
        foreach ($alerts as $alert) {
            $key = 'platform-alert:' . $alert['key'];
            if (Cache::has($key)) {
                continue;
            }
            Cache::put($key, 1, now()->addHours(2));
            $this->remember($alert);
            $this->notifyAdmin($alert);
            $sent[] = $alert['key'];
        }
        return $sent;
    }

    public static function recent(): array
    {
        return Cache::get('platform-alerts-list', []);
    }

    protected function remember(array $alert): void
    {
        $list = Cache::get('platform-alerts-list', []);
        array_unshift($list, $alert + ['at' => now()->toDateTimeString()]);
        Cache::forever('platform-alerts-list', array_slice($list, 0, 30));
    }

    protected function notifyAdmin(array $alert): void
    {
        $instance = (string) WhatsappApiConfig::value('notify_instance', '');
        $phone = preg_replace('/\D/', '', (string) Settings::get('admin.alert_phone', ''));
        if ($instance === '' || strlen($phone) < 10) {
            return;
        }
        if (strlen($phone) <= 11) {
            $phone = '55' . $phone;
        }
        $chat = str_replace('{phone}', $phone, (string) WhatsappApiConfig::value('notify_chat_format', '{phone}'));
        try {
            $this->whatsapp->sendText($instance, $chat, "🚨 *{$alert['title']}*\n{$alert['message']}\n\n— " . config('app.name') . ' (alerta da plataforma)');
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
