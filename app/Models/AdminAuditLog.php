<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdminAuditLog extends Model
{
    public $timestamps = false;

    protected $fillable = ['admin_user_id', 'account_id', 'action', 'payload', 'ip', 'created_at'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'created_at' => 'datetime'];
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_user_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public static function record(string $action, ?int $accountId = null, array $payload = []): void
    {
        static::create([
            'admin_user_id' => auth()->id(),
            'account_id' => $accountId,
            'action' => $action,
            'payload' => $payload,
            'ip' => request()?->ip(),
            'created_at' => now(),
        ]);
    }
}
