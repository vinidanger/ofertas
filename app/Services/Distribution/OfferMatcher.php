<?php

namespace App\Services\Distribution;

use App\Billing\PlanLimits;
use App\Models\Account;
use App\Models\AccountOffer;
use App\Models\CatalogOffer;
use App\Models\Dispatch;
use App\Models\Group;
use App\Models\Product;
use App\Models\StoreConnection;
use Illuminate\Support\Collection;
use App\Services\Logging\OfferTimeline;

/**
 * Distribui ofertas do catálogo global para os grupos de cada conta, conforme filtros.
 */
class OfferMatcher
{
    public function __construct(protected PlanLimits $limits)
    {
    }

    /** Processa as ofertas ainda não distribuídas. */
    public function matchPending(): int
    {
        $created = 0;
        $groups = $this->eligibleGroups();
        CatalogOffer::live()->where('matched', false)->with('product.store')->chunkById(200, function ($offers) use (&$created, $groups) {
            foreach ($offers as $offer) {
                $created += $this->matchOffer($offer, $groups);
                $offer->update(['matched' => true]);
            }
        });
        return $created;
    }

    /**
     * Passa as ofertas VÁLIDAS do catálogo por um grupo (grupo novo, reativado ou com filtros alterados).
     * Sem isso, ofertas importadas antes de o grupo existir nunca chegariam nele.
     */
    public function matchGroup(Group $group): int
    {
        $groups = $this->eligibleGroups($group->account_id)->where('id', $group->id);
        if ($groups->isEmpty()) {
            return 0;
        }
        $created = 0;
        CatalogOffer::live()->with('product.store')->orderByDesc('score')->chunkById(200, function ($offers) use (&$created, $groups) {
            foreach ($offers as $offer) {
                $created += $this->matchOffer($offer, $groups);
            }
        });
        return $created;
    }

    /** Grupos ativos de contas operacionais, com as lojas conectadas da conta. */
    public function eligibleGroups(?int $accountId = null): Collection
    {
        $accounts = Account::operational()->with('subscription.plan')
            ->when($accountId, fn ($q) => $q->where('id', $accountId))
            ->get()->keyBy('id');
        if ($accounts->isEmpty()) {
            return collect();
        }

        $connected = StoreConnection::withoutGlobalScopes()
            ->whereIn('account_id', $accounts->keys())
            ->whereIn('status', ['ok', 'pending'])
            ->with('store')->get()
            ->groupBy('account_id')
            ->map(fn ($c) => $c->pluck('store.key')->all());

        return Group::withoutGlobalScopes()
            ->whereIn('account_id', $accounts->keys())
            ->where('active', true)->where('paused_by_plan', false)
            ->get()
            ->map(function (Group $g) use ($accounts, $connected) {
                $g->setRelation('account', $accounts[$g->account_id]);
                $g->connectedStores = $connected[$g->account_id] ?? [];
                return $g;
            })
            ->filter(fn ($g) => !empty($g->connectedStores));
    }

    public function matchOffer(CatalogOffer $offer, Collection $groups): int
    {
        $product = $offer->product;
        $storeKey = $product->store->key;
        $created = 0;

        foreach ($groups as $group) {
            if (!in_array($storeKey, $group->connectedStores, true) || !$this->accepts($group, $product, (float) $offer->price, (float) $offer->discount_pct)) {
                continue;
            }
            if ($this->recentlySent($group, $product)) {
                continue;
            }
            $autoApprove = $group->auto_approve && $this->limits->feature($group->account, 'auto_approve');
            $row = AccountOffer::withoutGlobalScopes()->firstOrCreate(
                ['account_id' => $group->account_id, 'catalog_offer_id' => $offer->id, 'group_id' => $group->id],
                [
                    'product_id' => $product->id,
                    'status' => $autoApprove ? 'approved' : 'pending',
                    'origin' => 'catalog',
                    'price' => $offer->price,
                    'reference_price' => $offer->reference_price,
                    'discount_pct' => $offer->discount_pct,
                    'score' => $offer->score,
                ]
            );
            if ($row->wasRecentlyCreated) {
                $created++;
                // preço mudou → nova oferta do mesmo produto: a anterior (ainda na fila) sai, para não enviar 2x
                $old = AccountOffer::withoutGlobalScopes()
                    ->where('account_id', $group->account_id)->where('group_id', $group->id)->where('product_id', $product->id)
                    ->whereIn('status', ['pending', 'approved'])->where('id', '!=', $row->id)->get();
                foreach ($old as $o) {
                    $o->update(['status' => 'expired', 'error' => 'Substituída por oferta com preço atualizado']);
                    OfferTimeline::add($o, 'expired', 'Substituída pela oferta #' . $row->id . ' (preço atualizado: R$ ' . number_format((float) $offer->price, 2, ',', '.') . ').');
                }
                OfferTimeline::add($row, 'created', sprintf('Encontrada no catálogo (%s, -%d%%, pontuação %d) para o grupo %s.', $product->store->name, (int) round((float) $offer->discount_pct), $offer->score, $group->name));
                if ($autoApprove) {
                    OfferTimeline::add($row, 'approved', 'Aprovação automática do grupo.');
                }
            }
        }
        return $created;
    }

    public function accepts(Group $group, Product $product, float $price, float $discount): bool
    {
        if (!$group->acceptsStore($product->store->key)) {
            return false;
        }
        if ($discount < (float) $group->min_discount) {
            return false;
        }
        if ($product->rating !== null && (float) $product->rating > 0 && (float) $product->rating < (float) $group->min_rating) {
            return false;
        }
        if ($product->sales_count !== null && $product->sales_count < $group->min_sales) {
            return false;
        }
        if ($group->max_price && $price > (float) $group->max_price) {
            return false;
        }
        if ($group->min_price && $price < (float) $group->min_price) {
            return false;
        }
        // comissão: só a Shopee informa; produto sem comissão conhecida (ML) não é barrado
        if ($group->min_commission && $product->commission_rate !== null && (float) $product->commission_rate < (float) $group->min_commission) {
            return false;
        }
        $title = mb_strtolower($product->title);
        foreach ((array) $group->blacklist as $word) {
            if ($word !== '' && str_contains($title, mb_strtolower($word))) {
                return false;
            }
        }

        // O QUE o grupo recebe: nichos marcados OU palavras ("Só produtos com estas palavras").
        // Sem nenhum dos dois = qualquer produto.
        $niches = array_filter((array) $group->niches);
        $words = array_filter((array) $group->categories);
        if (!$niches && !$words) {
            return true;
        }
        $productNiches = $product->niches ?? \App\Support\Niches::classify($product->title, $product->category);
        if ($niches && array_intersect($niches, $productNiches)) {
            return true;
        }
        $hay = $title . ' ' . mb_strtolower((string) $product->category);
        foreach ($words as $word) {
            if (str_contains($hay, mb_strtolower($word))) {
                return true;
            }
        }
        return false;
    }

    protected function recentlySent(Group $group, Product $product): bool
    {
        return Dispatch::withoutGlobalScopes()
            ->where('group_id', $group->id)
            ->where('product_id', $product->id)
            ->where('status', 'sent')
            ->where('sent_at', '>=', now()->subDays(max(0, $group->dedup_days)))
            ->exists();
    }
}
