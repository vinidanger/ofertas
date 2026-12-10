<?php

namespace Tests\Unit;

use App\Models\MessageTemplate;
use App\Models\Product;
use App\Models\Store;
use App\Services\MessageFormatter;
use PHPUnit\Framework\TestCase;

class MessageFormatterTest extends TestCase
{
    protected function product(array $attrs = []): Product
    {
        $p = new Product(array_merge(['title' => 'Air Fryer 4L', 'rating' => 4.8, 'sales_count' => 5300, 'current_price' => 229.9], $attrs));
        $p->setRelation('store', new Store(['name' => 'Shopee', 'key' => 'shopee']));
        return $p;
    }

    public function test_default_template(): void
    {
        $f = new MessageFormatter();
        $text = $f->render(MessageTemplate::DEFAULT_BODY, $this->product(), 229.9, 399.9, 42.5, 'https://s.shopee.com.br/x');
        $this->assertStringContainsString('*Air Fryer 4L*', $text);
        $this->assertStringContainsString('De: ~R$ 399,90~ ❌', $text);
        $this->assertStringContainsString('Por: *R$ 229,90*', $text);
        $this->assertStringContainsString('📉 *43% OFF*', $text);
        $this->assertStringContainsString('Você economiza *R$ 170,00*', $text);
        $this->assertStringContainsString('⭐ 4,8 | +5,3 mil vendidos', $f->render('{nota_linha}', $this->product(), 1, null, 0, 'L'));
        $this->assertStringContainsString('https://s.shopee.com.br/x', $text);
    }

    public function test_hides_empty_lines_when_no_discount_or_rating(): void
    {
        $text = (new MessageFormatter())->render(MessageTemplate::DEFAULT_BODY, $this->product(['rating' => null, 'sales_count' => null]), 50, null, 0, 'L');
        $this->assertStringNotContainsString('De: ~', $text);
        $this->assertStringNotContainsString('OFF', $text);
        $this->assertStringNotContainsString('⭐', $text);
        $this->assertStringNotContainsString('(-', $text);
        $this->assertStringNotContainsString("\n\n\n", $text);
    }

    public function test_unknown_placeholder_never_leaks(): void
    {
        $text = (new MessageFormatter())->render("*R$ {preco}*\n{campo_que_nao_existe}{link}", $this->product(), 10, null, 0, 'L');
        $this->assertStringNotContainsString('{', $text);
        $this->assertStringContainsString('L', $text);
    }

    public function test_saving_and_store_preposition(): void
    {
        $f = new MessageFormatter();
        $text = $f->render('{economia_linha}Economize R$ {economia} {na_loja}', $this->product(), 94.9, 265.0, 64, 'L');
        $this->assertStringContainsString('💰 Você economiza *R$ 170,10*', $text);
        $this->assertStringContainsString('Economize R$ 170,10 na Shopee', $text);

        $ml = $this->product();
        $ml->setRelation('store', new Store(['name' => 'Mercado Livre', 'key' => 'ml']));
        $this->assertSame('no Mercado Livre', $f->render('{na_loja}', $ml, 10, null, 0, 'L'));
        $this->assertSame('', $f->render('{economia_linha}', $ml, 10, null, 0, 'L')); // sem preço antigo, some
    }
}
