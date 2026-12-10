<?php

namespace App\Models;

use App\Tenancy\BelongsToAccount;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WhatsappInstance extends Model
{
    use BelongsToAccount;

    protected $fillable = ['account_id', 'name', 'external_instance_id', 'phone', 'status', 'connected_at', 'warmup_enabled', 'last_seen_at', 'last_sent_at', 'next_send_at', 'paused_until', 'pause_reason', 'consecutive_failures', 'daily_limit_override'];

    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime', 'last_sent_at' => 'datetime', 'connected_at' => 'datetime', 'next_send_at' => 'datetime', 'paused_until' => 'datetime', 'warmup_enabled' => 'boolean'];
    }

    public const STATUS_LABELS = [
        'connected' => 'Conectado',
        'disconnected' => 'Desconectado',
        'qr_pending' => 'Aguardando QR Code',
        'banned' => 'Bloqueado',
    ];

    public function groups(): HasMany
    {
        return $this->hasMany(Group::class);
    }

    /** Grupos em que este número é um dos remetentes. */
    public function senderGroups(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Group::class, 'group_senders');
    }

    public function isPaused(): bool
    {
        return $this->paused_until && $this->paused_until->isFuture();
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }
}
