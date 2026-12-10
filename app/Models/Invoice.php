<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Invoice extends Model
{
    public const STATUS_LABELS = [
        'pending' => 'Pendente',
        'paid' => 'Paga',
        'overdue' => 'Vencida',
        'refunded' => 'Estornada',
        'canceled' => 'Cancelada',
    ];

    protected $fillable = ['account_id', 'subscription_id', 'amount', 'status', 'method', 'due_date', 'paid_at', 'gateway_payment_id', 'payment_url', 'pix_qr_code', 'pix_qr_base64', 'notes'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'due_date' => 'date',
            'paid_at' => 'datetime',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }
}
