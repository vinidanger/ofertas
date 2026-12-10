<?php

namespace App\Billing;

use App\Exceptions\LimitReachedException;
use App\Models\Account;
use App\Models\Dispatch;
use App\Models\Group;
use App\Models\MessageTemplate;
use App\Models\Plan;
use App\Models\StoreConnection;
use App\Models\WatchlistItem;
use App\Models\WhatsappInstance;

/**
 * Aplica limites e recursos do plano. null = ilimitado.
 */
class PlanLimits
{
    public function plan(Account $account): ?Plan
    {
        return $account->subscription?->plan;
    }

    public function limit(Account $account, string $key): ?int
    {
        $sub = $account->subscription;
        if (!$sub) {
            return 0;
        }
        return $sub->plan?->limit($key);
    }

    public function feature(Account $account, string $key): bool
    {
        $sub = $account->subscription;
        if (!$sub) {
            return false;
        }
        return $sub->plan?->feature($key) ?? false;
    }

    public function used(Account $account, string $key): int
    {
        $id = $account->id;
        return match ($key) {
            'stores' => StoreConnection::withoutGlobalScopes()->where('account_id', $id)->count(),
            'whatsapp_instances' => WhatsappInstance::withoutGlobalScopes()->where('account_id', $id)->count(),
            'groups' => Group::withoutGlobalScopes()->where('account_id', $id)->count(),
            'templates' => MessageTemplate::withoutGlobalScopes()->where('account_id', $id)->count(),
            'watchlist' => WatchlistItem::withoutGlobalScopes()->where('account_id', $id)->count(),
            'members' => $account->users()->count(),
            'sends_per_day' => $this->sendsToday($account),
            default => 0,
        };
    }

    public function remaining(Account $account, string $key): ?int
    {
        $limit = $this->limit($account, $key);
        return $limit === null ? null : max(0, $limit - $this->used($account, $key));
    }

    public function canAdd(Account $account, string $key): bool
    {
        $remaining = $this->remaining($account, $key);
        return $remaining === null || $remaining > 0;
    }

    public function assertCanAdd(Account $account, string $key): void
    {
        if (!$this->canAdd($account, $key)) {
            $label = Plan::LIMITS[$key] ?? $key;
            throw new LimitReachedException("Limite do plano atingido: {$label} ({$this->limit($account, $key)}). Faça upgrade para adicionar mais.");
        }
    }

    public function sendsToday(Account $account): int
    {
        return Dispatch::withoutGlobalScopes()
            ->where('account_id', $account->id)
            ->where('status', 'sent')
            ->where('sent_at', '>=', now()->startOfDay())
            ->count();
    }

    public function canSendNow(Account $account): bool
    {
        return $this->canAdd($account, 'sends_per_day');
    }

    /** Pausa grupos que excedem o plano (downgrade) e reativa se couber. */
    public function enforceGroupLimit(Account $account): void
    {
        $limit = $this->limit($account, 'groups');
        $groups = Group::withoutGlobalScopes()->where('account_id', $account->id)->orderBy('id')->get();
        foreach ($groups as $i => $group) {
            $shouldPause = $limit !== null && $i >= $limit;
            if ($group->paused_by_plan !== $shouldPause) {
                $group->update(['paused_by_plan' => $shouldPause]);
            }
        }
    }

    /** Resumo para a barra de uso do painel. */
    public function summary(Account $account): array
    {
        $out = [];
        foreach (Plan::LIMITS as $key => $label) {
            $out[$key] = ['label' => $label, 'used' => $this->used($account, $key), 'limit' => $this->limit($account, $key)];
        }
        return $out;
    }
}
