<?php

namespace App\Http\Controllers\App;

use App\Billing\PlanLimits;
use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Tenancy\CurrentAccount;

abstract class AppController extends Controller
{
    protected function account(): Account
    {
        return CurrentAccount::get();
    }

    protected function limits(): PlanLimits
    {
        return app(PlanLimits::class);
    }

    protected function isOwner(): bool
    {
        if (session('impersonate_account_id')) {
            return true;
        }
        return $this->account()->owner_user_id === auth()->id();
    }

    protected function ensureOwner(): void
    {
        abort_unless($this->isOwner(), 403, 'Apenas o dono da conta pode fazer isso.');
    }
}
