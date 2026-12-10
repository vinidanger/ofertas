<?php

namespace App\Models;

use App\Tenancy\BelongsToAccount;
use Illuminate\Database\Eloquent\Model;

class AccountLog extends Model
{
    use BelongsToAccount;

    public $timestamps = false;

    protected $fillable = ['account_id', 'user_id', 'level', 'context', 'message', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public static function write(int $accountId, string $level, string $context, string $message): void
    {
        static::withoutGlobalScopes()->create([
            'account_id' => $accountId,
            'level' => $level,
            'context' => $context,
            'message' => mb_substr($message, 0, 2000),
            'created_at' => now(),
        ]);
    }
}
