<?php

namespace App\Billing;

use App\Contracts\BillingGateway;
use App\Exceptions\IntegrationException;
use App\Models\Invoice;
use App\Models\Subscription;
use App\Services\Logging\IntegrationLogger;
use App\Support\Settings;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Mercado Pago:
 *  - Cartão: Assinaturas (preapproval) sem plano associado → MP cobra todo mês.
 *  - Pix: pagamento avulso por fatura (preapproval não aceita Pix recorrente).
 */
class MercadoPagoGateway implements BillingGateway
{
    public function __construct(protected SubscriptionService $subscriptions)
    {
    }

    protected function http(): PendingRequest
    {
        $token = (string) Settings::get('mercadopago.access_token');
        if ($token === '') {
            throw new IntegrationException('Mercado Pago não configurado (ADM → Configurações).');
        }
        return Http::baseUrl(config('ofertas.mercadopago.base_url'))->withToken($token)->acceptJson()->timeout(30);
    }

    protected function check($response, string $action): array
    {
        $req = $response->transferStats?->getRequest();
        $endpoint = $req ? (string) $req->getUri() : null;
        $logAction = str_contains((string) $endpoint, 'preapproval') ? 'preapproval' : 'payment';
        $log = IntegrationLogger::begin('mercadopago', $logAction, $endpoint, $req ? (string) $req->getBody() : null)->with(['etapa' => $action]);

        if (!$response->successful()) {
            $msg = $response->json('message') ?? $response->body();
            Log::warning("MercadoPago {$action} falhou", ['status' => $response->status(), 'body' => $response->body()]);
            $log->fail("{$action}: " . mb_substr((string) $msg, 0, 300), $response->status(), $response->body());
            throw new IntegrationException("Mercado Pago recusou ({$action}): " . mb_substr((string) $msg, 0, 200));
        }
        $json = $response->json() ?? [];
        $log->ok($response->status(), array_intersect_key($json, array_flip(['id', 'status', 'status_detail', 'external_reference', 'transaction_amount', 'init_point', 'preapproval_id'])));
        return $json;
    }

    public function createCardSubscription(Subscription $subscription, string $payerEmail, float $amount): string
    {
        $data = $this->check($this->http()->post('/preapproval', [
            'reason' => config('app.name') . ' — Plano ' . $subscription->plan->name,
            'external_reference' => 'sub_' . $subscription->id,
            'payer_email' => $payerEmail,
            'back_url' => route('app.billing.index'),
            'status' => 'pending',
            'auto_recurring' => [
                'frequency' => 1,
                'frequency_type' => 'months',
                'transaction_amount' => round($amount, 2),
                'currency_id' => 'BRL',
            ],
        ]), 'criar assinatura');

        $subscription->update([
            'gateway' => 'mercadopago',
            'gateway_subscription_id' => $data['id'] ?? null,
            'payment_method' => 'card',
        ]);

        return $data['init_point'] ?? throw new IntegrationException('Mercado Pago não devolveu o link de pagamento.');
    }

    public function createPixPayment(Invoice $invoice, string $payerEmail): Invoice
    {
        $data = $this->check($this->http()
            ->withHeaders(['X-Idempotency-Key' => 'inv-' . $invoice->id . '-' . Str::random(8)])
            ->post('/v1/payments', [
                'transaction_amount' => round((float) $invoice->amount, 2),
                'description' => config('app.name') . ' — Fatura #' . $invoice->id,
                'payment_method_id' => 'pix',
                'external_reference' => 'inv_' . $invoice->id,
                'notification_url' => route('webhooks.mercadopago'),
                'date_of_expiration' => now()->addDays(3)->format('Y-m-d\TH:i:s.vP'),
                'payer' => ['email' => $payerEmail],
            ]), 'gerar Pix');

        $tx = $data['point_of_interaction']['transaction_data'] ?? [];
        $invoice->update([
            'method' => 'pix',
            'gateway_payment_id' => (string) ($data['id'] ?? ''),
            'pix_qr_code' => $tx['qr_code'] ?? null,
            'pix_qr_base64' => $tx['qr_code_base64'] ?? null,
            'payment_url' => $tx['ticket_url'] ?? null,
        ]);
        return $invoice->fresh();
    }

    public function cancelSubscription(Subscription $subscription): void
    {
        if ($subscription->gateway !== 'mercadopago' || !$subscription->gateway_subscription_id) {
            return;
        }
        $this->check($this->http()->put('/preapproval/' . $subscription->gateway_subscription_id, ['status' => 'cancelled']), 'cancelar assinatura');
    }

    public function updateSubscriptionAmount(Subscription $subscription, float $amount): void
    {
        if ($subscription->gateway !== 'mercadopago' || !$subscription->gateway_subscription_id) {
            return;
        }
        $this->check($this->http()->put('/preapproval/' . $subscription->gateway_subscription_id, [
            'reason' => config('app.name') . ' — Plano ' . $subscription->plan->name,
            'auto_recurring' => ['transaction_amount' => round($amount, 2), 'currency_id' => 'BRL'],
        ]), 'alterar valor');
    }

