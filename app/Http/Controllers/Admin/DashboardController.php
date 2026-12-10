<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Dispatch;
use App\Models\Invoice;
use App\Models\Store;
use App\Models\Subscription;

class DashboardController extends Controller
{
    public function index()
    {
        $subs = Subscription::with('plan')->whereIn('id', Subscription::selectRaw('MAX(id)')->groupBy('account_id'))->get();

        $mrr = $subs->filter(fn ($s) => !$s->is_lifetime && in_array($s->status, ['active', 'past_due'], true))
            ->sum(fn ($s) => $s->nextAmount());

        $byStatus = $subs->groupBy(fn ($s) => $s->is_lifetime ? 'lifetime' : $s->status)->map->count();

        return view('admin.dashboard', [
            'mrr' => $mrr,
            'byStatus' => $byStatus,
            'accountsTotal' => Account::count(),
            'newThisMonth' => Account::where('created_at', '>=', now()->startOfMonth())->count(),
            'canceledThisMonth' => Subscription::where('status', 'canceled')->where('updated_at', '>=', now()->startOfMonth())->count(),
            'revenueMonth' => Invoice::where('status', 'paid')->where('paid_at', '>=', now()->startOfMonth())->sum('amount'),
            'sendsToday' => Dispatch::withoutGlobalScopes()->where('status', 'sent')->where('sent_at', '>=', now()->startOfDay())->count(),
            'failsToday' => Dispatch::withoutGlobalScopes()->where('status', 'failed')->where('sent_at', '>=', now()->startOfDay())->count(),
            'stores' => Store::all(),
            'recentAccounts' => Account::with('owner', 'subscription.plan')->latest()->limit(8)->get(),
            'alerts' => array_slice(\App\Services\PlatformAlerts::recent(), 0, 5),
            'errors24h' => \App\Models\IntegrationLog::where('status', 'error')->where('created_at', '>=', now()->subDay())->count(),
            'overdue' => Invoice::with('account')->where('status', 'overdue')->latest('due_date')->limit(8)->get(),
        ]);
    }
}
