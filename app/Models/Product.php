<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    protected $fillable = ['store_id', 'external_id', 'title', 'url', 'image_url', 'category', 'niches', 'rating', 'sales_count', 'current_price', 'original_price', 'commission_rate', 'in_stock', 'last_seen_at'];

    protected function casts(): array
    {
        return ['rating' => 'decimal:2', 'current_price' => 'decimal:2', 'original_price' => 'decimal:2', 'commission_rate' => 'decimal:2', 'in_stock' => 'boolean', 'niches' => 'array', 'last_seen_at' => 'datetime'];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function priceHistory(): HasMany
    {
        return $this->hasMany(PriceHistory::class);
    }

    public function catalogOffers(): HasMany
    {
        return $this->hasMany(CatalogOffer::class);
    }

    /** Média de preço dos últimos N dias (ignora a captura atual). */
    public function averagePrice(int $days = 30): ?float
    {
        $avg = $this->priceHistory()->where('captured_at', '>=', now()->subDays($days))->avg('price');
        return $avg ? (float) $avg : null;
    }
}
