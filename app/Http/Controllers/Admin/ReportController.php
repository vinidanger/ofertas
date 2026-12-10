<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Dispatch;
use App\Models\IntegrationLog;
use App\Models\Invoice;
use App\Models\LinkClick;
use App\Models\Subscription;
use App\Support\Csv;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Relatórios do negócio (receita, clientes) e da operação (envios, falhas por serviço). */
class ReportController extends Controller
{
    public function index()
    {
        $months = [];
        $start = CarbonImmutable::now()->startOfMonth()->subMonths(11);
        for ($m = $start; $m->lte(now()); $m = $m->addMonth()) {
            $key = $m->format('Y-m');
            $end = $m->endOfMonth();
            $months[$key] = [
                'label' => $m->translatedFormat('M/y'),
                'revenue' => (float) Invoice::where('status', 'paid')->whereBetween('paid_at', [$m, $end])->sum('amount'),
                'new_accounts' => Account::whereBetween('created_at', [$m, $end])->count(),
                'canceled' => Subscription::where('status', 'canceled')->whereBetween('updated_at', [$m, $end])->count(),
                'sends' => Dispatch::withoutGlobalScopes()->where('status', 'sent')->whereBetween('sent_at', [$m, $end])->count(),
            ];
        }

        $since = now()->subDays(30);
        $daily = Dispatch::withoutGlobalScopes()->where('sent_at', '>=', $since->copy()->startOfDay())
            ->selectRaw('DATE(sent_at) d, status, COUNT(*) c')->groupBy('d', 'status')->get()
            ->groupBy('d')->map(fn ($rows) => ['sent' => (int) $rows->where('status', 'sent')->sum('c'), 'failed' => (int) $rows->where('status', 'failed')->sum('c')]);
        $series = [];
        for ($d = CarbonImmutable::parse($since)->startOfDay(); $d->lte(now()); $d = $d->addDay()) {
            $series[$d->toDateString()] = $daily[$d->toDateString()] ?? ['sent' => 0, 'failed' => 0];
        }

        $services = IntegrationLog::where('created_at', '>=', now()->subDays(7))
            ->selectRaw("service, SUM(status = 'success') ok, SUM(status = 'error') err, AVG(duration_ms) ms")
            ->groupBy('service')->get();

        $topAccounts = Dispatch::withoutGlobalScopes()->where('status', 'sent')->where('sent_at', '>=', $since)
            ->selectRaw('account_id, COUNT(*) c')->groupBy('account_id')->orderByDesc('c')->limit(10)->get()
            ->map(fn ($r) => ['account' => Account::find($r->account_id), 'sends' => $r->c,
                'clicks' => LinkClick::withoutGlobalScopes()->where('account_id', $r->account_id)->where('is_bot', false)->where('clicked_at', '>=', $since)->count()]);

        $plans = Subscription::query()->whereIn('subscriptions.id', Subscription::selectRaw('MAX(id)')->groupBy('account_id'))
            ->where(fn ($q) => $q->whereIn('subscriptions.status', ['trial', 'active', 'past_due'])->orWhere('subscriptions.is_lifetime', true))->join('plans', 'plans.id', '=', 'subscriptions.plan_id')
            ->selectRaw('plans.name, subscriptions.status, subscriptions.is_lifetime, COUNT(*) c')->groupBy('plans.name', 'subscriptions.status', 'subscriptions.is_lifetime')->get();

        $trialConversion = $this->trialConversion();

        return view('admin.reports', compact('months', 'series', 'services', 'topAccounts', 'plans', 'trialConversion'));
    }

    /** % de contas criadas há 7–90 dias que já pagaram alguma fatura. */
    protected function trialConversion(): ?float
    {
        $ids = Account::whereBetween('created_at', [now()->subDays(90), now()->subDays(7)])->pluck('id');
        if ($ids->isEmpty()) {
            return null;
        }
        $paid = Invoice::whereIn('account_id', $ids)->where('status', 'paid')->distinct()->count('account_id');
        return round($paid / $ids->count() * 100, 1);
    }

    public function export(string $type)
    {
        return match ($type) {
            'clientes' => Csv::download('clientes-' . date('Ymd') . '.csv',
                ['ID', 'Conta', 'Dono', 'E-mail', 'Celular', 'Plano', 'Assinatura', 'Forma de pagamento', 'Vence em', 'Criada em', 'Envios 30d'],
                (function () {
                    foreach (Account::with('owner', 'subscription.plan')->orderBy('id')->cursor() as $a) {
                        $s = $a->subscription;
                        yield [$a->id, $a->name, $a->owner?->name, $a->owner?->email, $a->owner?->phone, $s?->plan?->name, $s?->statusLabel(), $s?->payment_method,
                            $s?->current_period_end?->format('d/m/Y'), $a->created_at->format('d/m/Y'),
                            Dispatch::withoutGlobalScopes()->where('account_id', $a->id)->where('status', 'sent')->where('sent_at', '>=', now()->subDays(30))->count()];
                    }
                })()),
            'faturas' => Csv::download('faturas-' . date('Ymd') . '.csv',
                ['Fatura', 'Conta', 'Valor', 'Status', 'Forma', 'Vencimento', 'Pago em', 'ID Mercado Pago'],
                (function () {
                    foreach (Invoice::with('account')->orderBy('id')->cursor() as $i) {
                        yield [$i->id, $i->account?->name, (float) $i->amount, $i->statusLabel(), $i->method, $i->due_date->format('d/m/Y'), $i->paid_at?->format('d/m/Y H:i'), $i->gateway_payment_id];
                    }
                })()),
            default => abort(404),
        };
    }
}
