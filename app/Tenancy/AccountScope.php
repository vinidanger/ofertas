<?php

namespace App\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class AccountScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $column = $model->qualifyColumn('account_id');

        if ($id = CurrentAccount::id()) {
            if (property_exists($model, 'includeGlobalRows') && $model->includeGlobalRows) {
                $builder->where(fn ($q) => $q->where($column, $id)->orWhereNull($column));
            } else {
                $builder->where($column, $id);
            }
            return;
        }

        // Sem conta definida: só ADM (bypass) ou console (jobs/commands que filtram explicitamente).
        if (CurrentAccount::isBypassed() || app()->runningInConsole()) {
            return;
        }

        // Falha fechada: requisição web sem conta não enxerga nada.
        $builder->whereRaw('1 = 0');
    }
}
