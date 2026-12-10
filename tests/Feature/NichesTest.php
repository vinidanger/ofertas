<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\Product;
use App\Models\Store;
use App\Services\Distribution\OfferMatcher;
use App\Support\Niches;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NichesTest extends TestCase
{
    use RefreshDatabase;

    /** Títulos reais coletados do ML. */
    public static function titles(): array
    {
        return [
            ['Processador AMD Ryzen 5 5500 3.6GHz 4.2GHz Max Turbo Cache 16MB AM4', ['informatica']],
            ['Combo Teclado e Mouse sem fio Logitech MK235 Layout ABNT2', ['informatica']],
            ['Controle Joystick Sem Fio Sony Playstation 5 Midnight Black Preto', ['gamer']],
            ['Smartphone Motorola Moto G06 - 64GB 4GB RAM + 8GB Ram Boost', ['celulares']], // não é Automotivo
            ['Liquidificador Philco 1200W 3L 12 Velocidades Preto PH900', ['eletrodomesticos']],
            ['Kit 10 Pote De Vidro Marmita Hermético 640ml Freezer Fitness Vitrex', ['cozinha']], // "freezer" não é eletro aqui
            ['Kit 2 Camisetas Gota Pica Pau Bordado Reserva', ['moda']], // plural
            ['Smart TV PRO LG 55\'\' 4K Ultra HD AI 55UN85C', ['tv_audio']],
            ['TP-Link Tapo C500 Câmera de Segurança Wifi 1080P 360° Colorida IP65', ['smart_home']],
            ['Kérastase Sérum Capilar Nutritive 8h Magic Night Serum', ['beleza']],
            ['Lavadora de Alta Pressão Kärcher Compacta 1.500 PSI', ['ferramentas']],
            ['Modulo Taramps 400 Rms Ts-400 Ts400x4 T400 4 Canais', ['automotivo']],
            ['Creatina Soldiers Nutrition em pó Sem sabor x 1kg', ['esporte']],
            ['Cadeira Gamer Reclinável com Apoio de Pés RGB', ['gamer', 'casa_moveis']],
        ];
    }

    /** @dataProvider titles */
    public function test_classifies_real_titles(string $title, array $expected): void
    {
        $this->assertEqualsCanonicalizing($expected, Niches::classify($title), $title);
    }

    protected function product(string $title, float $price = 100, ?float $commission = null): Product
    {
        $p = Product::create(['store_id' => 1, 'external_id' => md5($title), 'title' => $title, 'url' => 'https://shopee.com.br/x-i.1.' . crc32($title), 'current_price' => $price, 'commission_rate' => $commission, 'niches' => Niches::classify($title)]);
        return $p->load('store');
    }

    public function test_group_filters_by_niche_words_price_and_commission(): void
    {
        $this->seed(DatabaseSeeder::class);
        [, $group] = $this->readyAccount(['niches' => ['informatica'], 'min_discount' => 0, 'min_rating' => 0, 'min_sales' => 0]);
        $m = app(OfferMatcher::class);
        $ok = fn (Product $p, float $price = 100) => $m->accepts($group->fresh(), $p, $price, 50);

        $this->assertTrue($ok($this->product('Notebook ASUS VivoBook Go 15 Ryzen 5')));
        $this->assertFalse($ok($this->product('Air Fryer Philco 6,5l')));

        // palavras somam com os nichos
        $group->update(['categories' => ['air fryer']]);
        $this->assertTrue($ok($this->product('Air Fryer Mondial 4L')));

        // preço mínimo e máximo
        $group->update(['categories' => null, 'min_price' => 200, 'max_price' => 3000]);
        $mouse = $this->product('Mouse sem fio Logitech M170');
        $this->assertFalse($ok($mouse, 59.9));
        $this->assertTrue($ok($mouse, 250));
        $this->assertFalse($ok($mouse, 3500));

        // comissão mínima: Shopee informa; ML (sem comissão) não é barrado
        $group->update(['min_price' => null, 'max_price' => null, 'min_commission' => 8]);
        $this->assertFalse($ok($this->product('Monitor Gamer 24 144hz LG', 900, 3.0)));
        $this->assertTrue($ok($this->product('Monitor Samsung 27 polegadas', 900, 10.0)));
        $this->assertTrue($ok($this->product('Monitor AOC 21 polegadas', 500, null)));

        // sem nicho e sem palavra = qualquer produto
        $group->update(['niches' => null, 'min_commission' => null]);
        $this->assertTrue($ok($this->product('Ração Golden para cachorro 15kg')));
    }

    public function test_group_form_saves_niches(): void
    {
        $this->seed(DatabaseSeeder::class);
        [$account, $group, $instance] = $this->readyAccount();
        $this->actingAs($account->owner)->get(route('app.groups.edit', $group))->assertOk()->assertSee('Informática')->assertSee('Gamer');

        $this->actingAs($account->owner)->put(route('app.groups.update', $group), [
            'name' => 'Gamer', 'whatsapp_instance_id' => $instance->id, 'external_group_id' => 'g@g.us',
            'window_start' => '08:00', 'window_end' => '22:00', 'min_interval_minutes' => 15, 'max_per_day' => 30,
            'min_discount' => 20, 'min_rating' => 4, 'min_sales' => 0, 'dedup_days' => 7, 'active' => 1,
            'niches' => ['gamer', 'informatica'], 'min_price' => 100, 'min_commission' => 5,
        ])->assertRedirect();
        $group->refresh();
        $this->assertSame(['gamer', 'informatica'], $group->niches);
        $this->assertSame('100.00', $group->min_price);

        $this->actingAs($account->owner)->put(route('app.groups.update', $group), [
            'name' => 'X', 'whatsapp_instance_id' => $instance->id, 'external_group_id' => 'g@g.us',
            'window_start' => '08:00', 'window_end' => '22:00', 'min_interval_minutes' => 15, 'max_per_day' => 30,
            'min_discount' => 20, 'min_rating' => 4, 'min_sales' => 0, 'dedup_days' => 7, 'niches' => ['inexistente'],
        ])->assertSessionHasErrors('niches.0');
    }
}
