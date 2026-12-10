<?php

namespace App\Models;

use App\Tenancy\BelongsToAccount;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WatchlistItem extends Model
{
    use BelongsToAccount;

    protected $table = 'watchlist';

    protected $fillable = ['account_id', 'product_id', 'target_price', 'last_notified_price', 'active'];

    protected function casts(): array
    {
        return ['target_price' => 'decimal:2', 'last_notified_price' => 'decimal:2', 'active' => 'boolean'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
