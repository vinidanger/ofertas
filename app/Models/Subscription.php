<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Subscription extends Model
{
    public const TRIAL = 'trial';
    public const ACTIVE = 'active';
    public const PAST_DUE = 'past_due';
    public const SUSPENDED = 'suspended';
    public const CANCELED = 'canceled';

    public const STATUS_LABELS = [
        'trial' => 'Teste grátis',
        'active' => 'Ativa',
        'past_due' => 'Pagamento pendente',
        'suspended' => 'Suspensa',
        'canceled' => 'Cancelada',
    ];

    protected $fillable = ['account_id', 'plan_id', 'status', 'is_lifetime', 'payment_method', 'trial_ends_at', 'current_period_end', 'ends_at', 'gateway', 'gateway_subscription_id', 'coupon_id', 'coupon_months_left'];

    protected function casts(): array
    {
        return [
            'is_lifetime' => 'boolean',
            'trial_ends_at' => 'datetime',
            'current_period_end' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function isUsable(): bool
    {
        return $this->is_lifetime || in_array($this->status, [self::TRIAL, self::ACTIVE, self::PAST_DUE], true);
    }

    public function statusLabel(): string
    {
        return $this->is_lifetime ? 'Vitalícia' : (self::STATUS_LABELS[$this->status] ?? $this->status);
    }

    /** Valor do próximo ciclo, já com cupom. */
    public function nextAmount(): float
    {
        $amount = (float) $this->plan->price_monthly;
        if ($this->coupon && ($this->coupon_months_left === null || $this->coupon_months_left > 0)) {
            $amount = $this->coupon->apply($amount);
        }
        return $amount;
    }
}
