<?php

namespace App\Services\Logging;

use App\Models\AccountOffer;
use App\Models\OfferEvent;

/** Linha do tempo de cada oferta (criada → aprovada → fila → link → enviada/falhou). */
class OfferTimeline
{
    public static function add(AccountOffer $offer, string $event, ?string $message = null, ?int $userId = null): void
    {
        try {
            OfferEvent::withoutGlobalScopes()->create([
                'account_id' => $offer->account_id,
                'account_offer_id' => $offer->id,
                'user_id' => $userId ?? (app()->runningInConsole() ? null : auth()->id()),
                'event' => $event,
                'message' => $message !== null ? mb_substr($message, 0, 1000) : null,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Mesmo evento para várias ofertas (ações em lote). */
    public static function addMany(iterable $offers, string $event, ?string $message = null): void
    {
        foreach ($offers as $offer) {
            static::add($offer, $event, $message);
        }
    }
}
