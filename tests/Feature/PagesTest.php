<?php

namespace Tests\Feature;

use App\Models\AccountOffer;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_public_pages_render(): void
    {
        foreach (['home', 'pricing', 'terms', 'privacy', 'login', 'register'] as $route) {
            $this->get(route($route))->assertOk();
        }
        $this->get(route('pricing'))->assertSee('Pro')->assertDontSee('Vitalício');
    }

    public function test_register_creates_account_in_trial(): void
    {
        $this->post(route('register'), [
            'name' => 'Fulano', 'email' => 'fulano@teste.com', 'phone' => '(11) 98888-7777',
            'password' => 'segredo123', 'password_confirmation' => 'segredo123', 'plan' => 'pro', 'terms' => '1',
        ])->assertRedirect(route('app.dashboard'));

        $user = User::where('email', 'fulano@teste.com')->first();
        $sub = $user->currentAccount()->subscription;
        $this->assertSame('trial', $sub->status);
        $this->assertTrue($sub->trial_ends_at->isFuture());
        $this->assertSame('11988887777', $user->phone);
    }

    public function test_cannot_register_on_private_plan(): void
    {
        $this->post(route('register'), [
            'name' => 'X', 'email' => 'x@teste.com', 'phone' => '11988887777',
            'password' => 'segredo123', 'password_confirmation' => 'segredo123', 'plan' => 'vitalicio', 'terms' => '1',
        ])->assertNotFound();
    }

    public function test_all_client_pages_render(): void
    {
        [$account, $group, $instance] = $this->readyAccount();
        $product = Product::create(['store_id' => Store::byKey('shopee')->id, 'external_id' => '1', 'title' => 'Produto teste', 'url' => 'https://shopee.com.br/p-i.1.1', 'current_price' => 50, 'original_price' => 80, 'image_url' => 'https://x/y.jpg']);
        $offer = AccountOffer::withoutGlobalScopes()->create(['account_id' => $account->id, 'product_id' => $product->id, 'group_id' => $group->id, 'status' => 'pending', 'price' => 50, 'reference_price' => 80, 'discount_pct' => 37.5]);
        \App\Services\Logging\OfferTimeline::add($offer, 'created', 'teste');
        $invoice = Invoice::create(['account_id' => $account->id, 'subscription_id' => $account->subscription->id, 'amount' => 99.9, 'status' => 'pending', 'due_date' => now()->toDateString()]);

        $user = $account->owner;
        $routes = [
            route('app.dashboard'), route('app.offers.index'), route('app.offers.index', ['status' => 'all']),
            route('app.groups.index'), route('app.groups.create'), route('app.groups.edit', $group),
            route('app.whatsapp.index'), route('app.connections.index'), route('app.watchlist.index'),
            route('app.templates.index'), route('app.templates.create'), route('app.reports.index'),
            route('app.history.index'), route('app.history.index', ['aba' => 'integracoes']), route('app.history.index', ['aba' => 'atividade']), route('app.history.index', ['aba' => 'avisos']),
            route('app.offers.show', $offer), route('app.reports.index', ['dias' => 7]), route('app.reports.index', ['de' => now()->subDays(3)->toDateString(), 'ate' => now()->toDateString()]),
            route('app.billing.index'), route('app.billing.invoice', $invoice), route('app.profile.edit'),
        ];
        foreach ($routes as $url) {
            $this->actingAs($user)->get($url)->assertOk();
        }
        $this->actingAs($user)->get(route('app.offers.index'))->assertSee('Produto teste');
        foreach (['envios', 'cliques', 'vendas'] as $type) {
            $this->actingAs($user)->get(route('app.reports.export', $type))->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        }
        $this->actingAs($user)->get(route('app.logs.index'))->assertRedirect();
    }

    public function test_all_admin_pages_render(): void
    {
        [$account] = $this->readyAccount();
        $admin = User::where('is_super_admin', true)->first();
        $plan = \App\Models\Plan::first();
        $routes = [
            route('admin.dashboard'), route('admin.accounts.index'), route('admin.accounts.show', $account),
            route('admin.invoices.index'), route('admin.plans.index'), route('admin.plans.create'), route('admin.plans.edit', $plan),
            route('admin.coupons.index'), route('admin.coupons.create'), route('admin.announcements.index'), route('admin.announcements.create'),
            route('admin.health.index'), route('admin.settings.edit'), route('admin.audit.index'),
            route('admin.reports.index'), route('admin.logs.index'), route('admin.logs.index', ['status' => 'error', 'service' => 'whatsapp']),
            route('admin.system.index'), route('admin.whatsapp-api.edit'),
        ];
        foreach ($routes as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
        foreach (['clientes', 'faturas'] as $type) {
            $this->actingAs($admin)->get(route('admin.reports.export', $type))->assertOk();
        }
        // admin também usa o painel como cliente (conta vitalícia)
        $this->actingAs($admin)->get(route('app.dashboard'))->assertOk()->assertSee('Vitalício');
    }

    public function test_admin_seed_has_lifetime_account(): void
    {
        $admin = User::where('is_super_admin', true)->first();
        $sub = $admin->currentAccount()->subscription;
        $this->assertTrue($sub->is_lifetime);
        $this->assertTrue($admin->currentAccount()->canOperate());
        $this->assertNull($sub->plan->limit('groups'));
    }

    public function test_admin_impersonation(): void
    {
        [$account] = $this->readyAccount();
        $admin = User::where('is_super_admin', true)->first();
        $this->actingAs($admin)->post(route('admin.accounts.impersonate', $account))->assertRedirect(route('app.dashboard'));
        $this->actingAs($admin)->get(route('app.groups.index'))->assertOk()->assertSee('Ofertas');
        $this->actingAs($admin)->post(route('admin.impersonate.stop'))->assertRedirect(route('admin.accounts.show', $account->id));
    }

    public function test_plan_limit_blocks_new_group(): void
    {
        $account = $this->makeAccount('starter');
        \App\Models\WhatsappInstance::withoutGlobalScopes()->create(['account_id' => $account->id, 'name' => 'a', 'status' => 'connected']);
        foreach ([1, 2] as $i) {
            \App\Models\Group::withoutGlobalScopes()->create(['account_id' => $account->id, 'name' => "g$i", 'external_group_id' => "$i@g.us"]);
        }
        $this->actingAs($account->owner)->get(route('app.groups.create'))->assertRedirect()->assertSessionHas('error');
    }
}
