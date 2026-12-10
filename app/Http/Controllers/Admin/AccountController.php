<?php

namespace App\Http\Controllers\Admin;

use App\Billing\PlanLimits;
use App\Billing\SubscriptionService;
use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\AccountLog;
use App\Models\AdminAuditLog;
use App\Models\Dispatch;
use App\Models\Group;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\StoreConnection;
use App\Models\Subscription;
use App\Models\WhatsappInstance;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AccountController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->query('status');
        $accounts = Account::with('owner', 'subscription.plan')
            ->when($request->query('q'), fn ($q, $term) => $q->where(fn ($w) => $w->where('name', 'like', "%{$term}%")
                ->orWhereHas('owner', fn ($o) => $o->where('email', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%"))))
            ->when($status === 'lifetime', fn ($q) => $q->whereHas('subscription', fn ($s) => $s->where('is_lifetime', true)))
            ->when($status && $status !== 'lifetime', fn ($q) => $q->whereHas('subscription', fn ($s) => $s->where('status', $status)->where('is_lifetime', false)))
            ->latest()->paginate(30)->withQueryString();

        return view('admin.accounts.index', ['accounts' => $accounts, 'status' => $status]);
    }

    public function show(Account $account, PlanLimits $limits)
    {
        $account->load('owner', 'users', 'subscription.plan', 'subscription.coupon');
        $id = $account->id;
        return view('admin.accounts.show', [
            'account' => $account,
            'plans' => Plan::orderBy('sort')->get(),
            'usage' => $limits->summary($account),
            'connections' => StoreConnection::withoutGlobalScopes()->where('account_id', $id)->with('store')->get(),
            'instances' => WhatsappInstance::withoutGlobalScopes()->where('account_id', $id)->get(),
            'groups' => Group::withoutGlobalScopes()->where('account_id', $id)->get(),
            'invoices' => Invoice::where('account_id', $id)->latest()->limit(20)->get(),
            'logs' => AccountLog::withoutGlobalScopes()->where('account_id', $id)->latest('created_at')->limit(20)->get(),
            'sentMonth' => Dispatch::withoutGlobalScopes()->where('account_id', $id)->where('status', 'sent')->where('sent_at', '>=', now()->startOfMonth())->count(),
        ]);
    }

    public function status(Request $request, Account $account)
    {
        $data = $request->validate(['status' => ['required', Rule::in(['active', 'suspended', 'canceled'])]]);
        $account->update(['status' => $data['status']]);
        AdminAuditLog::record('account.status', $account->id, $data);
        return back()->with('success', 'Status da conta alterado.');
    }

    public function plan(Request $request, Account $account, SubscriptionService $subs)
    {
        $data = $request->validate([
            'plan_id' => ['required', 'exists:plans,id'],
            'status' => ['nullable', Rule::in(['trial', 'active', 'past_due', 'suspended', 'canceled'])],
        ]);
        $plan = Plan::findOrFail($data['plan_id']);
        $sub = $account->subscription;
        if ($sub) {
            $subs->changePlan($sub, $plan);
            if (!empty($data['status'])) {
                $sub->update(['status' => $data['status']]);
            }
        } else {
            $sub = $subs->startTrial($account, $plan);
        }
        AdminAuditLog::record('account.plan', $account->id, $data);
        return back()->with('success', "Plano alterado para {$plan->name} (sem cobrança).");
    }

    public function lifetime(Request $request, Account $account, SubscriptionService $subs)
    {
        $data = $request->validate([
            'plan_id' => ['required', 'exists:plans,id'],
            'revoke' => ['nullable', 'boolean'],
        ]);
        if ($request->boolean('revoke')) {
            if ($account->subscription) {
                $subs->revokeLifetime($account->subscription);
            }
            AdminAuditLog::record('account.lifetime.revoke', $account->id);
            return back()->with('success', 'Vitalício removido. A conta agora precisa pagar.');
        }
        $subs->grantLifetime($account, Plan::findOrFail($data['plan_id']));
        AdminAuditLog::record('account.lifetime.grant', $account->id, $data);
        return back()->with('success', 'Plano vitalício concedido.');
    }

    public function addDays(Request $request, Account $account, SubscriptionService $subs)
    {
        $data = $request->validate(['days' => ['required', 'integer', 'min:1', 'max:3650']]);
        $sub = $account->subscription ?? abort(404);
        $subs->addDays($sub, (int) $data['days']);
        AdminAuditLog::record('account.days', $account->id, $data);
        return back()->with('success', "{$data['days']} dia(s) adicionados.");
    }

    public function impersonate(Account $account)
    {
        session(['impersonate_account_id' => $account->id]);
        AdminAuditLog::record('account.impersonate', $account->id);
        return redirect()->route('app.dashboard')->with('success', "Você está vendo o painel de {$account->name}.");
    }

    public function stopImpersonating()
    {
        $id = session()->pull('impersonate_account_id');
        abort_unless(auth()->user()->is_super_admin, 403);
        return $id ? redirect()->route('admin.accounts.show', $id) : redirect()->route('admin.dashboard');
    }
}
