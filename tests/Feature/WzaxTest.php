<?php

namespace Tests\Feature;

use App\Contracts\WhatsappGateway;
use App\Exceptions\IntegrationException;
use App\Models\AccountOffer;
use App\Models\IntegrationLog;
use App\Models\PlatformSetting;
use App\Models\Product;
use App\Models\User;
use App\Models\WhatsappInstance;
use App\Services\Distribution\OfferSender;
use App\Whatsapp\WhatsappApiConfig;
use App\Whatsapp\WzaxGateway;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WzaxTest extends TestCase
{
    use RefreshDatabase;

    protected const INST = 'inst0123456789abcdef';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        PlatformSetting::setValue('wzax_token', 'CONTA-TOKEN-XYZ');
        config(['ofertas.whatsapp.antiban.quiet_start' => '', 'ofertas.whatsapp.antiban.quiet_end' => '', 'ofertas.whatsapp.antiban.typing_enabled' => false]);
        WhatsappApiConfig::flush();
    }

    protected function gw(): WzaxGateway
    {
        return app(WzaxGateway::class);
    }

    protected function jpeg(): string
    {
        $img = imagecreatetruecolor(4, 4);
        ob_start();
        imagewebp($img);
        return ob_get_clean();
    }

    public function test_wzax_is_the_default_driver(): void
    {
        $this->assertSame('wzax', WhatsappApiConfig::driver());
        $this->assertInstanceOf(WzaxGateway::class, app(WhatsappGateway::class));
    }

    public function test_create_instance_uses_account_token_and_starts_connection(): void
    {
        Http::fake([
            'wzax.cloud/api/v1/instances' => Http::response(['data' => ['token' => self::INST, 'name' => 'x', 'status' => 'disconnected', 'phone' => null, 'connected' => false], 'message' => 'Instância criada'], 201),
            'wzax.cloud/api/v1/instances/*/reconnect' => Http::response(['message' => 'Reconexão iniciada.', 'status' => 'connecting']),
        ]);
        $this->assertSame(self::INST, $this->gw()->createInstance('ofertas-1-abc'));

        Http::assertSent(fn ($r) => $r->url() === 'https://wzax.cloud/api/v1/instances' && $r->method() === 'POST'
            && $r->header('Authorization')[0] === 'Bearer CONTA-TOKEN-XYZ' && $r['name'] === 'ofertas-1-abc' && $r['timezone'] === 'America/Sao_Paulo');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/instances/' . self::INST . '/reconnect') && !$r->hasHeader('Authorization'));
    }

    public function test_qr_status_and_groups(): void
    {
        Http::fake([
            '*/qrcode' => Http::response(['qrcode' => 'iVBORw0KGgoAAAA', 'status' => 'qrcode']),
            '*/status' => Http::response(['status' => 'connected', 'phone' => '5511999999999', 'connected' => true]),
            '*/groups' => Http::response(['data' => [
                ['jid' => '120363000000000001@g.us', 'name' => 'Ofertas VIP', 'is_announce' => true, 'participant_count' => 250],
                ['jid' => '120363000000000002@g.us', 'name' => 'Casa', 'is_announce' => false],
            ]]),
        ]);
        $this->assertSame('data:image/png;base64,iVBORw0KGgoAAAA', $this->gw()->getQrCode(self::INST));
        $this->assertSame(['connected' => true, 'status' => 'connected', 'phone' => '5511999999999'], $this->gw()->status(self::INST));
        $groups = $this->gw()->listGroups(self::INST);
        $this->assertSame('120363000000000001@g.us', $groups[0]['id']);
        $this->assertStringContainsString('Ofertas VIP', $groups[0]['name']);
        $this->assertCount(2, $groups);
    }

    public function test_qr_as_pairing_text_is_sent_for_browser_rendering(): void
    {
        $pairing = '2@AbCdEf123==,R2Ab4hxo0fPi34=,Zx9/kL==,9:1';
        Http::fake(['*/qrcode' => Http::response(['qrcode' => $pairing, 'status' => 'qrcode'])]);
        $this->assertSame('qrtext:' . $pairing, $this->gw()->getQrCode(self::INST));

        $this->assertSame('data:image/png;base64,iVBORw0KGgoAAAA', \App\Whatsapp\QrValue::normalize('iVBORw0KGgoAAAA'));
        $this->assertSame('https://x/qr.png', \App\Whatsapp\QrValue::normalize('https://x/qr.png'));
        // formato novo do WhatsApp: link wa.me que é o CONTEÚDO do QR, não uma imagem
        $link = 'https://wa.me/settings/linked_devices#2@AbC==,R2Ab4hxo0fPi34=,9:1';
        $this->assertSame('qrtext:' . $link, \App\Whatsapp\QrValue::normalize($link));
        $this->assertNull(\App\Whatsapp\QrValue::normalize(''));
    }

    public function test_no_qr_when_disconnected_triggers_reconnect(): void
    {
        Http::fake([
            '*/qrcode' => Http::response(['error' => 'No QR code available', 'status' => 'disconnected'], 404),
            '*/reconnect' => Http::response(['message' => 'Reconexão iniciada.', 'status' => 'connecting']),
        ]);
        $this->assertNull($this->gw()->getQrCode(self::INST));
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/reconnect'));
    }

    public function test_expired_qr_with_html_404_checks_status_and_reconnects(): void
    {
        Http::fake([
            '*/qrcode' => Http::response('<html><center><h1>404 Not Found</h1></center><hr><center>nginx</center></html>', 404),
            '*/status' => Http::response(['status' => 'disconnected', 'phone' => null, 'connected' => false]),
            '*/reconnect' => Http::response(['message' => 'Reconexão iniciada.', 'status' => 'connecting']),
        ]);
        $this->assertNull($this->gw()->getQrCode(self::INST));
        $this->assertNull($this->gw()->getQrCode(self::INST)); // 2ª consulta logo em seguida não reconecta de novo
        Http::assertSentCount(5); // qrcode, status, reconnect, qrcode, status
    }

    public function test_send_text_and_image_as_base64(): void
    {
        $webp = $this->jpeg();
        Http::fake([
            'img.test/*' => Http::response($webp, 200, ['Content-Type' => 'image/webp']),
            '*/send/text' => Http::response(['messageId' => 'WAID-T', 'status' => 'sent']),
            '*/send/media' => Http::response(['message_id' => 'WAID-M', 'timestamp' => 1795570861]), // formato real do wZax
        ]);
        $this->assertSame('WAID-T', $this->gw()->sendText(self::INST, '120363@g.us', 'Olá'));
        $this->assertSame('WAID-M', $this->gw()->sendImage(self::INST, '120363@g.us', 'https://img.test/foto.webp', 'Legenda {link}'));

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/send/text') && $r['to'] === '120363@g.us' && $r['message'] === 'Olá');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/send/media') && $r['type'] === 'image' && $r['mimetype'] === 'image/jpeg'
            && $r['caption'] === 'Legenda {link}' && str_starts_with(base64_decode($r['data']), "\xFF\xD8")); // convertido para JPEG
    }

    public function test_image_download_failure_falls_back_to_text(): void
    {
        Http::fake([
            'img.test/*' => Http::response('', 404),
            '*/send/text' => Http::response(['messageId' => 'WAID-T', 'status' => 'sent']),
        ]);
        $this->assertSame('WAID-T', $this->gw()->sendImage(self::INST, 'g@g.us', 'https://img.test/sumiu.jpg', 'texto'));
        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/send/media'));
    }

    public function test_wzax_antiban_429_requeues_offer_and_waits(): void
    {
        [$account, $group, $instance] = $this->readyAccount();
        $instance->update(['external_instance_id' => self::INST]);
        $product = Product::create(['store_id' => 1, 'external_id' => 'z', 'title' => 'Fone', 'url' => 'https://shopee.com.br/z-i.1.2', 'current_price' => 10]);
        \App\Models\AffiliateLink::withoutGlobalScopes()->create(['account_id' => $account->id, 'product_id' => $product->id, 'sub_id' => 'g' . $group->id, 'url' => 'https://s.shopee.com.br/X', 'generated_at' => now()]);
        $offer = AccountOffer::withoutGlobalScopes()->create(['account_id' => $account->id, 'product_id' => $product->id, 'group_id' => $group->id, 'status' => 'queued', 'price' => 10, 'origin' => 'manual']);

        Http::fake(['*/send/text' => Http::response(['error' => 'antiban: limite por minuto atingido (retry after 42s)', 'reason' => 'limite por minuto atingido', 'retry_after' => 42], 429, ['Retry-After' => '42'])]);

        $this->assertFalse(app(OfferSender::class)->send($offer, true));
        $this->assertSame('approved', $offer->fresh()->status);
        $next = $instance->fresh()->next_send_at;
        $this->assertTrue($next->gt(now()->addSeconds(40)));
        $this->assertFalse($instance->fresh()->isPaused()); // espera, não pausa
    }

    public function test_429_exception_carries_retry_after(): void
    {
        Http::fake(['*/send/text' => Http::response(['error' => 'x', 'reason' => 'limite por hora atingido', 'retry_after' => 300], 429)]);
        try {
            $this->gw()->sendText(self::INST, '55119', 'oi');
            $this->fail('deveria lançar');
        } catch (IntegrationException $e) {
            $this->assertSame(300, $e->retryAfter);
            $this->assertSame(429, $e->httpStatus);
            $this->assertStringContainsString('limite por hora', $e->getMessage());
        }
    }

    public function test_instance_token_is_masked_in_logs(): void
    {
        Http::fake(['*/send/text' => Http::response(['messageId' => 'W', 'status' => 'sent'])]);
        $this->gw()->sendText(self::INST, '55119', 'oi');
        $log = IntegrationLog::latest('id')->first();
        $this->assertStringNotContainsString(self::INST, $log->endpoint);
        $this->assertStringContainsString('/instances/inst01***', $log->endpoint);
        $this->assertStringNotContainsString(self::INST, json_encode($log->context));
    }

    public function test_errors_have_clear_messages(): void
    {
        Http::fake(['wzax.cloud/api/v1/instances' => Http::response(['error' => 'API token ausente'], 401)]);
        try {
            $this->gw()->createInstance('x');
            $this->fail();
        } catch (IntegrationException $e) {
            $this->assertStringContainsString('Token da conta wZax inválido', $e->getMessage());
        }
        PlatformSetting::setValue('wzax_token', null);
        WhatsappApiConfig::flush();
        $this->expectExceptionMessage('Token da conta wZax não configurado');
        $this->gw()->createInstance('x');
    }

    public function test_webhook_updates_instance_and_handles_temporary_ban(): void
    {
        [$account, , $instance] = $this->readyAccount();
        $instance->update(['external_instance_id' => self::INST, 'status' => 'qr_pending']);
        $secret = WhatsappApiConfig::wzaxWebhookSecret();

        $this->postJson('/webhooks/wzax/errado', ['event' => 'instance.connected', 'instance_id' => self::INST])->assertNotFound();

        $this->postJson("/webhooks/wzax/{$secret}", ['event' => 'instance.connected', 'instance_id' => self::INST, 'data' => ['phone' => '5541999990000']])->assertOk();
        $instance->refresh();
        $this->assertSame('connected', $instance->status);
        $this->assertSame('5541999990000', $instance->phone);
        $this->assertNotNull($instance->connected_at);

        $this->postJson("/webhooks/wzax/{$secret}", ['event' => 'instance.temporary_ban', 'instance_id' => self::INST, 'data' => ['code' => 101, 'reason' => '101: you sent too many messages', 'expire_seconds' => 3600]])->assertOk();
        $instance->refresh();
        $this->assertTrue($instance->isPaused());
        $this->assertStringContainsString('Bloqueio temporário', $instance->pause_reason);

        $this->postJson("/webhooks/wzax/{$secret}", ['event' => 'instance.logged_out', 'instance_id' => self::INST, 'data' => []])->assertOk();
        $this->assertSame('disconnected', $instance->fresh()->status);
    }

    public function test_admin_configures_wzax_and_switches_driver(): void
    {
        $admin = User::where('is_super_admin', true)->first();
        $this->actingAs($admin)->get(route('admin.whatsapp-api.edit'))->assertOk()->assertSee('wZax')->assertSee('Token da API da sua conta wZax');

        $this->actingAs($admin)->put(route('admin.whatsapp-api.wzax'), [
            'wzax_base_url' => 'https://wzax.cloud', 'wzax_token' => 'NOVO-TOKEN', 'notify_instance' => 'avisos123', 'timeout' => 25, 'webhook_enabled' => 1,
        ])->assertSessionHas('success');
        WhatsappApiConfig::flush();
        $this->assertSame('NOVO-TOKEN', WhatsappApiConfig::wzaxToken());
        $this->assertNotSame('NOVO-TOKEN', PlatformSetting::where('key', 'wzax_token')->value('value')); // criptografado
        $this->assertSame('avisos123', WhatsappApiConfig::value('notify_instance'));

        Http::fake(['wzax.cloud/api/v1/instances' => Http::response(['data' => [['name' => 'A', 'status' => 'connected', 'token' => 't']]])]);
        $this->actingAs($admin)->post(route('admin.whatsapp-api.test'), ['test' => 'account'])
            ->assertSessionHas('wa_test', fn ($t) => $t['ok'] && $t['interpreted']['instancias_na_conta'] === 1);

        $this->actingAs($admin)->put(route('admin.whatsapp-api.driver'), ['driver' => 'custom'])->assertSessionHas('success');
        WhatsappApiConfig::flush();
        $this->assertSame('custom', WhatsappApiConfig::driver());
        $this->assertSame('NOVO-TOKEN', WhatsappApiConfig::wzaxToken()); // não perde o token ao trocar
        $this->actingAs($admin)->put(route('admin.whatsapp-api.driver'), ['driver' => 'wzax']);
        WhatsappApiConfig::flush();
        $this->assertInstanceOf(WzaxGateway::class, app(WhatsappGateway::class));
    }

    public function test_client_creates_number_through_wzax(): void
    {
        $account = $this->makeAccount('ultra');
        Http::fake([
            'wzax.cloud/api/v1/instances' => Http::response(['data' => ['token' => self::INST, 'status' => 'disconnected']], 201),
            '*/reconnect' => Http::response(['status' => 'connecting']),
        ]);
        $this->actingAs($account->owner)->post(route('app.whatsapp.store'), ['name' => 'Ofertas'])->assertRedirect();
        $this->assertSame(self::INST, WhatsappInstance::withoutGlobalScopes()->where('account_id', $account->id)->where('name', 'Ofertas')->value('external_instance_id'));
    }
}
