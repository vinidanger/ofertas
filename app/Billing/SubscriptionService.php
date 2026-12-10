<?php

namespace App\Billing;

use App\Models\Account;
use App\Models\Coupon;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\AccountNotifier;
use Illuminate\Support\Facades\DB;

/**
 * Regras de assinatura (independente do gateway).
 */
class SubscriptionService
{
    public function startTrial(Account $account, Plan $plan, ?Coupon $coupon = null): Subscription
    {
        $days = $plan->trial_days ?: (int) config('ofertas.billing.default_trial_days', 7);
        return Subscription::create([
            'account_id' => $account->id,
            'plan_id' => $plan->id,
            'status' => $plan->isFree() ? Subscription::ACTIVE : Subscription::TRIAL,
            'trial_ends_at' => $plan->isFree() ? null : now()->addDays($days),
            'current_period_end' => $plan->isFree() ? null : now()->addDays($days),
            'coupon_id' => $coupon?->id,
            'coupon_months_left' => $coupon?->duration_months,
        ]);
    }

    public function grantLifetime(Account $account, Plan $plan): Subscription
    {
        $sub = $account->subscription;
        $data = [
            'plan_id' => $plan->id,
            'status' => Subscription::ACTIVE,
            'is_lifetime' => true,
            'payment_method' => 'manual',
            'trial_ends_at' => null,
            'current_period_end' => null,
            'ends_at' => null,
        ];
        if ($sub) {
            $sub->update($data);
            $this->reactivateAccount($account);
            return $sub->fresh();
        }
        return Subscription::create($data + ['account_id' => $account->id]);
    }

    public function revokeLifetime(Subscription $sub): void
    {
        $sub->update([
            'is_lifetime' => false,
            'status' => Subscription::PAST_DUE,
            'current_period_end' => now(),
        ]);
    }

