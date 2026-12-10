<?php

namespace App\Models;

use App\Tenancy\BelongsToAccount;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OfferEvent extends Model
{
    use BelongsToAccount;

    public $timestamps = false;

    protected $fillable = ['account_id', 'account_offer_id', 'user_id', 'event', 'message', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public const LABELS = [
        'created' => ['Oferta criada', 'bi-plus-circle', 'idle'],
        'approved' => ['Aprovada', 'bi-check-circle', 'ok'],
        'rejected' => ['Rejeitada', 'bi-x-circle', 'idle'],
        'queued' => ['Entrou na fila de envio', 'bi-hourglass-split', 'idle'],
        'revalidated' => ['Preço conferido', 'bi-arrow-repeat', 'idle'],
        'link' => ['Link de afiliado gerado', 'bi-link-45deg', 'ok'],
        'sent' => ['Enviada no grupo', 'bi-send-check', 'ok'],
        'failed' => ['Falhou', 'bi-exclamation-triangle', 'bad'],
        'expired' => ['Expirou', 'bi-clock-history', 'warn'],
        'edited' => ['Legenda editada', 'bi-pencil', 'idle'],
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        return self::LABELS[$this->event][0] ?? $this->event;
    }

    public function icon(): string
    {
        return self::LABELS[$this->event][1] ?? 'bi-dot';
    }

    public function tone(): string
    {
        return self::LABELS[$this->event][2] ?? 'idle';
    }
}
