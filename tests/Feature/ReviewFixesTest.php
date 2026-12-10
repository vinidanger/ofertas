<?php

namespace Tests\Feature;

use App\Models\AccountOffer;
use App\Models\CollectRun;
use App\Models\PlatformSetting;
use App\Models\Product;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use App\Services\Catalog\CatalogCollector;
use App\Services\Distribution\OfferMatcher;
use App\Services\PlatformAlerts;
use App\Stores\MercadoLivre\MercadoLivreProvider;
use App\Support\Csv;
use App\Whatsapp\WhatsappApiConfig;
use App\Whatsapp\WzaxGateway;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ReviewFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_csv_neutralizes_formulas(): void
    {
        $this->assertSame("'=HYPERLINK(\"x\")", Csv::cell('=HYPERLINK("x")'));
        $this->assertSame("'+55 11", Csv::cell('+55 11'));
        $this->assertSame("'@SUM(A1)", Csv::cell('@SUM(A1)'));
        $this->assertSame('Air Fryer', Csv::cell('Air Fryer'));
        $this->assertSame('10,50', Csv::cell(10.5));
        $this->assertSame(3, Csv::cell(3));
    }

    public function test_price_change_replaces_queued_offer_instead_of_duplicating(): void
    {
        config(['ofertas.shopee.app_id' => 'a', 'ofertas.shopee.secret' => 'b', 'ofertas.shopee.collect_pages' => 1]);
        [$account, $group] = $this->readyAccount();
        $fake = function (string $price) {
            Http::swap(new \Illuminate\Http\Client\Factory());
            Http::fake(['*' => Http::response(['data' => ['productOfferV2' => ['nodes' => [[
                'itemId' => 9, 'productName' => 'Fone', 'productLink' => 'https://shopee.com.br/product/1/9', 'price' => $price, 'priceMin' => $price,
                'priceDiscountRate' => 40, 'commissionRate' => '0.1', 'ratingStar' => '4.9', 'sales' => 500,
            ]], 'pageInfo' => ['hasNextPage' => false]]]])]);
        };
        $fake('100.00');
        app(CatalogCollector::class)->collect('shopee');
        app(OfferMatcher::class)->matchPending();
        $fake('90.00');
        app(CatalogCollector::class)->collect('shopee');
        app(OfferMatcher::class)->matchPending();

        $rows = AccountOffer::withoutGlobalScopes()->where('group_id', $group->id)->orderBy('id')->get();
        $this->assertCount(2, $rows);
        $this->assertSame('expired', $rows[0]->status);
        $this->assertSame('approved', $rows[1]->status);
        $this->assertSame('90.00', $rows[1]->price);
    }

    public function test_unconfigured_or_blocked_collections_are_skipped_without_alerts(): void
    {
        config(['ofertas.shopee.app_id' => null, 'ofertas.shopee.secret' => null]);
        $r = app(CatalogCollector::class)->collect('shopee');
        $this->assertArrayHasKey('skipped', $r);
        $r = app(CatalogCollector::class)->collect('ml');
        $this->assertStringContainsString('Coleta automática do Mercado Livre desligada', $r['skipped']);
        $this->assertSame(0, CollectRun::count());
        $this->assertSame([], array_filter(app(PlatformAlerts::class)->detect(), fn ($a) => str_starts_with($a['key'], 'collect')));

        $this->artisan('catalog:collect ml --sync')->expectsOutputToContain('pulada')->assertSuccessful();
    }

    public function test_ml_price_check_does_not_hit_blocked_page(): void
    {
        Http::fake();
        $p = Product::create(['store_id' => 2, 'external_id' => 'MLB1', 'title' => 'X', 'url' => 'https://www.mercadolivre.com.br/p/MLB1', 'current_price' => 10]);
        $this->assertNull(app(MercadoLivreProvider::class)->refresh($p));
        Http::assertNothingSent();
    }

    public function test_password_reset_flow(): void
    {
        Notification::fake();
        [$account] = $this->readyAccount();
        $user = $account->owner;

        $this->get(route('login'))->assertSee('Esqueci minha senha');
        $this->post(route('password.email'), ['email' => 'naoexiste@x.com'])->assertSessionHas('success');
        $this->post(route('password.email'), ['email' => strtoupper($user->email)])->assertSessionHas('success');

        $token = null;
        Notification::assertSentTo($user, ResetPasswordNotification::class, function ($n) use (&$token) {
            $token = $n->token;
            return true;
        });
        $this->get(route('password.reset', ['token' => $token, 'email' => $user->email]))->assertOk()->assertSee('Criar nova senha');
        $this->post(route('password.update'), ['token' => $token, 'email' => $user->email, 'password' => 'novaSenha123', 'password_confirmation' => 'novaSenha123'])
            ->assertRedirect(route('login'));
        $this->post(route('login'), ['email' => $user->email, 'password' => 'novaSenha123'])->assertRedirect(route('app.dashboard'));

        auth()->logout();
        $this->post(route('password.update'), ['token' => 'falso', 'email' => $user->email, 'password' => 'outraSenha12', 'password_confirmation' => 'outraSenha12'])
            ->assertSessionHas('error');
    }

    public function test_smtp_from_panel_is_applied(): void
    {
        PlatformSetting::setValue('mail_host', 'smtp.teste.com');
        PlatformSetting::setValue('mail_password', 'segredo');
        (new \App\Providers\AppServiceProvider(app()))->boot();
        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('smtp.teste.com', config('mail.mailers.smtp.host'));
        $this->assertSame('segredo', config('mail.mailers.smtp.password'));
        $this->assertNotSame('segredo', PlatformSetting::where('key', 'mail_password')->value('value'));
    }

    public function test_wzax_webhook_sync_for_existing_numbers(): void
    {
        PlatformSetting::setValue('wzax_token', 'T');
        WhatsappApiConfig::flush();
        [, , $instance] = $this->readyAccount();
        $instance->update(['external_instance_id' => 'abcdef123456']);

        config(['app.url' => 'http://127.0.0.1:8099']);
        \Illuminate\Support\Facades\URL::forceRootUrl('http://127.0.0.1:8099');
        $this->assertNotNull(app(WzaxGateway::class)->syncWebhooks()['skipped']); // sem HTTPS não configura

        \Illuminate\Support\Facades\URL::forceRootUrl('https://ofertasml.arcn.com.br');
        \Illuminate\Support\Facades\URL::forceScheme('https');
        Http::fake(['wzax.cloud/*' => Http::response(['data' => []])]);
        $r = app(WzaxGateway::class)->syncWebhooks();
        $this->assertSame(1, $r['updated'], json_encode($r) . ' ' . \App\Models\IntegrationLog::latest('id')->value('error'));
        Http::assertSent(fn ($req) => $req->method() === 'PUT' && str_ends_with($req->url(), '/instances/abcdef123456')
            && str_starts_with($req['webhook_url'], 'https://ofertasml.arcn.com.br/webhooks/wzax/'));
    }

    public function test_group_picker_uses_clean_names(): void
    {
        PlatformSetting::setValue('wzax_token', 'T');
        WhatsappApiConfig::flush();
        Http::fake(['*/groups' => Http::response(['data' => [['jid' => '1@g.us', 'name' => '<img src=x onerror=alert(1)>', 'is_announce' => true]]])]);
        $g = app(WzaxGateway::class)->listGroups('tok123456789');
        $this->assertSame('<img src=x onerror=alert(1)>', $g[0]['name']); // texto puro; a tela monta com textContent
        $this->assertTrue($g[0]['announce']);
        $form = file_get_contents(resource_path('views/app/groups/form.blade.php'));
        $this->assertStringNotContainsString('${g.name}</option>', $form);
        $this->assertStringContainsString('new Option(label, g.id)', $form);
    }
}
