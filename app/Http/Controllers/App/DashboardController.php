<?php

namespace App\Http\Controllers\App;

use App\Models\AccountLog;
use App\Models\AccountOffer;
use App\Models\Dispatch;
use App\Models\Group;
use App\Models\StoreConnection;
use App\Models\WhatsappInstance;

class DashboardController extends AppController
{
    public function index()
    {
        $account = $this->account();

        $connections = StoreConnection::with('store')->get();
        $instances = WhatsappInstance::all();
        $groupsCount = Group::count();

        $steps = [
            ['label' => 'Conectar um número de WhatsApp', 'done' => $instances->where('status', 'connected')->isNotEmpty(), 'route' => route('app.whatsapp.index')],
            ['label' => 'Cadastrar um grupo', 'done' => $groupsCount > 0, 'route' => route('app.groups.create')],
            ['label' => 'Conectar Shopee ou Mercado Livre', 'done' => $connections->where('status', 'ok')->isNotEmpty(), 'route' => route('app.connections.index')],
            ['label' => 'Aprovar sua primeira oferta', 'done' => Dispatch::where('status', 'sent')->exists(), 'route' => route('app.offers.index')],
        ];

        $stats = [
            'sent_today' => Dispatch::where('status', 'sent')->where('sent_at', '>=', now()->startOfDay())->count(),
            'sent_month' => Dispatch::where('status', 'sent')->where('sent_at', '>=', now()->startOfMonth())->count(),
            'pending' => AccountOffer::where('status', 'pending')->count(),
            'queue' => AccountOffer::whereIn('status', ['approved', 'queued'])->count(),
        ];

        return view('app.dashboard', [
            'account' => $account,
            'subscription' => $account->subscription,
            'steps' => $steps,
            'stats' => $stats,
            'connections' => $connections,
            'instances' => $instances,
            'usage' => $this->limits()->summary($account),
            'recentDispatches' => Dispatch::with('product.store', 'group')->latest('sent_at')->limit(8)->get(),
            'logs' => AccountLog::where('level', '!=', 'info')->latest('created_at')->limit(5)->get(),
        ]);
    }
}