    public function verifySignature(Request $request): bool
    {
        $secret = (string) Settings::get('mercadopago.webhook_secret');
        if ($secret === '') {
            return true; // sem secret configurado: segurança vem da reconsulta na API
        }
        $header = (string) $request->header('x-signature');
        $parts = [];
        foreach (explode(',', $header) as $piece) {
            [$k, $v] = array_pad(explode('=', trim($piece), 2), 2, '');
            $parts[$k] = $v;
        }
        if (empty($parts['ts']) || empty($parts['v1'])) {
            return false;
        }
        $dataId = (string) ($request->query('data_id') ?? $request->query('data.id') ?? $request->input('data.id', ''));
        if (ctype_alnum($dataId)) {
            $dataId = strtolower($dataId);
        }
        $manifest = '';
        if ($dataId !== '') {
            $manifest .= "id:{$dataId};";
        }
        if ($request->header('x-request-id')) {
            $manifest .= 'request-id:' . $request->header('x-request-id') . ';';
        }
        $manifest .= "ts:{$parts['ts']};";
        return hash_equals(hash_hmac('sha256', $manifest, $secret), $parts['v1']);
    }

    public function handleWebhook(Request $request): void
    {
        $log = IntegrationLogger::begin('mercadopago', 'webhook', $request->path(), ['query' => $request->query(), 'body' => $request->all()], 'in');
        if (!$this->verifySignature($request)) {
            $log->fail('Assinatura inválida (x-signature)', 401);
            throw new IntegrationException('Assinatura do webhook do Mercado Pago inválida.');
        }
        try {
            $this->processWebhook($request);
            $log->ok(200);
        } catch (\Throwable $e) {
            $log->fail($e->getMessage(), 500);
            throw $e;
        }
    }

    protected function processWebhook(Request $request): void
    {
        $type = (string) ($request->input('type') ?? $request->query('type') ?? $request->input('topic') ?? $request->query('topic'));
        $id = (string) ($request->input('data.id') ?? $request->query('data_id') ?? $request->query('data.id') ?? $request->query('id'));
        if ($id === '') {
            return;
        }

        match ($type) {
            'payment' => $this->onPayment($id),
            'subscription_preapproval', 'preapproval' => $this->onPreapproval($id),
            'subscription_authorized_payment', 'authorized_payment' => $this->onAuthorizedPayment($id),
            default => null,
        };
    }

    protected function onPayment(string $paymentId): void
    {
        $payment = $this->check($this->http()->get('/v1/payments/' . $paymentId), 'consultar pagamento');
        $ref = (string) ($payment['external_reference'] ?? '');
        $status = $payment['status'] ?? '';

        if (str_starts_with($ref, 'inv_')) {
            $invoice = Invoice::find((int) substr($ref, 4));
            if (!$invoice) {
                return;
            }
            if ($status === 'approved') {
                $this->subscriptions->markInvoicePaid($invoice, 'pix', $paymentId);
            } elseif (in_array($status, ['refunded', 'charged_back'], true)) {
                $invoice->update(['status' => 'refunded']);
            } elseif (in_array($status, ['cancelled', 'rejected'], true) && $invoice->status === 'pending') {
                $invoice->update(['notes' => 'Pagamento ' . $status . ' no Mercado Pago']);
            }
        }
    }

    protected function onPreapproval(string $preapprovalId): void
    {
        $pre = $this->check($this->http()->get('/preapproval/' . $preapprovalId), 'consultar assinatura');
        $subscription = $this->findSubscription($pre);
        if (!$subscription) {
            return;
        }
        $subscription->update(['gateway' => 'mercadopago', 'gateway_subscription_id' => $preapprovalId, 'payment_method' => 'card']);
        $status = $pre['status'] ?? '';
        if ($status === 'cancelled') {
            $this->subscriptions->cancel($subscription, false);
        }
        // 'authorized' só confirma o cartão; o período é liberado quando chega o pagamento autorizado.
    }

    protected function onAuthorizedPayment(string $authorizedId): void
    {
        $ap = $this->check($this->http()->get('/authorized_payments/' . $authorizedId), 'consultar cobrança recorrente');
        $preId = $ap['preapproval_id'] ?? null;
        $subscription = $preId ? Subscription::where('gateway_subscription_id', $preId)->first() : null;
        if (!$subscription) {
            return;
        }
        $paymentStatus = $ap['payment']['status'] ?? $ap['status'] ?? '';
        if (!in_array($paymentStatus, ['approved', 'processed'], true)) {
            return;
        }
        $paymentId = (string) ($ap['payment']['id'] ?? $authorizedId);
        if (Invoice::where('gateway_payment_id', $paymentId)->where('status', 'paid')->exists()) {
            return;
        }
        $invoice = Invoice::create([
            'account_id' => $subscription->account_id,
            'subscription_id' => $subscription->id,
            'amount' => (float) ($ap['transaction_amount'] ?? $subscription->nextAmount()),
            'status' => 'pending',
            'method' => 'card',
            'due_date' => now()->toDateString(),
            'gateway_payment_id' => $paymentId,
        ]);
        $this->subscriptions->markInvoicePaid($invoice, 'card', $paymentId);
    }

    protected function findSubscription(array $pre): ?Subscription
    {
        $ref = (string) ($pre['external_reference'] ?? '');
        if (str_starts_with($ref, 'sub_')) {
            return Subscription::find((int) substr($ref, 4));
        }
        return Subscription::where('gateway_subscription_id', $pre['id'] ?? '')->first();
    }
}
