<?php

namespace App\Services;

use App\Exceptions\IntegrationException;
use App\Models\Account;
use App\Models\AffiliateLink;
use App\Models\Product;
use App\Models\StoreConnection;
use App\Stores\StoreRegistry;

/**
 * Link de afiliado DO CLIENTE para um produto (com cache de 30 dias).
 */
class AffiliateLinkService
{
    public function __construct(protected StoreRegistry $stores, protected AccountNotifier $notifier)
    {
    }

    public function linkFor(Account $account, Product $product, string $subId = ''): string
    {
        // O gerador do ML não usa subId: o mesmo link serve para todos os grupos (evita gerar de novo)
        if ($product->store->key === 'ml') {
            $subId = '';
        }
        $cached = AffiliateLink::withoutGlobalScopes()
            ->where('account_id', $account->id)->where('product_id', $product->id)->where('sub_id', $subId)
            ->where('generated_at', '>=', now()->subDays(30))
            ->first();
        if ($cached) {
            return $cached->url;
        }

        $storeKey = $product->store->key;
        $connection = StoreConnection::withoutGlobalScopes()
            ->where('account_id', $account->id)->where('store_id', $product->store_id)->first();
        if (!$connection) {
            throw new IntegrationException("A conta não tem {$product->store->name} conectada.");
        }

        try {
            $url = $this->stores->get($storeKey)->affiliateLink($connection, $product, $subId);
        } catch (IntegrationException $e) {
            $this->markFailure($account, $connection, $e);
            throw $e;
        }

        if ($connection->status !== 'ok') {
            $connection->update(['status' => 'ok', 'checked_at' => now(), 'last_error' => null]);
        }

        AffiliateLink::withoutGlobalScopes()->updateOrCreate(
            ['account_id' => $account->id, 'product_id' => $product->id, 'sub_id' => $subId],
            ['url' => $url, 'generated_at' => now()]
        );
        return $url;
    }

    /**
     * Gera de uma vez os links do ML que ainda não existem (o gerador aceita várias URLs por chamada).
     * @param iterable<Product> $products
     * @return array{generated: int, cached: int, failed: int, errors: string[]}
     */
    public function pregenerateMl(Account $account, iterable $products, int $chunk = 10): array
    {
        $stats = ['generated' => 0, 'cached' => 0, 'failed' => 0, 'errors' => []];
        $connection = StoreConnection::withoutGlobalScopes()->where('account_id', $account->id)
            ->whereHas('store', fn ($q) => $q->where('key', 'ml'))->first()
            ?? throw new IntegrationException('A conta não tem Mercado Livre conectado.');
        $generator = new \App\Stores\MercadoLivre\MlLinkGenerator(
            new \App\Stores\MercadoLivre\MlHttp((string) $connection->credential('cookies')),
            (string) $connection->credential('tag')
        );

        $pending = [];
        foreach ($products as $product) {
            $exists = AffiliateLink::withoutGlobalScopes()->where('account_id', $account->id)->where('product_id', $product->id)
                ->where('sub_id', '')->where('generated_at', '>=', now()->subDays(30))->exists();
            $exists ? $stats['cached']++ : $pending[] = $product;
        }

        \App\Services\Logging\IntegrationLogger::withContext(['account_id' => $account->id], function () use ($pending, $chunk, $generator, $account, $connection, &$stats) {
            foreach (array_chunk($pending, $chunk) as $batch) {
                $byUrl = [];
                foreach ($batch as $p) {
                    $byUrl[rtrim(strtok($p->url, '#') ?: $p->url, '/')] = $p;
                }
                try {
                    $links = $generator->generateMany(array_keys($byUrl));
                } catch (IntegrationException $e) {
                    $this->markFailure($account, $connection, $e);
                    $stats['failed'] += count($batch);
                    $stats['errors'][] = $e->getMessage();
                    if ($e->sessionExpired) {
                        break;
                    }
                    continue;
                }
                foreach ($byUrl as $url => $p) {
                    if (!isset($links[$url])) {
                        $stats['failed']++;
                        continue;
                    }
                    AffiliateLink::withoutGlobalScopes()->updateOrCreate(
                        ['account_id' => $account->id, 'product_id' => $p->id, 'sub_id' => ''],
                        ['url' => $links[$url], 'generated_at' => now()]
                    );
                    $stats['generated']++;
                }
                usleep(800_000);
            }
        });
        return $stats;
    }

    public function markFailure(Account $account, StoreConnection $connection, IntegrationException $e): void
    {
        $connection->update([
            'status' => $e->sessionExpired ? 'expired' : 'error',
            'checked_at' => now(),
            'last_error' => $e->getMessage(),
        ]);
        if ($e->sessionExpired) {
            $this->notifier->notify(
                $account,
                'Reconecte ' . $connection->store->name,
                $e->getMessage() . ' As ofertas desta loja ficam pausadas até reconectar.',
                'warning',
                'conn-expired-' . $connection->id
            );
        }
    }
}
