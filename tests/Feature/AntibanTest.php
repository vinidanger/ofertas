<?php

namespace Tests\Feature;

use App\Exceptions\IntegrationException;
use App\Models\AccountLog;
use App\Models\AccountOffer;
use App\Models\Dispatch;
use App\Models\Group;
use App\Models\MessageTemplate;
use App\Models\Product;
use App\Models\User;
use App\Services\Distribution\DispatchScheduler;
use App\Services\MessageFormatter;
use App\Whatsapp\AntibanPolicy;
use App\Whatsapp\WhatsappApiConfig;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AntibanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config([
            'ofertas.whatsapp.antiban.quiet_start' => '',
            'ofertas.whatsapp.antiban.quiet_end' => '',
        ]);
        WhatsappApiConfig::flush();
    }

    protected function policy(): AntibanPolicy
    {
        return app(AntibanPolicy::class);
    }

    protected function product(string $id = '1'): Product
    {
        return Product::create(['store_id' => 1, 'external_id' => $id, 'title' => "Produto {$id}", 'url' => "https://shopee.com.br/p-i.1.{$id}", 'current_price' => 50]);
    }

    protected function sent($instance, Group $group, Product $product, Carbon $at): void
    {
        $offer = AccountOffer::withoutGlobalScopes()->create(['account_id' => $group->account_id, 'product_id' => $product->id, 'group_id' => $group->id, 'status' => 'sent', 'price' => 10]);
        Dispatch::withoutGlobalScopes()->create(['account_id' => $group->account_id, 'account_offer_id' => $offer->id, 'group_id' => $group->id, 'whatsapp_instance_id' => $instance->id, 'product_id' => $product->id, 'status' => 'sent', 'sent_at' => $at]);
    }

    public function test_warmup_ramps_daily_limit(): void
    {
        [, , $instance] = $this->readyAccount();
        $instance->update(['connected_at' => now()]);
        $this->assertSame(20, $this->policy()->dailyLimit($instance));

        $instance->update(['connected_at' => now()->subDays(13)]); // dia 14 de 14
        $this->assertSame(300, $this->policy()->dailyLimit($instance));

        $instance->update(['connected_at' => now()->subDays(6)]); // dia 7
        $limit = $this->policy()->dailyLimit($instance);
        $this->assertGreaterThan(20, $limit);
        $this->assertLessThan(300, $limit);

        $instance->update(['warmup_enabled' => false]);
        $this->assertSame(300, $this->policy()->dailyLimit($instance));
        $instance->update(['daily_limit_override' => 77]);
        $this->assertSame(77, $this->policy()->dailyLimit($instance));
    }

    public function test_quiet_hours_block_all_sends(): void
    {
        [, $group, $instance] = $this->readyAccount();
        config(['ofertas.whatsapp.antiban.quiet_start' => '22:30', 'ofertas.whatsapp.antiban.quiet_end' => '07:30']);

        $night = Carbon::parse('2026-11-24 23:10');
        $day = Carbon::parse('2026-11-24 10:00');
        $early = Carbon::parse('2026-11-24 06:59');
        $this->assertFalse($this->policy()->check($instance, $group, null, $night)['ok']);
        $this->assertFalse($this->policy()->check($instance, $group, null, $early)['ok']);
        $this->assertTrue($this->policy()->check($instance, $group, null, $day)['ok']);
    }

    public function test_gap_between_messages_of_same_number(): void
    {
        [, $group, $instance] = $this->readyAccount();
        $gap = $this->policy()->reserve($instance);
        $this->assertGreaterThanOrEqual(45, $gap);
        $this->assertLessThanOrEqual(150, $gap);

        $check = $this->policy()->check($instance->fresh(), $group);
        $this->assertFalse($check['ok']);
        $this->assertStringContainsString('intervalo', $check['reason']);
        $this->assertTrue($this->policy()->check($instance->fresh(), $group, null, now()->addSeconds($gap + 1))['ok']);
    }

    public function test_hourly_and_daily_limits(): void
    {
        [, $group, $instance] = $this->readyAccount();
        $instance->update(['connected_at' => now()->subMonth()]);
        config(['ofertas.whatsapp.antiban.max_per_hour' => 3]);
        foreach (range(1, 3) as $i) {
            $this->sent($instance, $group, $this->product((string) $i), now()->subSeconds($i));
        }
        $this->assertStringContainsString('por hora', $this->policy()->check($instance, $group)['reason']);

        config(['ofertas.whatsapp.antiban.max_per_hour' => 100]);
        $instance->update(['daily_limit_override' => 3]);
        $this->assertStringContainsString('diário', $this->policy()->check($instance->fresh(), $group)['reason']);
    }

    public function test_same_product_spaced_between_groups(): void
    {
        [$account, $groupA, $instance] = $this->readyAccount();
        $groupB = Group::withoutGlobalScopes()->create(['account_id' => $account->id, 'whatsapp_instance_id' => $instance->id, 'name' => 'B', 'external_group_id' => 'b@g.us']);
        $p = $this->product('9');
        $this->sent($instance, $groupA, $p, now()->subMinutes(5));

        $this->assertFalse($this->policy()->check($instance, $groupB, $p->id)['ok']);
        $this->assertTrue($this->policy()->check($instance, $groupB, $this->product('10')->id)['ok']);
    }

    public function test_burst_pause_and_resume(): void
    {
        [, $group, $instance] = $this->readyAccount();
        config(['ofertas.whatsapp.antiban.burst_size' => 3]);
        foreach (range(1, 3) as $i) {
            $this->policy()->recordSuccess($instance->fresh());
        }
        $instance->refresh();
        $this->assertTrue($instance->isPaused());
        $this->assertStringContainsString('Pausa programada', $instance->pause_reason);
        $this->assertFalse($this->policy()->check($instance, $group)['ok']);

        $this->policy()->resume($instance);
        $this->assertTrue($this->policy()->check($instance->fresh(), $group)['ok']);
    }

    public function test_failures_and_rate_limit_pause_and_notify(): void
    {
        [$account, , $instance] = $this->readyAccount();
        foreach (range(1, 2) as $i) {
            $this->policy()->recordFailure($instance->fresh(), new IntegrationException('erro x'));
        }
        $this->assertFalse($instance->fresh()->isPaused());
        $this->policy()->recordFailure($instance->fresh(), new IntegrationException('erro x'));
        $this->assertTrue($instance->fresh()->isPaused());

        $this->policy()->resume($instance);
        $this->policy()->recordFailure($instance->fresh(), new IntegrationException('API de WhatsApp respondeu HTTP 429: slow down'), 429);
        $instance->refresh();
        $this->assertTrue($instance->isPaused());
        $this->assertStringContainsString('429', $instance->pause_reason);
        $this->assertTrue(AccountLog::withoutGlobalScopes()->where('account_id', $account->id)->where('message', 'like', '%pausado%')->exists());
    }

    public function test_scheduler_spaces_groups_on_same_number(): void
    {
        [$account, $groupA, $instance] = $this->readyAccount();
        $groupB = Group::withoutGlobalScopes()->create(['account_id' => $account->id, 'whatsapp_instance_id' => $instance->id, 'name' => 'B', 'external_group_id' => 'b@g.us', 'window_start' => '00:00', 'window_end' => '23:59', 'max_per_day' => 50]);
        foreach ([$groupA, $groupB] as $i => $g) {
            AccountOffer::withoutGlobalScopes()->create(['account_id' => $account->id, 'product_id' => $this->product('p' . $i)->id, 'group_id' => $g->id, 'status' => 'approved', 'price' => 10]);
        }
        Queue::fake();
        $this->assertSame(1, app(DispatchScheduler::class)->run()); // só 1: o número precisa esperar o intervalo
        $this->assertNotNull($instance->fresh()->next_send_at);

        AccountOffer::withoutGlobalScopes()->where('status', 'queued')->update(['status' => 'sent']);
        $this->assertSame(0, app(DispatchScheduler::class)->run());

        $instance->update(['next_send_at' => now()->subSecond()]);
        $this->assertSame(1, app(DispatchScheduler::class)->run());
    }

    public function test_group_template_rotation(): void
    {
        [$account, $group] = $this->readyAccount();
        $t1 = MessageTemplate::withoutGlobalScopes()->create(['account_id' => $account->id, 'name' => 'A', 'body' => 'MODELO A {link}', 'active' => true]);
        $t2 = MessageTemplate::withoutGlobalScopes()->create(['account_id' => $account->id, 'name' => 'B', 'body' => 'MODELO B {link}', 'active' => true]);
        $group->update(['template_ids' => [$t1->id, $t2->id]]);

        $seen = [];
        foreach (range(1, 30) as $i) {
            $seen[app(MessageFormatter::class)->pickTemplate($group->fresh())] = true;
        }
        $this->assertSame(['MODELO A {link}', 'MODELO B {link}'], collect(array_keys($seen))->sort()->values()->all());
    }

    public function test_admin_saves_antiban_rules(): void
    {
        $admin = User::where('is_super_admin', true)->first();
        $rules = AntibanPolicy::presets()['conservador'] + [
            'quiet_start' => '23:00', 'quiet_end' => '07:00', 'typing_chars_per_second' => 20, 'typing_max_seconds' => 6,
            'failure_pause_after' => 4, 'failure_pause_minutes' => 45, 'rate_limit_pause_minutes' => 90,
            'enabled' => 1, 'warmup_enabled' => 1, 'typing_enabled' => 1, 'rotate_templates' => 1,
        ];
        $this->actingAs($admin)->put(route('admin.whatsapp-api.antiban'), $rules)->assertSessionHas('success');
        WhatsappApiConfig::flush();
        $cfg = $this->policy()->config();
        $this->assertSame(15, $cfg['max_per_hour']);
        $this->assertSame('23:00', $cfg['quiet_start']);

        $bad = array_merge($rules, ['gap_min_seconds' => 200, 'gap_max_seconds' => 100]);
        $this->actingAs($admin)->put(route('admin.whatsapp-api.antiban'), $bad)->assertSessionHasErrors('gap_max_seconds');

        // salvar a parte de conexão não apaga o antiban
        $routes = [];
        foreach (array_keys(WhatsappApiConfig::ROUTES) as $r) {
            $routes[$r] = ['method' => 'POST', 'path' => $r === 'send_typing' ? '' : "/{$r}"];
        }
        $this->actingAs($admin)->put(route('admin.whatsapp-api.update'), [
            'base_url' => 'https://api.test', 'auth_location' => 'header', 'timeout' => 30, 'routes' => $routes, 'notify_chat_format' => '{phone}',
        ])->assertSessionHas('success');
        WhatsappApiConfig::flush();
        $this->assertSame(15, $this->policy()->config()['max_per_hour']);
        $this->actingAs($admin)->get(route('admin.whatsapp-api.edit'))->assertOk()->assertSee('Antiban');
    }

    public function test_next_send_status_explains_the_wait(): void
    {
        [$account, $group, $instance] = $this->readyAccount();
        $group->update(['window_start' => '00:00', 'window_end' => '23:59', 'max_per_day' => 50, 'min_interval_minutes' => 15]);
        \Illuminate\Support\Facades\Cache::forever('scheduler:heartbeat', now()->toDateTimeString());
        $s = app(DispatchScheduler::class);

        $this->assertSame('idle', $s->status($group->fresh())['state']); // sem ofertas aprovadas

        AccountOffer::withoutGlobalScopes()->create(['account_id' => $account->id, 'product_id' => $this->product('x')->id, 'group_id' => $group->id, 'status' => 'approved', 'price' => 10]);
        $this->assertSame('ready', $s->status($group->fresh())['state']);

        $group->update(['next_send_at' => now()->addMinutes(9)]);
        $st = $s->status($group->fresh());
        $this->assertSame('waiting', $st['state']);
        $this->assertSame('Intervalo do grupo', $st['label']);
        $this->assertTrue($st['at']->isFuture());

        // diminuir o intervalo antecipa o envio já marcado (15 → 8 min: 7 min antes)
        $before = $group->fresh()->next_send_at;
        $group->fresh()->update(['min_interval_minutes' => 8]);
        $this->assertSame(7 * 60, (int) $group->fresh()->next_send_at->diffInSeconds($before));

        $group->update(['next_send_at' => null]);
        $instance->update(['next_send_at' => now()->addSeconds(90)]);
        $st = $s->status($group->fresh());
        $this->assertSame('Número aguardando o antiban', $st['label']);
        $this->assertNotNull($st['at']);

        \Illuminate\Support\Facades\Cache::forget('scheduler:heartbeat');
        $this->assertSame('Agendador parado', $s->status($group->fresh())['label']);

        \Illuminate\Support\Facades\Cache::forever('scheduler:heartbeat', now()->toDateTimeString());
        $this->actingAs($account->owner)->get(route('app.groups.index'))->assertOk()->assertSee('Próximo envio')->assertSee('data-countdown', false);
    }

    public function test_group_interval_is_randomized_above_the_minimum(): void
    {
        config(['ofertas.whatsapp.antiban.group_interval_jitter_pct' => 60, 'ofertas.whatsapp.antiban.group_interval_floor' => 5]);
        WhatsappApiConfig::flush();
        $this->assertSame([480, 768], $this->policy()->groupIntervalRange(8));
        $seen = [];
        for ($i = 0; $i < 40; $i++) {
            $s = $this->policy()->groupInterval(8);
            $this->assertGreaterThanOrEqual(480, $s); // nunca abaixo do mínimo do grupo
            $this->assertLessThanOrEqual(768, $s);
            $seen[$s] = true;
        }
        $this->assertGreaterThan(5, count($seen)); // varia de verdade

        // o agendador usa a faixa sorteada
        [$account, $group] = $this->readyAccount();
        $group->update(['window_start' => '00:00', 'window_end' => '23:59', 'max_per_day' => 50, 'min_interval_minutes' => 8]);
        AccountOffer::withoutGlobalScopes()->create(['account_id' => $account->id, 'product_id' => $this->product('j')->id, 'group_id' => $group->id, 'status' => 'approved', 'price' => 10]);
        Queue::fake();
        app(DispatchScheduler::class)->run();
        $wait = now()->diffInSeconds($group->fresh()->next_send_at);
        $this->assertGreaterThanOrEqual(479, $wait);
        $this->assertLessThanOrEqual(768 + 51, $wait);
    }

    public function test_client_sees_status_and_can_resume(): void
    {
        [$account, , $instance] = $this->readyAccount();
        $this->policy()->pause($instance, 30, 'teste de pausa', false);
        $this->actingAs($account->owner)->get(route('app.whatsapp.index'))->assertOk()->assertSee('Pausado até')->assertSee('teste de pausa');
        $this->actingAs($account->owner)->post(route('app.whatsapp.resume', $instance))->assertSessionHas('success');
        $this->assertFalse($instance->fresh()->isPaused());
    }

    public function test_auto_rotation_uses_platform_templates_without_repeating(): void
    {
        [, $group] = $this->readyAccount();
        $this->assertGreaterThanOrEqual(7, MessageTemplate::withoutGlobalScopes()->whereNull('account_id')->count());

        $formatter = app(MessageFormatter::class);
        $seen = [];
        $previous = null;
        foreach (range(1, 40) as $i) {
            $body = $formatter->pickTemplate($group->fresh());
            $this->assertNotSame($previous, $body, 'repetiu o mesmo modelo em seguida');
            $previous = $body;
            $seen[$body] = true;
        }
        $this->assertGreaterThanOrEqual(5, count($seen)); // alterna de verdade entre vários modelos

        config(['ofertas.whatsapp.antiban.rotate_templates' => false]);
        $this->assertSame(MessageTemplate::DEFAULT_BODY, $formatter->pickTemplate($group->fresh()));
    }
}
