<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\CollectStoreJob;
use App\Models\AccountOffer;
use App\Models\AdminAuditLog;
use App\Models\CatalogOffer;
use App\Models\Dispatch;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreConnection;
use App\Models\WhatsappInstance;
use App\Stores\MercadoLivre\MlHttp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HealthController extends Controller
{
    public function index()
    {
        $stores = Store::withCount('products')->get()->map(function (Store $s) {
            $s->live_offers = CatalogOffer::live()->whereHas('product', fn ($q) => $q->where('store_id', $s->id))->count();
            $s->connections = StoreConnection::withoutGlobalScopes()->where('store_id', $s->id)->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status');
            return $s;
        });

        // taxa de falha de link nas últimas 24h (alerta de mudança no gerador do ML)
        $linkErrors = AccountOffer::withoutGlobalScopes()->where('updated_at', '>=', now()->subDay())
            ->whereNotNull('error')->selectRaw('error, COUNT(*) c')->groupBy('error')->orderByDesc('c')->limit(10)->get();

        return view('admin.health', [
            'stores' => $stores,
            'instances' => WhatsappInstance::withoutGlobalScopes()->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status'),
            'queue' => [
                'jobs' => DB::table('jobs')->count(),
                'failed' => DB::table('failed_jobs')->count(),
                'approved' => AccountOffer::withoutGlobalScopes()->where('status', 'approved')->count(),
                'queued' => AccountOffer::withoutGlobalScopes()->where('status', 'queued')->count(),
            ],
            'dispatch24h' => Dispatch::withoutGlobalScopes()->where('sent_at', '>=', now()->subDay())->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status'),
            'linkErrors' => $linkErrors,
            'products' => Product::count(),
            'runs' => \App\Models\CollectRun::with('store')->latest('started_at')->limit(30)->get(),
        ]);
    }

    public function collect(Store $store)
    {
        if ($reason = app(\App\Services\Catalog\CatalogCollector::class)->skipReason($store->key)) {
            return back()->with('error', $reason);
        }
        CollectStoreJob::dispatch($store->key);
        AdminAuditLog::record('store.collect', null, ['store' => $store->key]);
        return back()->with('success', "Coleta de {$store->name} enfileirada. Ela roda no worker da fila (php artisan queue:work).");
    }

    public function credentials(Request $request, Store $store)
    {
        $creds = $store->platform_credentials ?? [];
        if ($store->key === 'ml') {
            $data = $request->validate(['cookies' => ['nullable', 'string']]);
            if (!empty($data['cookies'])) {
                $creds['cookies'] = MlHttp::normalizeCookies($data['cookies']);
            }
            \App\Models\PlatformSetting::setValue('ml_auto_collect', $request->boolean('auto_collect') ? '1' : null);
        }
        $store->update(['platform_credentials' => $creds, 'active' => $request->boolean('active', true)]);
        AdminAuditLog::record('store.credentials', null, ['store' => $store->key]);
        return back()->with('success', "Credenciais de coleta de {$store->name} salvas.");
    }
}
