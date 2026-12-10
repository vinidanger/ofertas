<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\User;
use App\Stores\MercadoLivre\MercadoLivreProvider;
use App\Stores\MercadoLivre\MlApi;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MlApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    protected function configure(array $extra = []): Store
    {
        $store = Store::byKey('ml');
        $store->update(['platform_credentials' => array_merge([
            'api_client_id' => '123',
            'api_client_secret' => 'sec',
            'api_redirect_uri' => 'https://meusite.com/admin/ml/callback',
        ], $extra)]);
        return $store->fresh();
    }

    public function test_admin_connects_by_pasting_return_url(): void
    {
        $this->configure();
        Http::fake([
            'api.mercadolibre.com/oauth/token' => Http::response(['access_token' => 'APP-1', 'refresh_token' => 'TG-R1', 'expires_in' => 21600]),
            'api.mercadolibre.com/users/me' => Http::response(['id' => 77, 'nickname' => 'PAGUEMENOS']),
        ]);
        $admin = User::where('is_super_admin', true)->first();

        $this->actingAs($admin)->post(route('admin.ml.connect'))
            ->assertRedirectContains('auth.mercadolivre.com.br/authorization')
            ->assertRedirectContains(urlencode('https://meusite.com/admin/ml/callback'));
        $state = session('ml_oauth_state');

        $this->actingAs($admin)->post(route('admin.ml.paste'), ['return_url' => "https://meusite.com/admin/ml/callback?code=TG-abc&state={$state}"])
            ->assertSessionHas('success');

        $c = Store::byKey('ml')->platform_credentials;
        $this->assertSame('APP-1', $c['api_access_token']);
        $this->assertSame('TG-R1', $c['api_refresh_token']);
        $this->assertSame('PAGUEMENOS (#77)', $c['api_user']);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/oauth/token') && $r['code'] === 'TG-abc'
            && $r['grant_type'] === 'authorization_code' && $r['redirect_uri'] === 'https://meusite.com/admin/ml/callback');
        $this->assertTrue(MlApi::connected());
    }

    public function test_callback_rejects_wrong_state(): void
    {
        $this->configure();
        $admin = User::where('is_super_admin', true)->first();
        $this->actingAs($admin)->withSession(['ml_oauth_state' => 'good'])
            ->get(route('admin.ml.callback', ['code' => 'TG-x', 'state' => 'bad']))
            ->assertSessionHas('error');
        $this->assertFalse(MlApi::connected());
    }

    public function test_expired_token_is_refreshed_and_rotated(): void
    {
        $this->configure(['api_access_token' => 'OLD', 'api_refresh_token' => 'TG-R1', 'api_expires_at' => now()->subMinute()->toIso8601String()]);
        Http::fake([
            'api.mercadolibre.com/oauth/token' => Http::response(['access_token' => 'NEW', 'refresh_token' => 'TG-R2', 'expires_in' => 21600]),
            'api.mercadolibre.com/users/me' => Http::response(['nickname' => 'X']),
        ]);
        MlApi::platform()->get('/users/me');

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/users/me') && $r->hasHeader('Authorization', 'Bearer NEW'));
        $this->assertSame('TG-R2', Store::byKey('ml')->platform_credentials['api_refresh_token']);
    }

    public function test_collect_falls_back_to_highlights_and_keeps_only_discounts(): void
    {
        $this->configure(['api_access_token' => 'T', 'api_refresh_token' => 'R', 'api_expires_at' => now()->addHour()->toIso8601String(), 'api_categories' => 'MLB1000']);
        Http::fake([
            'api.mercadolibre.com/sites/MLB/search*' => Http::response(['message' => 'forbidden'], 403),
            'api.mercadolibre.com/highlights/MLB/category/MLB1000' => Http::response(['content' => [
                ['id' => 'MLB111', 'type' => 'ITEM', 'position' => 1],
                ['id' => 'MLB222', 'type' => 'ITEM', 'position' => 2],
                ['id' => 'MLB900', 'type' => 'PRODUCT', 'position' => 3],
            ]]),
            'api.mercadolibre.com/items*' => Http::response([
                ['code' => 200, 'body' => ['id' => 'MLB111', 'title' => 'Fone JBL', 'price' => 199.9, 'original_price' => 299.9, 'permalink' => 'https://produto.mercadolivre.com.br/MLB-111-fone-_JM', 'thumbnail' => 'http://http2.mlstatic.com/D_1-I.jpg', 'status' => 'active', 'available_quantity' => 5]],
                ['code' => 200, 'body' => ['id' => 'MLB222', 'title' => 'Sem desconto', 'price' => 50, 'original_price' => null, 'permalink' => 'https://produto.mercadolivre.com.br/MLB-222-x-_JM', 'status' => 'active']],
            ]),
            'api.mercadolibre.com/products/MLB900' => Http::response(['id' => 'MLB900', 'name' => 'Air Fryer', 'status' => 'active', 'permalink' => 'https://www.mercadolivre.com.br/air-fryer/p/MLB900',
                'pictures' => [['url' => 'https://http2.mlstatic.com/D_9-O.jpg']], 'buy_box_winner' => ['item_id' => 'MLB901', 'price' => 349, 'original_price' => 499]]),
        ]);

        $offers = iterator_to_array((new MercadoLivreProvider())->collect(), false);

        $this->assertCount(2, $offers);
        $byId = collect($offers)->keyBy('externalId');
        $this->assertSame(349.0, $byId['MLB900']->price);
        $this->assertSame(499.0, $byId['MLB900']->originalPrice);
        $this->assertSame('https://www.mercadolivre.com.br/air-fryer/p/MLB900', $byId['MLB900']->url);
        $this->assertSame('https://http2.mlstatic.com/D_1-O.jpg', $byId['MLB111']->imageUrl);
        $this->assertNull(app(\App\Services\Catalog\CatalogCollector::class)->skipReason('ml'));
    }

    public function test_refresh_uses_api_when_connected(): void
    {
        $this->configure(['api_access_token' => 'T', 'api_refresh_token' => 'R', 'api_expires_at' => now()->addHour()->toIso8601String()]);
        Http::fake([
            'api.mercadolibre.com/items*' => Http::response([
                ['code' => 200, 'body' => ['id' => 'MLB5551234567', 'title' => 'Mouse', 'price' => 80, 'original_price' => 100, 'permalink' => 'https://produto.mercadolivre.com.br/MLB-5551234567-mouse-_JM', 'status' => 'paused', 'available_quantity' => 0]],
            ]),
        ]);
        $product = new \App\Models\Product(['url' => 'https://produto.mercadolivre.com.br/MLB-5551234567-mouse-_JM']);
        $offer = (new MercadoLivreProvider())->refresh($product);
        $this->assertSame(80.0, $offer->price);
        $this->assertFalse($offer->inStock);
    }
}
