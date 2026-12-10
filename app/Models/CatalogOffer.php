<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CatalogOffer extends Model
{
    protected $fillable = ['product_id', 'price', 'reference_price', 'discount_pct', 'score', 'source', 'status', 'matched', 'expires_at', 'detected_at'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'reference_price' => 'decimal:2', 'discount_pct' => 'decimal:2', 'matched' => 'boolean', 'expires_at' => 'datetime', 'detected_at' => 'datetime'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function accountOffers(): HasMany
    {
        return $this->hasMany(AccountOffer::class)->withoutGlobalScopes();
    }

    public function scopeLive($query)
    {
        return $query->where('status', 'live')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }
}
