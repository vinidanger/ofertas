<?php

namespace App\Services;

use App\Contracts\WhatsappGateway;
use App\Exceptions\IntegrationException;
use App\Models\Account;
use App\Models\Group;
use App\Models\StoreConnection;
use App\Models\WatchlistItem;
use App\Models\WhatsappInstance;
use App\Services\Catalog\CatalogCollector;
use App\Stores\StoreRegistry;

/**
 * Checagens periódicas: conexões de loja, instâncias de WhatsApp e watchlist.
 */
class HealthChecker
{
    public function __construct(
        protected StoreRegistry $stores,
        protected WhatsappGateway $whatsapp,
        protected AccountNotifier $notifier,
        protected AffiliateLinkService $links,
        protected CatalogCollector $collector,
        protected OfferFactory $factory,
    ) {
    }

    public function testConnection(StoreConnection $connection): string
    {
        $connection->loadMissing('store', 'account');
        try {
            $link = $this->stores->get($connection->store->key)->testConnection($connection);
            $connection->update(['status' => 'ok', 'checked_at' => now(), 'last_error' => null]);
            return $link;
        } catch (IntegrationException $e) {
            $this->links->markFailure($connection->account, $connection, $e);
            throw $e;
        }
    }

    public function checkConnections(): array
    {
        $stats = ['ok' => 0, 'failed' => 0];
        $accountIds = Account::operational()->pluck('id');
        StoreConnection::withoutGlobalScopes()->whereIn('account_id', $accountIds)->with('store', 'account')->each(function ($c) use (&$stats) {
            try {
                $this->testConnection($c);
                $stats['ok']++;
            } catch (\Throwable) {
                $stats['failed']++;
            }
            usleep(500_000);
        });
        return $stats;
    }

    public function refreshInstance(WhatsappInstance $instance): WhatsappInstance
    {
        if (!$instance->external_instance_id) {
            return $instance;
        }
        $old = $instance->status;
        try {
            $st = $this->whatsapp->status($instance->external_instance_id);
            $instance->update([
                'status' => $st['connected'] ? 'connected' : ($old === 'qr_pending' ? 'qr_pending' : 'disconnected'),
                'phone' => $st['phone'] ?: $instance->phone,
                'last_seen_at' => now(),
            ]);
            if ($instance->status === 'connected' && !$instance->connected_at) {
                $instance->update(['connected_at' => now()]);
            }
        } catch (IntegrationException $e) {
            $instance->update(['status' => 'disconnected']);
        }
        if ($old === 'connected' && $instance->status !== 'connected') {
            $account = Account::find($instance->account_id);
            $this->notifier->notify($account, 'WhatsApp desconectado', "O número \"{$instance->name}\" desconectou. Abra o painel e leia o QR Code novamente.", 'warning', 'wa-' . $instance->id);
        }
        return $instance;
    }

    public function checkInstances(): int
    {
        $n = 0;
        WhatsappInstance::withoutGlobalScopes()->whereNotNull('external_instance_id')->each(function ($i) use (&$n) {
            $this->refreshInstance($i);
            $n++;
        });
        return $n;
    }

    /** Watchlist: produto atingiu o preço-alvo → vira oferta nos grupos ativos da conta. */
    public function checkWatchlist(): int
    {
        $created = 0;
        $accountIds = Account::operational()->pluck('id');
        WatchlistItem::withoutGlobalScopes()->whereIn('account_id', $accountIds)->where('active', true)
            ->with('product.store')->chunkById(100, function ($items) use (&$created) {
                foreach ($items as $item) {
                    $product = $item->product;
                    try {
                        $fresh = $this->stores->get($product->store->key)->refresh($product);
                    } catch (\Throwable) {
                        continue;
                    }
                    if (!$fresh) {
                        continue;
                    }
                    $product = $this->collector->upsertProduct($product->store, $fresh);
                    $hit = $item->target_price
                        ? $fresh->price <= (float) $item->target_price
                        : ($product->averagePrice() && $fresh->price < $product->averagePrice() * 0.9);
                    if (!$hit || ($item->last_notified_price !== null && $fresh->price >= (float) $item->last_notified_price)) {
                        continue;
                    }
                    $account = Account::find($item->account_id);
                    $groupIds = Group::withoutGlobalScopes()->where('account_id', $account->id)->where('active', true)->pluck('id')->all();
                    if ($groupIds) {
                        $created += count($this->factory->createFor($account, $product, $groupIds, 'watchlist', null, false));
                    }
                    $item->update(['last_notified_price' => $fresh->price]);
                    $this->notifier->notify($account, 'Preço caiu!', mb_substr($product->title, 0, 60) . ' agora por R$ ' . number_format($fresh->price, 2, ',', '.') . '. A oferta está aguardando sua aprovação.');
                    usleep(500_000);
                }
            });
        return $created;
    }
}
