<?php

namespace Tests\Feature;

use App\Models\AccountOffer;
use App\Models\CatalogOffer;
use App\Models\Dispatch;
use App\Models\PriceHistory;
use App\Models\Store;
use App\Services\Catalog\CatalogCollector;
use App\Services\Distribution\DispatchScheduler;
use App\Services\Distribution\OfferMatcher;
use App\Services\Distribution\OfferSender;
use App\Support\Settings;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class OfferFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config([
            'ofertas.shopee.app_id' => 'plat-app',
            'ofertas.shopee.secret' => 'plat-secret',
            'ofertas.shopee.collect_pages' => 1,
            'ofertas.whatsapp.driver' => 'custom',
            'ofertas.whatsapp.base_url' => 'https://wa.test',
            'ofertas.whatsapp.token' => 'tok',
            'ofertas.dispatch.jitter_seconds' => 0,
            'ofertas.whatsapp.antiban.quiet_start' => '00:00',
            'ofertas.whatsapp.antiban.quiet_end' => '00:00',
        ]);
    }

    /** Http::fake empilha callbacks; troca a factory para o novo fake valer sozinho. */
    protected function freshHttp(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
    }

    protected function fakeApis(array $nodes): void
    {
        $this->freshHttp();
        Http::fake(function ($request) use ($nodes) {
            if (str_contains($request->url(), 'affiliate.shopee')) {
                $body = $request->body();
                if (str_contains($body, 'generateShortLink')) {
                    return Http::response(['data' => ['generateShortLink' => ['shortLink' => 'https://s.shopee.com.br/CLIENTE']]]);
                }
                return Http::response(['data' => ['productOfferV2' => ['nodes' => $nodes, 'pageInfo' => ['hasNextPage' => false]]]]);
            }
            if (str_contains($request->url(), 'wa.test')) {
                return Http::response(['messageId' => 'MSG1', 'status' => 'connected']);
            }
            return Http::response([], 404);
        });
    }

    protected function node(array $over = []): array
    {
        return array_merge([
            'itemId' => 555, 'productName' => 'Air Fryer 4L', 'productLink' => 'https://shopee.com.br/product/1/555',
            'offerLink' => 'https://s.shopee.com.br/PLAT', 'imageUrl' => 'https://cf.shopee/img.jpg',
            'price' => '229.90', 'priceMin' => '229.90', 'priceMax' => '229.90', 'priceDiscountRate' => 40,
            'commissionRate' => '0.08', 'ratingStar' => '4.8', 'sales' => 5300, 'shopName' => 'Loja', 'productCatIds' => [1, 2],
        ], $over);
    }

    public function test_shopee_signature_header_format(): void
    {
        $this->fakeApis([$this->node()]);
        \App\Stores\Shopee\ShopeeClient::platform()->productOffers(['keyword' => 'fone']);
        Http::assertSent(function ($req) {
            $auth = $req->header('Authorization')[0] ?? '';
            if (!preg_match('/^SHA256 Credential=plat-app, Timestamp=(\d+), Signature=([a-f0-9]{64})$/', $auth, $m)) {
                return false;
            }
            return hash('sha256', 'plat-app' . $m[1] . $req->body() . 'plat-secret') === $m[2];
        });
    }

    public function test_full_flow_collect_match_dispatch_send(): void
    {
        [$account, $group] = $this->readyAccount();
        $this->fakeApis([$this->node()]);

        $result = app(CatalogCollector::class)->collect('shopee');
        $this->assertNull($result['error']);
        $this->assertSame(1, CatalogOffer::count());
        $this->assertSame(1, PriceHistory::count());

        $this->assertSame(1, app(OfferMatcher::class)->matchPending());
        $offer = AccountOffer::withoutGlobalScopes()->first();
        $this->assertSame('approved', $offer->status); // grupo com auto_approve no plano Pro

        Queue::fake();
        $this->assertSame(1, app(DispatchScheduler::class)->run());
        $this->assertSame('queued', $offer->fresh()->status);
        Queue::assertPushed(\App\Jobs\SendOfferJob::class);

        $dispatch = app(OfferSender::class)->send($offer->fresh(), true);
        $this->assertNotFalse($dispatch);
        $this->assertSame('sent', $offer->fresh()->status);
        $this->assertSame('https://s.shopee.com.br/CLIENTE', $offer->fresh()->affiliate_url);

        Http::assertSent(function ($req) {
            if (!str_contains($req->url(), 'wa.test') || !str_contains($req->url(), 'send-image')) {
                return false;
            }
            $caption = $req['caption'];
            return str_contains($caption, 'https://s.shopee.com.br/CLIENTE') && str_contains($caption, 'Air Fryer') && str_contains($caption, '229,90') && $req['chatId'] === '1203@g.us';
        });

        // link gerado com a credencial DO CLIENTE e subId do grupo
        Http::assertSent(fn ($req) => str_contains($req->body(), 'generateShortLink') && str_contains($req->header('Authorization')[0], 'Credential=cli-app') && str_contains($req->body(), '"g' . $group->id . '"'));
    }

    public function test_dedup_does_not_resend_same_product(): void
    {
        [$account, $group] = $this->readyAccount();
        $this->fakeApis([$this->node()]);
        app(CatalogCollector::class)->collect('shopee');
        app(OfferMatcher::class)->matchPending();
        app(OfferSender::class)->send(AccountOffer::withoutGlobalScopes()->first(), true);

        // nova coleta com preço diferente → nova oferta de catálogo, mas não volta para o grupo (dedup 7 dias)
        $this->fakeApis([$this->node(['priceMin' => '219.90', 'price' => '219.90'])]);
        app(CatalogCollector::class)->collect('shopee');
        $this->assertSame(0, app(OfferMatcher::class)->matchPending());
    }

    public function test_group_filters(): void
    {
        [$account, $group] = $this->readyAccount(['min_discount' => 50, 'auto_approve' => false]);
        $this->fakeApis([$this->node()]); // 40% de desconto
        app(CatalogCollector::class)->collect('shopee');
        $this->assertSame(0, app(OfferMatcher::class)->matchPending());

        $group->update(['min_discount' => 30, 'blacklist' => ['fryer']]);
        CatalogOffer::query()->update(['matched' => false]);
        $this->assertSame(0, app(OfferMatcher::class)->matchPending());

        $group->update(['blacklist' => null, 'categories' => ['air fryer']]);
        CatalogOffer::query()->update(['matched' => false]);
        $this->assertSame(1, app(OfferMatcher::class)->matchPending());
        $this->assertSame('pending', AccountOffer::withoutGlobalScopes()->first()->status);
    }

    public function test_suspended_account_receives_nothing(): void
    {
        [$account] = $this->readyAccount();
        $account->subscription->update(['status' => 'suspended']);
        $this->fakeApis([$this->node()]);
        app(CatalogCollector::class)->collect('shopee');
        $this->assertSame(0, app(OfferMatcher::class)->matchPending());
    }

    public function test_dispatch_respects_window_and_interval(): void
    {
        [$account, $group] = $this->readyAccount();
        $this->fakeApis([$this->node(), $this->node(['itemId' => 556, 'productLink' => 'https://shopee.com.br/product/1/556'])]);
        app(CatalogCollector::class)->collect('shopee');
        app(OfferMatcher::class)->matchPending();
        Queue::fake();

        $this->assertSame(1, app(DispatchScheduler::class)->run());
        $this->assertSame(0, app(DispatchScheduler::class)->run()); // intervalo de 10 min

        $group->refresh()->update(['next_send_at' => null]);
        AccountOffer::withoutGlobalScopes()->where('status', 'queued')->update(['status' => 'sent']);
        $now = now()->format('H:i');
        $group->update(['window_start' => now()->addHours(2)->format('H:i'), 'window_end' => now()->addHours(3)->format('H:i')]);
        $this->assertSame(0, app(DispatchScheduler::class)->run(), "fora da janela ({$now})");
    }

    public function test_price_increase_expires_offer_before_sending(): void
    {
        [$account] = $this->readyAccount();
        $this->fakeApis([$this->node()]);
        app(CatalogCollector::class)->collect('shopee');
        app(OfferMatcher::class)->matchPending();
        $offer = AccountOffer::withoutGlobalScopes()->first();

        $this->fakeApis([$this->node(['priceMin' => '299.90', 'price' => '299.90'])]);
        $this->assertFalse(app(OfferSender::class)->send($offer));
        $this->assertSame('expired', $offer->fresh()->status);
        $this->assertSame(0, Dispatch::withoutGlobalScopes()->count());
    }

    public function test_expired_client_credentials_pause_and_notify(): void
    {
        [$account] = $this->readyAccount();
        $this->fakeApis([$this->node()]);
        app(CatalogCollector::class)->collect('shopee');
        app(OfferMatcher::class)->matchPending();
        $offer = AccountOffer::withoutGlobalScopes()->first();

        $this->freshHttp();
        Http::fake(fn ($req) => str_contains($req->body(), 'generateShortLink')
            ? Http::response(['errors' => [['message' => 'Invalid Signature', 'extensions' => ['code' => 10020]]]])
            : Http::response(['messageId' => 'x']));

        $this->assertFalse(app(OfferSender::class)->send($offer, true));
        $conn = \App\Models\StoreConnection::withoutGlobalScopes()->where('account_id', $account->id)->where('store_id', Store::byKey('shopee')->id)->first();
        $this->assertSame('expired', $conn->status);
        $this->assertSame('approved', $offer->fresh()->status); // volta para a fila quando reconectar
        $this->assertTrue(\App\Models\AccountLog::withoutGlobalScopes()->where('account_id', $account->id)->where('message', 'like', '%Reconecte%')->exists());
    }

    public function test_daily_plan_limit_stops_dispatch(): void
    {
        [$account, $group] = $this->readyAccount();
        $plan = $account->subscription->plan;
        $limits = $plan->limits;
        $limits['sends_per_day'] = 1;
        $plan->update(['limits' => $limits]);

        $product = \App\Models\Product::create(['store_id' => 1, 'external_id' => 'z', 'title' => 'Z', 'url' => 'https://shopee.com.br/z-i.1.2', 'current_price' => 10]);
        $o = AccountOffer::withoutGlobalScopes()->create(['account_id' => $account->id, 'product_id' => $product->id, 'group_id' => $group->id, 'status' => 'sent', 'price' => 10]);
        Dispatch::withoutGlobalScopes()->create(['account_id' => $account->id, 'account_offer_id' => $o->id, 'group_id' => $group->id, 'product_id' => $product->id, 'status' => 'sent', 'sent_at' => now()]);
        AccountOffer::withoutGlobalScopes()->create(['account_id' => $account->id, 'product_id' => $product->id, 'group_id' => $group->id, 'status' => 'approved', 'price' => 10]);

        Queue::fake();
        $this->assertSame(0, app(DispatchScheduler::class)->run());
    }

    public function test_settings_from_admin_override_config(): void
    {
        \App\Models\PlatformSetting::setValue('shopee_app_id', 'do-admin');
        \App\Models\PlatformSetting::setValue('shopee_secret', 'segredo');
        $this->assertSame('do-admin', Settings::get('shopee.app_id'));
        $this->assertSame('segredo', Settings::get('shopee.secret'));
        $this->assertNotSame('segredo', \App\Models\PlatformSetting::where('key', 'shopee_secret')->value('value'));
    }

    public function test_assisted_import_feeds_catalog_and_groups(): void
    {
        [$account, $group] = $this->readyAccount();
        $r = app(\App\Services\Catalog\OfferImporter::class)->import('ml', [
            ['id' => 'MLB65952157', 'is_product' => true, 'title' => 'Smartphone Samsung Galaxy A36', 'price' => 1319, 'original_price' => 2538, 'image' => 'https://img/x.webp'],
            ['id' => '4278235683', 'title' => 'Kit 2 Camisetas', 'price' => 117.8, 'original_price' => 238],
            ['id' => 'MLB1', 'title' => '', 'price' => 10], // inválido
        ], 'ml_assistida');

        $this->assertSame(['imported' => 2, 'new_offers' => 2, 'skipped' => 1], $r);
        $p = \App\Models\Product::where('external_id', 'MLB4278235683')->first();
        $this->assertSame('https://produto.mercadolivre.com.br/MLB-4278235683', $p->url);
        $this->assertSame('https://www.mercadolivre.com.br/p/MLB65952157', \App\Models\Product::where('external_id', 'MLB65952157')->value('url'));
        $this->assertTrue(\App\Models\CatalogOffer::first()->expires_at->isFuture());
        $this->assertSame(2, app(OfferMatcher::class)->matchPending());
    }

    public function test_group_created_later_receives_live_catalog_offers(): void
    {
        // oferta chega ao catálogo quando ainda não existe grupo
        $account = $this->makeAccount();
        $this->fakeApis([$this->node()]);
        app(CatalogCollector::class)->collect('shopee');
        $this->assertSame(0, app(OfferMatcher::class)->matchPending());

        // depois o cliente conecta tudo e cria o grupo pelo painel
        [, , $instance] = $this->readyAccount();
        $owner = $account->owner;
        $inst = \App\Models\WhatsappInstance::withoutGlobalScopes()->create(['account_id' => $account->id, 'name' => 'n', 'external_instance_id' => 'i', 'status' => 'connected']);
        \App\Models\StoreConnection::withoutGlobalScopes()->create(['account_id' => $account->id, 'store_id' => Store::byKey('shopee')->id, 'credentials' => ['app_id' => 'a', 'secret' => 'b'], 'status' => 'ok']);
        $this->actingAs($owner)->post(route('app.groups.store'), [
            'name' => 'Tardio', 'whatsapp_instance_id' => $inst->id, 'external_group_id' => 't@g.us',
            'window_start' => '08:00', 'window_end' => '22:00', 'min_interval_minutes' => 15, 'max_per_day' => 30,
            'min_discount' => 10, 'min_rating' => 4, 'min_sales' => 10, 'dedup_days' => 7, 'active' => 1,
        ])->assertSessionHas('success', fn ($m) => str_contains($m, '1 oferta(s) do catálogo'));

        $this->assertSame(1, AccountOffer::withoutGlobalScopes()->where('account_id', $account->id)->count());
    }

    public function test_reimport_after_validity_creates_new_offer(): void
    {
        [$account, $group] = $this->readyAccount(['auto_approve' => false]);
        $item = [['id' => 'MLB1', 'is_product' => true, 'title' => 'Liquidificador', 'price' => 94.9, 'original_price' => 265]];
        $importer = app(\App\Services\Catalog\OfferImporter::class);

        $this->assertSame(1, $importer->import('ml', $item)['new_offers']);
        // mesmo preço dentro da validade: não duplica, só renova
        $this->assertSame(0, $importer->import('ml', $item)['new_offers']);
        // validade passou e a limpeza não rodou: nova coleta cria oferta nova
        \App\Models\CatalogOffer::query()->update(['expires_at' => now()->subHour()]);
        $this->assertSame(1, $importer->import('ml', $item)['new_offers']);
        $this->assertSame(1, \App\Models\CatalogOffer::live()->count());
    }
}
