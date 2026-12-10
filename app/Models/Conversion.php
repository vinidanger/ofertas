<?php

namespace App\Models;

use App\Tenancy\BelongsToAccount;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Conversion extends Model
{
    use BelongsToAccount;

    protected $fillable = ['account_id', 'store_id', 'group_id', 'external_id', 'sub_id', 'order_status', 'product_name', 'items', 'amount', 'commission', 'purchased_at', 'raw'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'commission' => 'decimal:2', 'purchased_at' => 'datetime', 'raw' => 'array'];
    }

    protected $hidden = ['raw'];

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }
}