    public function changePlan(Subscription $sub, Plan $plan): void
    {
        $sub->update(['plan_id' => $plan->id]);
        $sub->load('plan');
        app(PlanLimits::class)->enforceGroupLimit($sub->account);

        if ($sub->payment_method === 'card' && $sub->gateway_subscription_id && !$sub->is_lifetime) {
            try {
                app(\App\Contracts\BillingGateway::class)->updateSubscriptionAmount($sub, $sub->nextAmount());
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    /** Pagamento confirmado: libera 1 mês a partir do fim do período atual (ou de hoje). */
    public function markInvoicePaid(Invoice $invoice, string $method, ?string $gatewayId = null): void
    {
        DB::transaction(function () use ($invoice, $method, $gatewayId) {
            $invoice->refresh();
            if ($invoice->status === 'paid') {
                return;
            }
            $invoice->update([
                'status' => 'paid',
                'paid_at' => now(),
                'method' => $method,
                'gateway_payment_id' => $gatewayId ?? $invoice->gateway_payment_id,
            ]);

            $sub = $invoice->subscription ?? $invoice->account->subscription;
            if (!$sub) {
                return;
            }
            $base = $sub->current_period_end && $sub->current_period_end->isFuture() ? $sub->current_period_end : now();
            $sub->update([
                'status' => Subscription::ACTIVE,
                'payment_method' => $method,
                'trial_ends_at' => null,
                'current_period_end' => $base->copy()->addMonth(),
                'coupon_months_left' => $sub->coupon_months_left !== null ? max(0, $sub->coupon_months_left - 1) : null,
            ]);
            $this->reactivateAccount($sub->account);
        });

        app(AccountNotifier::class)->notify($invoice->account, 'Pagamento confirmado', 'Recebemos o pagamento de R$ ' . number_format((float) $invoice->amount, 2, ',', '.') . '. Obrigado!');
    }

    public function addDays(Subscription $sub, int $days): void
    {
        $base = $sub->current_period_end && $sub->current_period_end->isFuture() ? $sub->current_period_end : now();
        $sub->update([
            'current_period_end' => $base->copy()->addDays($days),
            'status' => $sub->status === Subscription::TRIAL ? Subscription::TRIAL : Subscription::ACTIVE,
            'trial_ends_at' => $sub->status === Subscription::TRIAL ? $base->copy()->addDays($days) : $sub->trial_ends_at,
        ]);
        $this->reactivateAccount($sub->account);
    }

    public function cancel(Subscription $sub, bool $callGateway = true): void
    {
        if ($callGateway) {
            try {
                app(\App\Contracts\BillingGateway::class)->cancelSubscription($sub);
            } catch (\Throwable $e) {
                report($e);
            }
        }
        // mantém acesso até o fim do período pago
        $sub->update([
            'status' => Subscription::CANCELED,
            'ends_at' => $sub->current_period_end && $sub->current_period_end->isFuture() ? $sub->current_period_end : now(),
        ]);
    }

    public function suspend(Subscription $sub): void
    {
        $sub->update(['status' => Subscription::SUSPENDED]);
        app(AccountNotifier::class)->notify($sub->account, 'Conta suspensa', 'Sua assinatura está em atraso. Coletas e envios foram pausados até a regularização.', 'warning');
    }

    protected function reactivateAccount(Account $account): void
    {
        if ($account->status === Account::STATUS_SUSPENDED) {
            $account->update(['status' => Account::STATUS_ACTIVE]);
        }
    }

    /** Fatura em aberto do ciclo atual (cria se não houver). */
    public function openInvoice(Subscription $sub): Invoice
    {
        $existing = Invoice::where('subscription_id', $sub->id)->whereIn('status', ['pending', 'overdue'])->latest()->first();
        if ($existing) {
            return $existing;
        }
        return Invoice::create([
            'account_id' => $sub->account_id,
            'subscription_id' => $sub->id,
            'amount' => $sub->nextAmount(),
            'status' => 'pending',
            'method' => 'pix',
            'due_date' => ($sub->current_period_end && $sub->current_period_end->isFuture() ? $sub->current_period_end : now())->toDateString(),
        ]);
    }

    /**
     * Roda de hora em hora: vence trials, marca atraso, suspende após carência,
     * gera fatura Pix antes do vencimento e encerra canceladas.
     */
    public function sweep(): array
    {
        $stats = ['past_due' => 0, 'suspended' => 0, 'pix_invoices' => 0, 'ended' => 0, 'overdue_invoices' => 0];
        $grace = (int) config('ofertas.billing.grace_days', 3);
        $pixBefore = (int) config('ofertas.billing.pix_days_before', 3);

        Subscription::with('plan', 'account')->where('is_lifetime', false)->chunkById(200, function ($subs) use (&$stats, $grace, $pixBefore) {
            foreach ($subs as $sub) {
                $end = $sub->current_period_end ?? $sub->trial_ends_at;

                if ($sub->status === Subscription::CANCELED) {
                    if ($sub->ends_at && $sub->ends_at->isPast() && $sub->account->status === Account::STATUS_ACTIVE) {
                        $sub->account->update(['status' => Account::STATUS_CANCELED]);
                        $stats['ended']++;
                    }
                    continue;
                }
                if ($sub->plan->isFree() || !$end) {
                    continue;
                }

                // gerar Pix antes do vencimento (quem não usa cartão recorrente)
                if ($sub->payment_method !== 'card' && $end->copy()->subDays($pixBefore)->isPast()
                    && in_array($sub->status, [Subscription::TRIAL, Subscription::ACTIVE, Subscription::PAST_DUE], true)) {
                    $hasOpen = Invoice::where('subscription_id', $sub->id)->whereIn('status', ['pending', 'overdue'])->exists();
                    if (!$hasOpen) {
                        $this->openInvoice($sub);
                        $stats['pix_invoices']++;
                        app(AccountNotifier::class)->notify($sub->account, 'Fatura disponível', 'Sua fatura vence em ' . $end->format('d/m') . '. Pague pelo Pix no painel (Assinatura).');
                    }
                }

                if (in_array($sub->status, [Subscription::TRIAL, Subscription::ACTIVE], true) && $end->isPast()) {
                    $sub->update(['status' => Subscription::PAST_DUE]);
                    $stats['past_due']++;
                    continue;
                }

                if ($sub->status === Subscription::PAST_DUE && $end->copy()->addDays($grace)->isPast()) {
                    $this->suspend($sub);
                    $stats['suspended']++;
                }
            }
        });

        $stats['overdue_invoices'] = Invoice::where('status', 'pending')->whereDate('due_date', '<', now()->toDateString())->update(['status' => 'overdue']);

        return $stats;
    }
}
