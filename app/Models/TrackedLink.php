<?php

namespace App\Models;

use App\Tenancy\BelongsToAccount;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TrackedLink extends Model
{
    use BelongsToAccount;

    public $timestamps = false;

    protected $fillable = ['account_id', 'account_offer_id', 'group_id', 'product_id', 'code', 'target_url', 'clicks', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function clicksLog(): HasMany
    {
        return $this->hasMany(LinkClick::class);
    }

    public function publicUrl(): string
    {
        return route('track.redirect', $this->code);
    }
}
