<?php

namespace App\Models;

use App\Tenancy\BelongsToAccount;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreConnection extends Model
{
    use BelongsToAccount;

    protected $fillable = ['account_id', 'store_id', 'credentials', 'status', 'checked_at', 'last_error'];

    protected function casts(): array
    {
        return ['credentials' => 'encrypted:array', 'checked_at' => 'datetime'];
    }

    public const STATUS_LABELS = [
        'pending' => 'Não testada',
        'ok' => 'Conectada',
        'expired' => 'Sessão expirada',
        'error' => 'Erro',
    ];

    protected $hidden = ['credentials'];

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function credential(string $key, mixed $default = null): mixed
    {
        return ($this->credentials ?? [])[$key] ?? $default;
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }
}
