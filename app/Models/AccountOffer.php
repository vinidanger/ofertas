<?php

namespace App\Models;

use App\Tenancy\BelongsToAccount;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AccountOffer extends Model
{
    use BelongsToAccount;

    protected $fillable = ['account_id', 'catalog_offer_id', 'product_id', 'group_id', 'whatsapp_instance_id', 'status', 'origin', 'price', 'reference_price', 'discount_pct', 'score', 'caption', 'caption_sent', 'affiliate_url', 'error'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'reference_price' => 'decimal:2', 'discount_pct' => 'decimal:2'];
    }

    public const STATUS_LABELS = [
        'pending' => 'Aguardando aprovação',
        'approved' => 'Aprovada',
        'queued' => 'Na fila',
        'sent' => 'Enviada',
        'rejected' => 'Rejeitada',
        'expired' => 'Expirada',
        'failed' => 'Falhou',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function catalogOffer(): BelongsTo
    {
        return $this->belongsTo(CatalogOffer::class);
    }

    public function instance(): BelongsTo
    {
        return $this->belongsTo(WhatsappInstance::class, 'whatsapp_instance_id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function dispatches(): HasMany
    {
        return $this->hasMany(Dispatch::class);
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }
}
