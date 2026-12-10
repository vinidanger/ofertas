<?php

namespace Tests\Feature;

use App\Models\AccountOffer;
use App\Models\Group;
use App\Models\OfferEvent;
use App\Models\Product;
use App\Models\WhatsappInstance;
use App\Services\Distribution\DispatchScheduler;
use App\Services\Distribution\OfferSender;
use App\Whatsapp\AntibanPolicy;
use App\Whatsapp\SenderPicker;
use App\Whatsapp\WhatsappApiConfig;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class GroupSendersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config([
            'ofertas.whatsapp.driver' => 'custom', 'ofertas.whatsapp.base_url' => 'https://wa.test',
            'ofertas.whatsapp.antiban.quiet_start' => '', 'ofertas.whatsapp.antiban.quiet_end' => '',
            'ofertas.whatsapp.antiban.typing_enabled' => false,
        ]);
        WhatsappApiConfig::flush();
    }

    /** Grupo com 3 admins conectados. */
    protected function setupGroup(string $strategy = 'rotate'): array
    {
        [$account, $group, $first] = $this->readyAccount(['sender_strategy' => $strategy]);
        $first->update(['name' => 'Admin 1', 'external_instance_id' => 'a1', 'connected_at' => now()->subMonth()]);
        $others = collect([2, 3])->map(fn ($n) => WhatsappInstance::withoutGlobalScopes()->create([
            'account_id' => $account->id, 'name' => "Admin {$n}", 'external_instance_id' => "a{$n}", 'status' => 'connected', 'connected_at' => now()->subMonth(),
        ]));
        $group->senders()->sync([$first->id => ['priority' => 1], $others[0]->id => ['priority' => 2], $others[1]->id => ['priority' => 3]]);
        return [$account, $group->fresh(), collect([$first])->merge($others)->values()];
    }

    protected function offer($account, Group $group, string $id = '1'): AccountOffer
    {
        $p = Product::create(['store_id' => 1, 'external_id' => $id, 'title' => "Produto {$id}", 'url' => "https://shopee.com.br/p-i.1.{$id}", 'current_price' => 10]);
        \App\Models\AffiliateLink::withoutGlobalScopes()->create(['account_id' => $account->id, 'product_id' => $p->id, 'sub_id' => 'g' . $group->id, 'url' => "https://s.shopee.com.br/{$id}", 'generated_at' => now()]);
        return AccountOffer::withoutGlobalScopes()->create(['account_id' => $account->id, 'product_id' => $p->id, 'group_id' => $group->id, 'status' => 'approved', 'price' => 10, 'origin' => 'manual']);
    }

    public function test_rotation_uses_the_number_idle_for_longest(): void
    {
        [$account, $group, $admins] = $this->setupGroup('rotate');
        $admins[0]->update(['last_sent_at' => now()->subMinutes(5)]);
        $admins[1]->update(['last_sent_at' => now()->subMinutes(30)]); // há mais tempo sem enviar
        $admins[2]->update(['last_sent_at' => now()->subMinutes(10)]);

        $pick = app(SenderPicker::class)->pick($group);
        $this->assertSame('Admin 2', $pick['instance']->name);
    }

    public function test_priority_skips_numbers_that_cannot_send_and_explains_why(): void
    {
        [$account, $group, $admins] = $this->setupGroup('priority');
        app(AntibanPolicy::class)->pause($admins[0], 30, 'teste', false);
        $admins[1]->update(['daily_limit_override' => 1]);
        $o = $this->offer($account, $group, 'x');
        \App\Models\Dispatch::withoutGlobalScopes()->create(['account_id' => $account->id, 'account_offer_id' => $o->id, 'group_id' => $group->id, 'whatsapp_instance_id' => $admins[1]->id, 'product_id' => $o->product_id, 'status' => 'sent', 'sent_at' => now()]);

        $pick = app(SenderPicker::class)->pick($group->fresh());
        $this->assertSame('Admin 3', $pick['instance']->name);
        $this->assertStringContainsString('Pausado', $pick['reasons']['Admin 1']);
        $this->assertStringContainsString('Limite diário', $pick['reasons']['Admin 2']);
    }

    public function test_scheduler_assigns_number_and_spreads_load(): void
    {
        [$account, $group, $admins] = $this->setupGroup('rotate');
        Queue::fake();
        $this->offer($account, $group, '1');
        $this->offer($account, $group, '2');

        $this->assertSame(1, app(DispatchScheduler::class)->run());
        $first = AccountOffer::withoutGlobalScopes()->where('status', 'queued')->first();
        $this->assertNotNull($first->whatsapp_instance_id);
        $this->assertStringContainsString('vai pelo número', OfferEvent::withoutGlobalScopes()->where('account_offer_id', $first->id)->latest('id')->value('message'));

        // simula o envio feito e libera o intervalo do grupo
        $first->update(['status' => 'sent']);
        WhatsappInstance::withoutGlobalScopes()->whereKey($first->whatsapp_instance_id)->update(['last_sent_at' => now()]);
        Group::withoutGlobalScopes()->whereKey($group->id)->update(['next_send_at' => null]);
        $this->assertSame(1, app(DispatchScheduler::class)->run());
        $second = AccountOffer::withoutGlobalScopes()->where('status', 'queued')->first();
        $this->assertNotSame($first->whatsapp_instance_id, $second->whatsapp_instance_id); // outro número
    }

    public function test_nothing_queued_when_no_number_can_send(): void
    {
        [$account, $group, $admins] = $this->setupGroup();
        foreach ($admins as $a) {
            app(AntibanPolicy::class)->pause($a, 30, 'teste', false);
        }
        Queue::fake();
        $this->offer($account, $group);
        $this->assertSame(0, app(DispatchScheduler::class)->run());
    }

    public function test_send_falls_back_to_another_number_when_one_fails(): void
    {
        [$account, $group, $admins] = $this->setupGroup('priority');
        $offer = $this->offer($account, $group);
        $offer->update(['status' => 'queued', 'whatsapp_instance_id' => $admins[0]->id]);
        Http::fake([
            'wa.test/instance/a1/*' => Http::response(['message' => 'not a participant'], 500),
            'wa.test/instance/*' => Http::response(['messageId' => 'OK2']),
        ]);

        $this->assertNotFalse(app(OfferSender::class)->send($offer->fresh(), true));
        $offer->refresh();
        $this->assertSame('sent', $offer->status);
        $this->assertSame($admins[1]->id, $offer->whatsapp_instance_id);
        $this->assertSame(1, $admins[0]->fresh()->consecutive_failures);
        $this->assertTrue(OfferEvent::withoutGlobalScopes()->where('account_offer_id', $offer->id)->where('message', 'like', '%Tentando pelo número Admin 2%')->exists());
    }

    public function test_form_saves_senders_in_order_and_main_number(): void
    {
        [$account, $group, $admins] = $this->setupGroup();
        $this->actingAs($account->owner)->get(route('app.groups.edit', $group))->assertOk()->assertSee('Números que enviam neste grupo')->assertSee('Admin 3');

        $this->actingAs($account->owner)->put(route('app.groups.update', $group), [
            'name' => 'G', 'external_group_id' => 'g@g.us', 'senders' => [$admins[0]->id, $admins[2]->id],
            'sender_priority' => [$admins[0]->id => 2, $admins[2]->id => 1], 'sender_strategy' => 'priority',
            'window_start' => '08:00', 'window_end' => '22:00', 'min_interval_minutes' => 15, 'max_per_day' => 30,
            'min_discount' => 20, 'min_rating' => 4, 'min_sales' => 0, 'dedup_days' => 7, 'active' => 1,
        ])->assertRedirect();

        $group->refresh();
        $this->assertSame('priority', $group->sender_strategy);
        $this->assertSame(['Admin 3', 'Admin 1'], $group->senders()->withoutGlobalScopes()->get()->pluck('name')->all());
        $this->assertSame($admins[2]->id, $group->whatsapp_instance_id);

        $this->actingAs($account->owner)->put(route('app.groups.update', $group), [
            'name' => 'G', 'external_group_id' => 'g@g.us', 'window_start' => '08:00', 'window_end' => '22:00', 'min_interval_minutes' => 15,
            'max_per_day' => 30, 'min_discount' => 20, 'min_rating' => 4, 'min_sales' => 0, 'dedup_days' => 7,
        ])->assertSessionHasErrors('senders');
    }

    public function test_verify_participation_and_test_message_by_each_number(): void
    {
        [$account, $group, $admins] = $this->setupGroup();
        $group->update(['external_group_id' => '1203@g.us']);
        Http::fake([
            'wa.test/instance/a3/groups' => Http::response(['groups' => [['id' => 'outro@g.us', 'name' => 'Outro']]]),
            'wa.test/instance/*/groups' => Http::response(['groups' => [['id' => '1203@g.us', 'name' => 'Ofertas']]]),
            'wa.test/instance/*/send-text' => Http::response(['messageId' => 'T']),
        ]);

        $this->actingAs($account->owner)->post(route('app.groups.verify', $group))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Admin 3: NÃO está no grupo') && str_contains($m, 'Admin 1: está no grupo'));
        $this->assertSame(0, (int) $group->senders()->withoutGlobalScopes()->where('name', 'Admin 3')->first()->pivot->in_group);

        $this->actingAs($account->owner)->post(route('app.groups.test', $group))
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'Admin 1') && str_contains($m, 'Admin 2') && str_contains($m, 'Admin 3'));
        Http::assertSentCount(6); // 3 verificações + 3 testes
    }
}
