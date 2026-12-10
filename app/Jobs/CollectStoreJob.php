<?php

namespace App\Jobs;

use App\Services\Catalog\CatalogCollector;
use App\Services\Distribution\OfferMatcher;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class CollectStoreJob implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 900;
    public int $uniqueFor = 1500;

    public function __construct(public string $storeKey)
    {
    }

    public function uniqueId(): string
    {
        return $this->storeKey;
    }

    public function handle(CatalogCollector $collector, OfferMatcher $matcher): void
    {
        $result = $collector->collect($this->storeKey);
        $matched = $matcher->matchPending();
        \App\Models\CollectRun::whereKey($result['run_id'] ?? 0)->update(['matched' => $matched]);
    }
}
