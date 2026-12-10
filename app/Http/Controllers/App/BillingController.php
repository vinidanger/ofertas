<?php

namespace App\Http\Controllers\App;

use App\Billing\SubscriptionService;
use App\Contracts\BillingGateway;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Services\Logging\Activity;

class BillingController extends AppController
{
    public function index()
    {
        $account = $this->account();
        return view('app.billing', [
            'subscription' => $account->subscription,
            'plans' => Plan::where('is_public', true)->where('is_active', true)->orderBy('sort')->orderBy('price_monthly')->get(),
            'invoices' => Invoice::where('account_id', $account->id)->latest()->limit(24)->get(),
        ]);
    }

    /** Pagar: cartão (assinatura recorrente MP) ou Pix (fatura avulsa). */
    public function checkout(Request $request, BillingGateway $gateway, SubscriptionService $subs)
    {
        $this->ensureOwner();
        $data = $request->validate(['method' => ['required', Rule::in(['card', 'pix'])]]);
        $sub = $this->account()->subscription ?? abort(404);
        abort_if($sub->is_lifetime, 422, 'Assinatura vitalícia não precisa de pagamento.');

        if ($sub->status === Subscription::CANCELED) {
            $sub->update(['status' => Subscription::PAST_DUE, 'ends_at' => null]);
        }
        $email = auth()->user()->email;
        $amount = $sub->nextAmount();

        if ($data['method'] === 'card') {
            if ($sub->payment_method === 'card' && $sub->gateway_subscription_id) {
                try {
                    $gateway->cancelSubscription($sub); // troca de cartão: recria
                } catch (\Throwable $e) {
                    report($e);
                }
            }
            $url = $gateway->createCardSubscription($sub, $email, $amount);
            Activity::log('Iniciou pagamento por cartão (assinatura recorrente).');
            return redirect()->away($url);
        }

        $sub->update(['payment_method' => 'pix']);
        $invoice = $subs->openInvoice($sub->fresh());
        if (!$invoice->pix_qr_code) {
            $invoice = $gateway->createPixPayment($invoice, $email);
        }
        return redirect()->route('app.billing.invoice', $invoice);
    }

    public function invoice(Invoice $invoice)
    {
        abort_unless($invoice->account_id === $this->account()->id, 404);
        if (request()->wantsJson()) {
            return response()->json(['status' => $invoice->status]);
        }
        return view('app.invoice', compact('invoice'));
    }

    public function changePlan(Request $request, SubscriptionService $subs)
    {
        $this->ensureOwner();
        $data = $request->validate(['plan' => ['required', Rule::exists('plans', 'id')->where('is_public', true)->where('is_active', true)]]);
        $sub = $this->account()->subscription ?? abort(404);
        abort_if($sub->is_lifetime, 422, 'Sua assinatura é vitalícia.');
        $plan = Plan::findOrFail($data['plan']);
        $subs->changePlan($sub, $plan);
        Activity::log("Trocou o plano para {$plan->name}.");

        // fatura Pix em aberto passa a ter o valor novo
        Invoice::where('subscription_id', $sub->id)->where('status', 'pending')->whereNull('gateway_payment_id')->update(['amount' => $sub->fresh()->nextAmount()]);
        return back()->with('success', "Plano alterado para {$plan->name}.");
    }

    public function cancel(SubscriptionService $subs)
    {
        $this->ensureOwner();
        $sub = $this->account()->subscription ?? abort(404);
        abort_if($sub->is_lifetime, 422);
        $subs->cancel($sub);
        Activity::log('Cancelou a assinatura.');
        $until = $sub->fresh()->ends_at?->format('d/m/Y');
        return back()->with('success', "Assinatura cancelada. Você continua com acesso até {$until}.");
    }
}
