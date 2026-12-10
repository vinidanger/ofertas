<?php

namespace App\Models;

use App\Tenancy\BelongsToAccount;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Dispatch extends Model
{
    use BelongsToAccount;

    public $timestamps = false;

    protected $fillable = ['account_id', 'account_offer_id', 'group_id', 'whatsapp_instance_id', 'product_id', 'status', 'provider_message_id', 'error', 'sent_at'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(AccountOffer::class, 'account_offer_id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
