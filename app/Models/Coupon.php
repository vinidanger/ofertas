<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Coupon extends Model
{
    protected $fillable = ['code', 'type', 'value', 'duration_months', 'max_uses', 'used', 'expires_at', 'active'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'active' => 'boolean', 'value' => 'decimal:2'];
    }

    public function isValid(): bool
    {
        return $this->active
            && (!$this->expires_at || $this->expires_at->isFuture())
            && ($this->max_uses === null || $this->used < $this->max_uses);
    }

    public function apply(float $amount): float
    {
        $discount = $this->type === 'percent' ? $amount * ((float) $this->value / 100) : (float) $this->value;
        return max(0, round($amount - $discount, 2));
    }

    public function label(): string
    {
        return $this->type === 'percent' ? rtrim(rtrim((string) $this->value, '0'), '.') . '%' : 'R$ ' . number_format((float) $this->value, 2, ',', '.');
    }
}
