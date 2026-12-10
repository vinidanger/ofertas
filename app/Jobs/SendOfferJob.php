<?php

namespace App\Jobs;

use App\Models\AccountOffer;
use App\Services\Distribution\OfferSender;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendOfferJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 120;

    public function __construct(public int $accountOfferId, public bool $skipRevalidation = false)
    {
    }

    public function handle(OfferSender $sender): void
    {
        $offer = AccountOffer::withoutGlobalScopes()->find($this->accountOfferId);
        if (!$offer || !in_array($offer->status, ['queued', 'approved'], true)) {
            return;
        }
        if (!$offer->account?->canOperate()) {
            $offer->update(['status' => 'approved', 'error' => 'Conta sem assinatura ativa']);
            return;
        }
        $sender->send($offer, $this->skipRevalidation);
    }

    public function failed(\Throwable $e): void
    {
        AccountOffer::withoutGlobalScopes()->whereKey($this->accountOfferId)->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 500)]);
    }
}
