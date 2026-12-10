<?php

namespace App\Services;

use App\Billing\PlanLimits;
use App\Exceptions\IntegrationException;
use App\Models\Account;
use App\Models\AccountOffer;
use App\Models\Group;
use App\Models\Product;
use App\Models\Store;
use App\Services\Catalog\CatalogCollector;
use App\Services\Catalog\OfferScorer;
use App\Stores\StoreRegistry;
use App\Services\Logging\OfferTimeline;

/**
 * Cria ofertas fora do catálogo: link colado pelo cliente (manual) e watchlist.
 */
class OfferFactory
{
    public function __construct(
        protected StoreRegistry $stores,
        protected CatalogCollector $collector,
        protected OfferScorer $scorer,
        protected PlanLimits $limits,
    ) {
    }

    /** Lê um produto por URL e grava no catálogo. */
    public function productFromUrl(string $url): Product
    {
        $provider = $this->stores->forUrl($url) ?? throw new IntegrationException('Link não reconhecido. Use um link da Shopee ou do Mercado Livre.');
        $raw = $provider->resolveUrl($url) ?? throw new IntegrationException('Produto não encontrado.');
        $store = Store::byKey($provider->key());
        return $this->collector->upsertProduct($store, $raw);
    }

    /**
     * @param int[] $groupIds
     * @return AccountOffer[]
     */
    public function createManual(Account $account, string $url, array $groupIds, ?string $caption = null, bool $approve = true): array
    {
        $product = $this->productFromUrl($url);
        return $this->createFor($account, $product, $groupIds, 'manual', $caption, $approve);
    }

    /** @return AccountOffer[] */
    public function createFor(Account $account, Product $product, array $groupIds, string $origin, ?string $caption = null, bool $approve = true): array
    {
        $eval = $this->scorer->evaluate($product, (float) $product->current_price, $product->original_price ? (float) $product->original_price : null);
        $groups = Group::withoutGlobalScopes()->where('account_id', $account->id)->whereIn('id', $groupIds)->get();

        $out = [];
        foreach ($groups as $group) {
            $out[] = $row = AccountOffer::withoutGlobalScopes()->create([
                'account_id' => $account->id,
                'product_id' => $product->id,
                'group_id' => $group->id,
                'status' => $approve ? 'approved' : 'pending',
                'origin' => $origin,
                'price' => $product->current_price,
                'reference_price' => $eval['reference'] ?? $product->original_price,
                'discount_pct' => $eval['discount'],
                'score' => $eval['score'] + 1000, // manual/watchlist passa na frente do catálogo
                'caption' => $caption ?: null,
            ]);
            OfferTimeline::add($row, 'created', $origin === 'manual' ? 'Criada a partir de um link colado.' : 'Preço-alvo atingido na watchlist.');
            if ($approve) {
                OfferTimeline::add($row, 'approved', $origin === 'manual' ? 'Aprovada ao criar.' : 'Aprovada.');
            }
        }
        return $out;
    }
}
