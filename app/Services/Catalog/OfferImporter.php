<?php

namespace App\Services\Catalog;

use App\Models\Store;
use App\Support\RawOffer;
use Carbon\Carbon;

/**
 * Importa ofertas vindas de fora da coleta automática (coleta assistida no navegador,
 * botão do navegador, arquivo JSON) para o catálogo global — depois o OfferMatcher distribui.
 *
 * Cada item: {id, url?, title, price, original_price?, image?, rating?, sales?}
 */
class OfferImporter
{
    public function __construct(protected CatalogCollector $collector)
    {
    }

    /** @return array{imported: int, new_offers: int, skipped: int} */
    public function import(string $storeKey, array $items, string $source = 'manual_import', int $validHours = 6): array
    {
        $store = Store::byKey($storeKey) ?? throw new \InvalidArgumentException("Loja {$storeKey} não existe.");
        $stats = ['imported' => 0, 'new_offers' => 0, 'skipped' => 0];

        foreach ($items as $item) {
            $raw = $this->toRaw($storeKey, $item, $source, $validHours);
            if (!$raw) {
                $stats['skipped']++;
                continue;
            }
            $product = $this->collector->upsertProduct($store, $raw);
            $stats['imported']++;
            if ($this->collector->registerOffer($product, $raw)) {
                $stats['new_offers']++;
            }
        }
        return $stats;
    }

    protected function toRaw(string $storeKey, array $item, string $source, int $validHours): ?RawOffer
    {
        $id = trim((string) ($item['id'] ?? ''));
        $price = (float) ($item['price'] ?? 0);
        $title = trim((string) ($item['title'] ?? ''));
        if ($id === '' || $price <= 0 || $title === '') {
            return null;
        }
        if ($storeKey === 'ml' && !str_starts_with(strtoupper($id), 'MLB')) {
            $id = 'MLB' . $id;
        }
        $url = (string) ($item['url'] ?? '');
        if ($url === '' && $storeKey === 'ml') {
            $digits = preg_replace('/\D/', '', $id);
            $url = !empty($item['is_product']) ? "https://www.mercadolivre.com.br/p/MLB{$digits}" : "https://produto.mercadolivre.com.br/MLB-{$digits}";
        }
        $original = isset($item['original_price']) ? (float) $item['original_price'] : null;

        return new RawOffer(
            storeKey: $storeKey,
            externalId: strtoupper($id),
            title: mb_substr($title, 0, 300),
            url: strtok($url, '#') ?: $url,
            price: $price,
            originalPrice: $original && $original > $price ? $original : null,
            imageUrl: $item['image'] ?? null,
            rating: isset($item['rating']) ? (float) $item['rating'] : null,
            salesCount: isset($item['sales']) ? (int) $item['sales'] : null,
            source: $source,
            // sem como reconferir o preço no servidor: a oferta vale por poucas horas
            expiresAt: Carbon::now()->addHours($validHours),
        );
    }
}
