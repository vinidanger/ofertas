<?php

namespace App\Http\Middleware;

use App\Models\Account;
use App\Tenancy\CurrentAccount;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Define a conta (tenant) da requisição do painel /app. */
class ResolveAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $account = null;

        // ADM "entrou" na conta de um cliente
        if ($user->is_super_admin && ($impersonated = session('impersonate_account_id'))) {
            $account = Account::find($impersonated);
        }
        $account ??= $user->currentAccount();

        if (!$account) {
            if ($user->is_super_admin) {
                return redirect()->route('admin.dashboard');
            }
            abort(403, 'Usuário sem conta vinculada.');
        }

        if ($account->status === Account::STATUS_CANCELED && !session('impersonate_account_id')) {
            $allowed = $request->routeIs('app.billing.*') || $request->routeIs('app.profile.*');
            if (!$allowed) {
                return redirect()->route('app.billing.index')->with('error', 'Sua conta foi encerrada. Assine um plano para voltar a usar.');
            }
        }

        CurrentAccount::set($account);
        $account->loadMissing('subscription.plan');

        return $next($request);
    }
}
