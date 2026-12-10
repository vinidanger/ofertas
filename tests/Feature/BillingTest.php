<?php

namespace Tests\Feature;

use App\Billing\SubscriptionService;
use App\Models\Invoice;
use App\Models\Subscription;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config(['ofertas.mercadopago.access_token' => 'TEST-token', 'ofertas.mercadopago.webhook_secret' => 'whsec']);
    }

    protected function signedWebhook(array $body, string $dataId)
    {
        $ts = (string) time();
        $requestId = 'req-1';
        $sig = hash_hmac('sha256', "id:{$dataId};request-id:{$requestId};ts:{$ts};", 'whsec');
        return $this->postJson(route('webhooks.mercadopago') . '?data.id=' . $dataId . '&type=' . $body['type'], $body, [
            'x-signature' => "ts={$ts},v1={$sig}",
            'x-request-id' => $requestId,
        ]);
    }

    public function test_pix_webhook_marks_invoice_paid_and_extends_period(): void
    {
        $account = $this->makeAccount('pro', 'past_due');
        $sub = $account->subscription;
        $sub->update(['current_period_end' => now()->subDay(), 'payment_method' => 'pix']);
        $invoice = app(SubscriptionService::class)->openInvoice($sub->fresh());

        Http::fake(['api.mercadopago.com/v1/payments/987' => Http::response(['id' => 987, 'status' => 'approved', 'external_reference' => 'inv_' . $invoice->id])]);

        $this->signedWebhook(['type' => 'payment', 'data' => ['id' => '987']], '987')->assertOk();

        $this->assertSame('paid', $invoice->fresh()->status);
        $sub->refresh();
        $this->assertSame('active', $sub->status);
        $this->assertTrue($sub->current_period_end->greaterThan(now()->addDays(27)));
    }

    public function test_webhook_with_bad_signature_is_rejected(): void
    {
        $this->postJson(route('webhooks.mercadopago') . '?data.id=1&type=payment', ['type' => 'payment', 'data' => ['id' => '1']], ['x-signature' => 'ts=1,v1=errado'])->assertStatus(401);
    }

    public function test_paid_twice_does_not_double_extend(): void
    {
        $account = $this->makeAccount('pro', 'past_due');
        $sub = $account->subscription;
        $invoice = app(SubscriptionService::class)->openInvoice($sub);
        app(SubscriptionService::class)->markInvoicePaid($invoice, 'pix');
        $end = $sub->fresh()->current_period_end;
        app(SubscriptionService::class)->markInvoicePaid($invoice->fresh(), 'pix');
        $this->assertEquals($end, $sub->fresh()->current_period_end);
    }

    public function test_card_subscription_checkout_redirects_to_mercadopago(): void
    {
        $account = $this->makeAccount('pro', 'trial');
        Http::fake(['api.mercadopago.com/preapproval' => Http::response(['id' => 'pre_123', 'init_point' => 'https://www.mercadopago.com.br/subscriptions/checkout?preapproval_id=pre_123'])]);

        $this->actingAs($account->owner)->post(route('app.billing.checkout'), ['method' => 'card'])
            ->assertRedirect('https://www.mercadopago.com.br/subscriptions/checkout?preapproval_id=pre_123');

        $this->assertSame('pre_123', $account->subscription->fresh()->gateway_subscription_id);
        Http::assertSent(fn ($r) => $r['auto_recurring']['transaction_amount'] == 99.9 && $r['auto_recurring']['frequency_type'] === 'months' && $r['external_reference'] === 'sub_' . $account->subscription->id);
    }

    public function test_recurring_card_payment_webhook(): void
    {
        $account = $this->makeAccount('pro', 'trial');
        $account->subscription->update(['gateway' => 'mercadopago', 'gateway_subscription_id' => 'pre_9', 'payment_method' => 'card']);
        Http::fake(['api.mercadopago.com/authorized_payments/555' => Http::response(['id' => 555, 'preapproval_id' => 'pre_9', 'transaction_amount' => 99.9, 'status' => 'processed', 'payment' => ['id' => 777, 'status' => 'approved']])]);

        $this->signedWebhook(['type' => 'subscription_authorized_payment', 'data' => ['id' => '555']], '555')->assertOk();

        $this->assertSame('active', $account->subscription->fresh()->status);
        $this->assertSame(1, Invoice::where('account_id', $account->id)->where('status', 'paid')->count());
    }

    public function test_pix_checkout_generates_qr(): void
    {
        $account = $this->makeAccount('pro', 'trial');
        Http::fake(['api.mercadopago.com/v1/payments' => Http::response(['id' => 42, 'point_of_interaction' => ['transaction_data' => ['qr_code' => '00020126PIX', 'qr_code_base64' => 'iVBOR', 'ticket_url' => 'https://mp/ticket']]])]);

        $res = $this->actingAs($account->owner)->post(route('app.billing.checkout'), ['method' => 'pix']);
        $invoice = Invoice::where('account_id', $account->id)->first();
        $res->assertRedirect(route('app.billing.invoice', $invoice));
        $this->assertSame('00020126PIX', $invoice->pix_qr_code);
        Http::assertSent(fn ($r) => $r['payment_method_id'] === 'pix' && $r['external_reference'] === 'inv_' . $invoice->id);
    }

    public function test_sweep_trial_to_past_due_to_suspended(): void
    {
        $account = $this->makeAccount('pro', 'trial');
        $sub = $account->subscription;
        $sub->update(['trial_ends_at' => now()->subHour(), 'current_period_end' => now()->subHour()]);

        $subs = app(SubscriptionService::class);
        $subs->sweep();
        $this->assertSame('past_due', $sub->fresh()->status);
        $this->assertTrue($account->fresh()->canOperate()); // carência

        $sub->update(['current_period_end' => now()->subDays(4)]);
        $subs->sweep();
        $this->assertSame('suspended', $sub->fresh()->status);
        $this->assertFalse($account->fresh()->canOperate());
    }

    public function test_sweep_creates_pix_invoice_before_due(): void
    {
        $account = $this->makeAccount('pro', 'active');
        $account->subscription->update(['current_period_end' => now()->addDays(2), 'payment_method' => 'pix']);
        app(SubscriptionService::class)->sweep();
        $this->assertSame(1, Invoice::where('account_id', $account->id)->where('status', 'pending')->count());
        app(SubscriptionService::class)->sweep();
        $this->assertSame(1, Invoice::where('account_id', $account->id)->count()); // não duplica
    }

    public function test_lifetime_is_never_charged_or_suspended(): void
    {
        $account = $this->makeAccount('pro', 'active');
        app(SubscriptionService::class)->grantLifetime($account, \App\Models\Plan::where('slug', 'vitalicio')->first());
        $account->subscription->update(['current_period_end' => now()->subYear()]);
        app(SubscriptionService::class)->sweep();
        $sub = $account->fresh()->subscription;
        $this->assertTrue($sub->is_lifetime);
        $this->assertSame('active', $sub->status);
        $this->assertSame(0, Invoice::where('account_id', $account->id)->count());
    }

    public function test_coupon_applies_and_counts_down(): void
    {
        $coupon = \App\Models\Coupon::create(['code' => 'METADE', 'type' => 'percent', 'value' => 50, 'duration_months' => 1, 'active' => true]);
        $account = $this->makeAccount('pro', 'active');
        $account->subscription->update(['coupon_id' => $coupon->id, 'coupon_months_left' => 1]);
        $sub = $account->subscription->fresh();
        $this->assertEqualsWithDelta(49.95, $sub->nextAmount(), 0.01);
        $invoice = app(SubscriptionService::class)->openInvoice($sub);
        app(SubscriptionService::class)->markInvoicePaid($invoice, 'pix');
        $this->assertEqualsWithDelta(99.9, $sub->fresh()->nextAmount(), 0.01);
    }

    public function test_downgrade_pauses_extra_groups(): void
    {
        [$account] = $this->readyAccount();
        foreach ([2, 3] as $i) {
            \App\Models\Group::withoutGlobalScopes()->create(['account_id' => $account->id, 'name' => "g$i", 'external_group_id' => "$i@g.us"]);
        }
        app(SubscriptionService::class)->changePlan($account->subscription, \App\Models\Plan::where('slug', 'starter')->first());
        $this->assertSame(1, \App\Models\Group::withoutGlobalScopes()->where('account_id', $account->id)->where('paused_by_plan', true)->count());
    }
}
