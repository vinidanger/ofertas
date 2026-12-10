<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PriceHistory extends Model
{
    protected $table = 'price_history';

    public $timestamps = false;

    protected $fillable = ['product_id', 'price', 'original_price', 'captured_at'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'original_price' => 'decimal:2', 'captured_at' => 'datetime'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
