<?php

namespace Tests;

use App\Billing\SubscriptionService;
use App\Models\Account;
use App\Models\Group;
use App\Models\Plan;
use App\Models\Store;
use App\Models\StoreConnection;
use App\Models\User;
use App\Models\WhatsappInstance;
use App\Support\RawOffer;
use App\Tenancy\CurrentAccount;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        \App\Whatsapp\WhatsappApiConfig::flush();
    }

    protected function tearDown(): void
    {
        CurrentAccount::forget();
        \App\Whatsapp\WhatsappApiConfig::flush();
        parent::tearDown();
    }

    /** Cria usuário + conta + assinatura no plano informado. */
    protected function makeAccount(string $planSlug = 'pro', string $status = 'active'): Account
    {
        $user = User::factory()->create(['phone' => '11999990000']);
        $account = Account::create(['name' => 'Conta ' . $user->id, 'owner_user_id' => $user->id, 'status' => 'active']);
        $account->users()->attach($user->id, ['role' => 'owner']);
        $user->update(['current_account_id' => $account->id]);
        $sub = app(SubscriptionService::class)->startTrial($account, Plan::where('slug', $planSlug)->firstOrFail());
        $sub->update(['status' => $status, 'current_period_end' => now()->addMonth()]);
        return $account->fresh();
    }

    /** Conta pronta para receber/enviar: WhatsApp conectado, grupo e lojas conectadas. */
    protected function readyAccount(array $groupOverrides = []): array
    {
        $account = $this->makeAccount();
        $instance = WhatsappInstance::withoutGlobalScopes()->create(['account_id' => $account->id, 'name' => 'Principal', 'external_instance_id' => 'inst-' . $account->id, 'status' => 'connected']);
        $group = Group::withoutGlobalScopes()->create(array_merge([
            'account_id' => $account->id,
            'whatsapp_instance_id' => $instance->id,
            'name' => 'Ofertas',
            'external_group_id' => '1203@g.us',
            'window_start' => '00:00',
            'window_end' => '23:59',
            'min_interval_minutes' => 10,
            'max_per_day' => 50,
            'auto_approve' => true,
            'min_discount' => 10,
            'min_rating' => 4,
            'min_sales' => 10,
        ], $groupOverrides));
        foreach (['shopee' => ['app_id' => 'cli-app', 'secret' => 'cli-secret'], 'ml' => ['tag' => 'minhatag', 'cookies' => '_csrf=abc; ssid=xyz']] as $key => $creds) {
            StoreConnection::withoutGlobalScopes()->create(['account_id' => $account->id, 'store_id' => Store::byKey($key)->id, 'credentials' => $creds, 'status' => 'ok']);
        }
        return [$account, $group, $instance];
    }

    protected function raw(array $over = []): RawOffer
    {
        return new RawOffer(...array_merge([
            'storeKey' => 'shopee',
            'externalId' => '111',
            'title' => 'Fone Bluetooth XYZ',
            'url' => 'https://shopee.com.br/Fone-i.10.111',
            'price' => 60.0,
            'originalPrice' => 100.0,
            'imageUrl' => 'https://cf.shopee.com.br/img.jpg',
            'rating' => 4.8,
            'salesCount' => 1200,
            'commissionRate' => 8.0,
        ], $over));
    }
}
