<?php

namespace App\Models;

use App\Tenancy\BelongsToAccount;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LinkClick extends Model
{
    use BelongsToAccount;

    public $timestamps = false;

    protected $fillable = ['tracked_link_id', 'account_id', 'group_id', 'ip_hash', 'user_agent', 'is_bot', 'clicked_at'];

    protected function casts(): array
    {
        return ['is_bot' => 'boolean', 'clicked_at' => 'datetime'];
    }

    public function link(): BelongsTo
    {
        return $this->belongsTo(TrackedLink::class, 'tracked_link_id');
    }
}
