<?php

namespace App\Tenancy;

use App\Models\Account;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToAccount
{
    public static function bootBelongsToAccount(): void
    {
        static::addGlobalScope(new AccountScope());

        static::creating(function ($model) {
            if (empty($model->account_id) && CurrentAccount::id()) {
                $model->account_id = CurrentAccount::id();
            }
        });
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
