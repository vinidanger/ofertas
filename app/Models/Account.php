<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Account extends Model
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_SUSPENDED = 'suspended';
    public const STATUS_CANCELED = 'canceled';

    protected $fillable = ['name', 'owner_user_id', 'document', 'status', 'timezone', 'onboarding_step', 'settings'];

    protected function casts(): array
    {
        return ['settings' => 'array'];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role')->withTimestamps();
    }

    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class)->latestOfMany();
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function plan(): ?Plan
    {
        return $this->subscription?->plan;
    }

    /** Conta pode coletar/enviar? (conta ativa + assinatura utilizável) */
    public function canOperate(): bool
    {
        if ($this->status !== self::STATUS_ACTIVE) {
            return false;
        }
        $sub = $this->subscription;
        return $sub && $sub->isUsable();
    }

    /** Contas aptas a receber/enviar ofertas. */
    public function scopeOperational($query)
    {
        return $query->where('status', self::STATUS_ACTIVE)
            ->whereHas('subscription', fn ($q) => $q->where(fn ($w) => $w->where('is_lifetime', true)
                ->orWhereIn('status', [Subscription::TRIAL, Subscription::ACTIVE, Subscription::PAST_DUE])));
    }
}
