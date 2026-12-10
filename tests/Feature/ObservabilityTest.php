<?php

namespace Tests\Feature;

use App\Models\AccountLog;
use App\Models\AccountOffer;
use App\Models\CollectRun;
use App\Models\Conversion;
use App\Models\IntegrationLog;
use App\Models\LinkClick;
use App\Models\OfferEvent;
use App\Models\Store;
use App\Models\TrackedLink;
use App\Models\User;
use App\Services\Catalog\CatalogCollector;
use App\Services\ConversionImporter;
use App\Services\Distribution\OfferMatcher;
use App\Services\Distribution\OfferSender;
use App\Services\Logging\IntegrationLogger;
use App\Services\PlatformAlerts;
use App\Whatsapp\HttpWhatsappGateway;
use App\Whatsapp\WhatsappApiConfig;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ObservabilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config([
            'ofertas.shopee.app_id' => 'plat-app', 'ofertas.shopee.secret' => 'plat-secret', 'ofertas.shopee.collect_pages' => 1,
            'ofertas.whatsapp.driver' => 'custom', 'ofertas.whatsapp.base_url' => 'https://wa.test', 'ofertas.whatsapp.token' => 'SUPERTOKEN123',
            'ofertas.dispatch.jitter_seconds' => 0,
            'ofertas.whatsapp.antiban.quiet_start' => '00:00',
            'ofertas.whatsapp.antiban.quiet_end' => '00:00',
        ]);
        WhatsappApiConfig::flush();
    }

    protected function fake(bool $waFails = false): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(function ($request) use ($waFails) {
            if (str_contains($request->url(), 'affiliate.shopee')) {
                if (str_contains($request->body(), 'generateShortLink')) {
                    return Http::response(['data' => ['generateShortLink' => ['shortLink' => 'https://s.shopee.com.br/CLI']]]);
                }
                return Http::response(['data' => ['productOfferV2' => ['nodes' => [[
                    'itemId' => 777, 'productName' => 'Fone Gamer', 'productLink' => 'https://shopee.com.br/product/1/777', 'imageUrl' => 'https://img/x.jpg',
                    'price' => '100', 'priceMin' => '100', 'priceDiscountRate' => 50, 'commissionRate' => '0.1', 'ratingStar' => '4.9', 'sales' => 900,
                ]], 'pageInfo' => ['hasNextPage' => false]]]]);
            }
            if (str_contains($request->url(), 'wa.test')) {
                return $waFails ? Http::response(['message' => 'instance disconnected'], 500) : Http::response(['messageId' => 'M1']);
            }
            return Http::response([], 404);
        });
    }

    protected function prepareOffer(array $groupOverrides = []): array
    {
        [$account, $group] = $this->readyAccount($groupOverrides);
        $this->fake();
        app(CatalogCollector::class)->collect('shopee');
        app(OfferMatcher::class)->matchPending();
        return [$account, $group, AccountOffer::withoutGlobalScopes()->first()];
    }

    public function test_send_is_logged_with_offer_context_and_secrets_masked(): void
    {
        [$account, $group, $offer] = $this->prepareOffer();
        app(OfferSender::class)->send($offer, true);

        $log = IntegrationLog::where('service', 'whatsapp')->where('action', 'send_image')->first();
        $this->assertNotNull($log);
        $this->assertSame('success', $log->status);
        $this->assertSame($account->id, $log->account_id);
        $this->assertSame($offer->id, $log->context['account_offer_id']);
        $this->assertSame($group->id, $log->context['group_id']);
        $this->assertStringContainsString('https://s.shopee.com.br/CLI', $log->request);

        // nenhum log guarda o token nem o secret da Shopee
        foreach (IntegrationLog::all() as $l) {
            $this->assertStringNotContainsString('SUPERTOKEN123', (string) $l->request . $l->response . $l->endpoint);
            $this->assertStringNotContainsString('cli-secret', (string) $l->request . $l->response);
        }

        $events = OfferEvent::withoutGlobalScopes()->where('account_offer_id', $offer->id)->orderBy('id')->pluck('event')->all();
        $this->assertSame(['created', 'approved', 'link', 'sent'], $events);
        $this->assertStringContainsString('Fone Gamer', $offer->fresh()->caption_sent);
    }

    public function test_failed_send_is_logged_and_in_timeline(): void
    {
        [, , $offer] = $this->prepareOffer();
        $this->fake(waFails: true);
        $this->assertFalse(app(OfferSender::class)->send($offer, true));

        $log = IntegrationLog::where('service', 'whatsapp')->where('status', 'error')->first();
        $this->assertSame(500, $log->http_status);
        $this->assertStringContainsString('instance disconnected', $log->error);
        $this->assertSame('failed', OfferEvent::withoutGlobalScopes()->where('account_offer_id', $offer->id)->latest('id')->value('event'));
    }

    public function test_collect_run_is_recorded(): void
    {
        $this->fake();
        app(CatalogCollector::class)->collect('shopee');
        $run = CollectRun::first();
        $this->assertSame('ok', $run->status);
        $this->assertSame(1, $run->seen);
        $this->assertSame(1, $run->new_offers);
        $this->assertNotNull($run->finished_at);
    }

    public function test_click_tracking_counts_humans_not_bots(): void
    {
        [$account, $group, $offer] = $this->prepareOffer(['track_clicks' => true]);
        app(OfferSender::class)->send($offer, true);

        $link = TrackedLink::withoutGlobalScopes()->first();
        $this->assertNotNull($link);
        $this->assertStringContainsString('/r/' . $link->code, $offer->fresh()->caption_sent);
        $this->assertSame('https://s.shopee.com.br/CLI', $link->target_url);

        $this->get('/r/' . $link->code, ['User-Agent' => 'WhatsApp/2.23.20.0'])->assertRedirect('https://s.shopee.com.br/CLI');
        $this->get('/r/' . $link->code, ['User-Agent' => 'Mozilla/5.0 (iPhone) Safari'])->assertRedirect('https://s.shopee.com.br/CLI');
        $this->get('/r/' . $link->code, ['User-Agent' => 'Mozilla/5.0 (iPhone) Safari'])->assertRedirect();

        $this->assertSame(1, $link->fresh()->clicks); // 1 pessoa real; robô e repetição não contam
        $this->assertSame(3, LinkClick::withoutGlobalScopes()->count());
        $this->get('/r/naoexiste')->assertNotFound();
    }

    public function test_shopee_conversions_import_maps_group(): void
    {
        [$account, $group] = $this->readyAccount();
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['*' => Http::response(['data' => ['conversionReport' => [
            'nodes' => [[
                'conversionId' => 'C1', 'purchaseTime' => now()->subDay()->timestamp, 'utmContent' => 'g' . $group->id, 'totalCommission' => '12.5',
                'orders' => [['orderId' => 'O1', 'orderStatus' => 'COMPLETED', 'items' => [['itemName' => 'Fone', 'itemPrice' => '100', 'qty' => 2, 'actualAmount' => '190', 'itemTotalCommission' => '12.5']]]],
            ]],
            'pageInfo' => ['hasNextPage' => false],
        ]]])]);

        $r = app(ConversionImporter::class)->importShopee($account);
        $this->assertNull($r['error']);
        $c = Conversion::withoutGlobalScopes()->first();
        $this->assertSame($group->id, $c->group_id);
        $this->assertSame('190.00', $c->amount);
        $this->assertSame('12.50', $c->commission);
        $this->assertSame(2, $c->items);

        app(ConversionImporter::class)->importShopee($account); // reimportar não duplica
        $this->assertSame(1, Conversion::withoutGlobalScopes()->count());
    }

    public function test_platform_alerts_detect_whatsapp_and_ml_problems(): void
    {
        [$a] = $this->readyAccount();
        [$b] = $this->readyAccount();
        foreach (range(1, 6) as $i) {
            IntegrationLogger::write(['service' => 'whatsapp', 'action' => 'send_image', 'status' => 'error', 'account_id' => $a->id, 'error' => 'x']);
            IntegrationLogger::write(['service' => 'ml', 'action' => 'generate_link', 'status' => 'error', 'account_id' => $i % 2 ? $a->id : $b->id, 'error' => 'y']);
        }
        $keys = array_column(app(PlatformAlerts::class)->detect(), 'key');
        $this->assertContains('whatsapp-errors', $keys);
        $this->assertContains('ml-link-errors', $keys);

        $this->assertNotEmpty(app(PlatformAlerts::class)->run());
        $this->assertSame([], app(PlatformAlerts::class)->run()); // não repete em seguida
    }

    public function test_admin_configures_whatsapp_api_in_panel(): void
    {
        $admin = User::where('is_super_admin', true)->first();
        $routes = [];
        foreach (array_keys(WhatsappApiConfig::ROUTES) as $r) {
            $routes[$r] = ['method' => 'POST', 'path' => "/v2/{$r}/{instance}"];
        }
        $this->actingAs($admin)->put(route('admin.whatsapp-api.update'), [
            'base_url' => 'https://minha-api.test',
            'token' => 'NOVOTOKEN',
            'auth_location' => 'query',
            'auth_query_param' => 'apikey',
            'timeout' => 20,
            'routes' => $routes,
            'fields' => ['chat_id' => 'number', 'text' => 'message', 'image_url' => 'media', 'caption' => 'caption', 'res_message_id' => 'key.id'],
            'connected_values' => 'open, online',
            'notify_chat_format' => '{phone}',
        ])->assertRedirect()->assertSessionHas('success');

        WhatsappApiConfig::flush();
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['minha-api.test/*' => Http::response(['key' => ['id' => 'ABC']])]);

        $id = app(HttpWhatsappGateway::class)->sendText('inst1', '5511999', 'oi');
        $this->assertSame('ABC', $id);
        Http::assertSent(fn ($req) => str_starts_with($req->url(), 'https://minha-api.test/v2/send_text/inst1?apikey=NOVOTOKEN') && $req['number'] === '5511999' && $req['message'] === 'oi');

        // token não aparece no log (nem na URL)
        $this->assertStringNotContainsString('NOVOTOKEN', IntegrationLog::latest('id')->first()->endpoint);
    }

    public function test_client_actions_are_recorded_as_activity(): void
    {
        [$account, , $instance] = $this->readyAccount();
        $this->actingAs($account->owner)->post(route('app.groups.store'), [
            'name' => 'Casa e Cozinha', 'whatsapp_instance_id' => $instance->id, 'external_group_id' => '999@g.us',
            'window_start' => '08:00', 'window_end' => '22:00', 'min_interval_minutes' => 15, 'max_per_day' => 30,
            'min_discount' => 20, 'min_rating' => 4.5, 'min_sales' => 10, 'dedup_days' => 7, 'active' => 1,
        ])->assertRedirect();

        $log = AccountLog::withoutGlobalScopes()->where('account_id', $account->id)->where('context', 'atividade')->first();
        $this->assertStringContainsString('Casa e Cozinha', $log->message);
        $this->assertSame($account->owner_user_id, $log->user_id);
    }

    public function test_client_cannot_read_other_accounts_integration_log(): void
    {
        [$a] = $this->readyAccount();
        [$b] = $this->readyAccount();
        IntegrationLogger::write(['service' => 'whatsapp', 'action' => 'send_text', 'status' => 'success', 'account_id' => $b->id]);
        $log = IntegrationLog::first();
        $this->actingAs($a->owner)->get(route('app.history.integration', $log))->assertNotFound();
        $this->actingAs($b->owner)->get(route('app.history.integration', $log))->assertOk();
    }
}
