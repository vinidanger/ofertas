<?php

namespace App\Services\Catalog;

use App\Models\Product;

/**
 * Calcula o "desconto real" (contra a média histórica) e a pontuação da oferta.
 */
class OfferScorer
{
    /** @return array{reference: ?float, discount: float, score: int} */
    public function evaluate(Product $product, float $price, ?float $originalPrice): array
    {
        $days = (int) config('ofertas.curation.reference_days', 30);
        $history = $product->priceHistory()
            ->where('captured_at', '>=', now()->subDays($days))
            ->pluck('price')
            ->map(fn ($p) => (float) $p);

        // com pelo menos 3 capturas, usamos a MEDIANA histórica (resiste a preço inflado)
        $reference = null;
        $fromHistory = false;
        if ($history->count() >= 3) {
            $sorted = $history->sort()->values();
            $mid = intdiv($sorted->count(), 2);
            $reference = $sorted->count() % 2 ? $sorted[$mid] : ($sorted[$mid - 1] + $sorted[$mid]) / 2;
            $fromHistory = true;
        }
        if ((!$reference || $reference <= $price) && $originalPrice && $originalPrice > $price) {
            // sem histórico suficiente: confia no "de" da loja, mas com peso menor
            $reference = $reference && $reference > $price ? $reference : $originalPrice;
            $fromHistory = $fromHistory && $reference !== $originalPrice;
        }

        $discount = ($reference && $reference > $price) ? round((1 - $price / $reference) * 100, 2) : 0.0;

        $score = $discount * ($fromHistory ? 2.0 : 1.4);
        $score += min((float) $product->commission_rate, 20) * 1.5;
        $score += log10(((int) $product->sales_count) + 1) * 6;
        if ($product->rating) {
            $score += max(0, ((float) $product->rating - 4.0)) * 12;
        }

        return ['reference' => $reference ? round($reference, 2) : null, 'discount' => $discount, 'score' => (int) round(max(0, $score))];
    }
}
