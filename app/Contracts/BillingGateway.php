<?php

namespace App\Contracts;

use App\Models\Invoice;
use App\Models\Subscription;
use Illuminate\Http\Request;

interface BillingGateway
{
    /** Cria assinatura recorrente no cartão. Devolve a URL de checkout. */
    public function createCardSubscription(Subscription $subscription, string $payerEmail, float $amount): string;

    /** Gera cobrança Pix avulsa para a fatura (preenche QR na própria invoice). */
    public function createPixPayment(Invoice $invoice, string $payerEmail): Invoice;

    public function cancelSubscription(Subscription $subscription): void;

    /** Atualiza o valor recorrente (troca de plano no cartão). */
    public function updateSubscriptionAmount(Subscription $subscription, float $amount): void;

    /** Valida e processa um webhook. */
    public function handleWebhook(Request $request): void;
}
