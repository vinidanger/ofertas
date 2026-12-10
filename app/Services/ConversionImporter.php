<?php

namespace App\Services;

use App\Exceptions\IntegrationException;
use App\Models\Account;
use App\Models\Conversion;
use App\Models\Group;
use App\Models\Store;
use App\Models\StoreConnection;
use App\Services\Logging\IntegrationLogger;
use App\Stores\Shopee\ShopeeClient;
use Carbon\Carbon;

/**
 * Importa vendas/comissões da Shopee (conversionReport) com a credencial de cada cliente.
 * O subId "g{id}" usado nos links identifica o grupo que vendeu.
 * Mercado Livre não tem API de relatório de afiliado — não é importado.
 */
class ConversionImporter
{
    /** @return array{imported: int, error: ?string} */
    public function importShopee(Account $account, int $days = 7): array
    {
        $store = Store::byKey('shopee');
        $conn = StoreConnection::withoutGlobalScopes()->where('account_id', $account->id)->where('store_id', $store->id)->first();
        if (!$conn || $conn->status === 'expired') {
            return ['imported' => 0, 'error' => 'Shopee não conectada'];
        }
        $client = new ShopeeClient((string) $conn->credential('app_id'), (string) $conn->credential('secret'));
        $groupIds = Group::withoutGlobalScopes()->where('account_id', $account->id)->pluck('id')->all();

        $imported = 0;
        $end = now()->timestamp;
        $start = now()->subDays($days)->startOfDay()->timestamp;
        $scroll = null;

        try {
            IntegrationLogger::withContext(['account_id' => $account->id], function () use ($client, $start, $end, &$scroll, &$imported, $account, $store, $groupIds) {
                for ($page = 0; $page < 40; $page++) {
                    $report = $client->conversionReport($start, $end, $scroll);
                    foreach ($report['nodes'] ?? [] as $node) {
                        $imported += $this->storeNode($account, $store, $node, $groupIds);
                    }
                    $scroll = $report['pageInfo']['scrollId'] ?? null;
                    if (empty($report['pageInfo']['hasNextPage']) || !$scroll) {
                        break;
                    }
                }
            });
        } catch (IntegrationException $e) {
            return ['imported' => $imported, 'error' => $e->getMessage()];
        }

        return ['imported' => $imported, 'error' => null];
    }

    public function storeNode(Account $account, Store $store, array $node, array $groupIds): int
    {
        $subId = (string) ($node['utmContent'] ?? '');
        $groupId = null;
        foreach (preg_split('/[-,|]/', $subId) as $part) {
            if (preg_match('/^g(\d+)$/', trim($part), $m) && in_array((int) $m[1], $groupIds, true)) {
                $groupId = (int) $m[1];
                break;
            }
        }
        $purchased = !empty($node['purchaseTime']) ? Carbon::createFromTimestamp((int) $node['purchaseTime']) : null;

        $count = 0;
        $orders = $node['orders'] ?? [];
        if (!$orders) {
            $orders = [['orderId' => 'c', 'orderStatus' => null, 'items' => []]];
        }
        foreach ($orders as $order) {
            $items = $order['items'] ?? [];
            $amount = 0.0;
            $commission = 0.0;
            $qty = 0;
            $names = [];
            foreach ($items as $item) {
                $q = (int) ($item['qty'] ?? 1);
                $qty += $q;
                $amount += isset($item['actualAmount']) ? (float) $item['actualAmount'] : (float) ($item['itemPrice'] ?? 0) * $q;
                $commission += (float) ($item['itemTotalCommission'] ?? 0);
                $names[] = $item['itemName'] ?? null;
            }
            if (!$items) {
                $commission = (float) ($node['totalCommission'] ?? 0);
            }

            Conversion::withoutGlobalScopes()->updateOrCreate(
                ['account_id' => $account->id, 'store_id' => $store->id, 'external_id' => ($node['conversionId'] ?? 'x') . '-' . ($order['orderId'] ?? 'x')],
                [
                    'group_id' => $groupId,
                    'sub_id' => $subId ?: null,
                    'order_status' => $order['orderStatus'] ?? null,
                    'product_name' => implode(' + ', array_filter($names)) ?: null,
                    'items' => max(1, $qty),
                    'amount' => round($amount, 2),
                    'commission' => round($commission, 2),
                    'purchased_at' => $purchased,
                    'raw' => $node,
                ]
            );
            $count++;
        }
        return $count;
    }
}
