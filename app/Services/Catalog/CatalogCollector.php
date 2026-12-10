<?php

namespace App\Services\Catalog;

use App\Exceptions\IntegrationException;
use App\Models\CatalogOffer;
use App\Models\PriceHistory;
use App\Models\Product;
use App\Models\Store;
use App\Stores\StoreRegistry;
use App\Support\RawOffer;
use Illuminate\Support\Facades\Log;
use App\Models\CollectRun;

/**
 * Coleta GLOBAL: roda o provider da loja, atualiza catálogo + histórico e cria catalog_offers.
 */
class CatalogCollector
{
    public function __construct(protected StoreRegistry $stores, protected OfferScorer $scorer)
    {
    }

    /**
     * Motivo para NÃO rodar a coleta automática (sem credencial, ou loja que bloqueia leitura pelo servidor).
     * Coleta pulada não conta como falha nem dispara alerta.
     */
    public function skipReason(string $storeKey): ?string
    {
        return match ($storeKey) {
            'shopee' => (\App\Support\Settings::get('shopee.app_id') && \App\Support\Settings::get('shopee.secret'))
                ? null : 'Credenciais de coleta da Shopee não configuradas (ADM → Configurações).',
            'ml' => (\App\Support\Settings::get('ml.auto_collect') || \App\Stores\MercadoLivre\MlApi::connected())
                ? null : 'Coleta automática do Mercado Livre desligada: o ML bloqueia a leitura das páginas pelo servidor. Conecte a API oficial (ADM → Saúde → Mercado Livre) ou use a coleta assistida.',
            default => null,
        };
    }

    /** @return array{seen: int, offers: int, error: ?string, skipped?: string} */
    public function collect(string $storeKey, bool $force = false): array
    {
        $store = Store::byKey($storeKey);
        if (!$store || !$store->active) {
            return ['seen' => 0, 'offers' => 0, 'error' => 'Loja inativa'];
        }
        if (!$force && ($reason = $this->skipReason($storeKey))) {
            $store->update(['last_collect_status' => 'skipped', 'last_collect_error' => $reason]);
            return ['seen' => 0, 'offers' => 0, 'error' => null, 'skipped' => $reason];
        }

        $seen = 0;
        $offers = 0;
        $error = null;
        $started = hrtime(true);
        $run = CollectRun::create(['store_id' => $store->id, 'status' => 'running', 'started_at' => now()]);
        try {
            $ids = [];
            foreach ($this->stores->get($storeKey)->collect() as $raw) {
                // a mesma oferta pode vir em mais de uma lista (mais vendidos / maior comissão)
                if (isset($ids[$raw->externalId])) {
                    continue;
                }
                $ids[$raw->externalId] = true;
                $seen++;
                // um produto com dado estranho não pode derrubar a coleta inteira
                try {
                    $product = $this->upsertProduct($store, $raw);
                    if ($this->registerOffer($product, $raw)) {
                        $offers++;
                    }
                } catch (\Throwable $e) {
                    report($e);
                    $itemErrors = ($itemErrors ?? 0) + 1;
                    $firstItemError ??= "Produto {$raw->externalId}: " . $e->getMessage();
                }
            }
            if (!empty($itemErrors)) {
                $error = "{$itemErrors} produto(s) ignorado(s) por erro. Primeiro: " . mb_substr($firstItemError, 0, 300);
            }
        } catch (IntegrationException $e) {
            $error = $e->getMessage();
        } catch (\Throwable $e) {
            report($e);
            $error = 'Erro inesperado: ' . $e->getMessage();
        }

        if (!$error && $seen === 0) {
            $error = 'Nenhum produto reconhecido nas páginas (a loja mudou o layout ou bloqueou a leitura).';
        }

        $store->update([
            'last_collect_at' => now(),
            'last_collect_status' => $error ? ($seen ? 'partial' : 'error') : 'ok',
            'last_collect_error' => $error,
        ]);
        $run->update([
            'status' => $error ? ($seen ? 'partial' : 'error') : 'ok',
            'seen' => $seen,
            'new_offers' => $offers,
            'error' => $error,
            'duration_ms' => (int) round((hrtime(true) - $started) / 1_000_000),
            'finished_at' => now(),
        ]);
        Log::info("Coleta {$storeKey}", compact('seen', 'offers', 'error'));

        return ['seen' => $seen, 'offers' => $offers, 'error' => $error, 'run_id' => $run->id];
    }

    public function upsertProduct(Store $store, RawOffer $raw): Product
    {
        $product = Product::firstOrNew(['store_id' => $store->id, 'external_id' => $raw->externalId]);
        $priceChanged = !$product->exists || (float) $product->current_price !== $raw->price;

        $product->fill(array_filter([
            'title' => $raw->title ?: $product->title,
            'url' => $raw->url,
            'image_url' => $raw->imageUrl ?: $product->image_url,
            'category' => $raw->category ?? $product->category,
            'rating' => $raw->rating ?? $product->rating,
            'sales_count' => $raw->salesCount ?? $product->sales_count,
            'commission_rate' => $raw->commissionRate ?? $product->commission_rate,
        ], fn ($v) => $v !== null));
        $product->niches = \App\Support\Niches::classify((string) $product->title, $product->category);
        $product->current_price = $raw->price;
        $product->original_price = $raw->originalPrice;
        $product->in_stock = $raw->inStock;
        $product->last_seen_at = now();
        $product->save();

        $lastCapture = $product->priceHistory()->max('captured_at');
        if ($priceChanged || !$lastCapture || now()->diffInHours($lastCapture, true) >= 6) {
            PriceHistory::create([
                'product_id' => $product->id,
                'price' => $raw->price,
                'original_price' => $raw->originalPrice,
                'captured_at' => now(),
            ]);
        }

        return $product;
    }

    /** Cria/atualiza a oferta do catálogo. Devolve true se é uma oferta NOVA. */
    public function registerOffer(Product $product, RawOffer $raw): bool
    {
        $eval = $this->scorer->evaluate($product, $raw->price, $raw->originalPrice);
        $min = (float) config('ofertas.curation.min_discount_catalog', 10);

        // oferta "live" mas já vencida pelo horário (a limpeza periódica pode não ter rodado) não conta como válida
        CatalogOffer::where('product_id', $product->id)->where('status', 'live')
            ->whereNotNull('expires_at')->where('expires_at', '<=', now())->update(['status' => 'expired']);
        $live = CatalogOffer::where('product_id', $product->id)->where('status', 'live')->latest('id')->first();

        if ($eval['discount'] < $min || !$raw->inStock) {
            $live?->update(['status' => 'expired']);
            return false;
        }

        if ($live && abs((float) $live->price - $raw->price) < 0.01) {
            // mesmo preço reconfirmado: atualiza a pontuação e renova a validade
            $live->update(['score' => $eval['score'], 'reference_price' => $eval['reference'], 'discount_pct' => $eval['discount'], 'expires_at' => $raw->expiresAt ?? $live->expires_at]);
            return false;
        }
        $live?->update(['status' => 'expired']);

        CatalogOffer::create([
            'product_id' => $product->id,
            'price' => $raw->price,
            'reference_price' => $eval['reference'],
            'discount_pct' => $eval['discount'],
            'score' => $eval['score'],
            'source' => $raw->source,
            'status' => 'live',
            'matched' => false,
            'expires_at' => $raw->expiresAt,
            'detected_at' => now(),
        ]);
        return true;
    }
}
