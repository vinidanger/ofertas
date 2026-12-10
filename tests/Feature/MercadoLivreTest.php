<?php

namespace Tests\Feature;

use App\Exceptions\IntegrationException;
use App\Stores\MercadoLivre\MlHttp;
use App\Stores\MercadoLivre\MlLinkGenerator;
use App\Stores\MercadoLivre\MlPageParser;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MercadoLivreTest extends TestCase
{
    public function test_parses_poly_cards(): void
    {
        $html = <<<'HTML'
<div class="poly-card">
  <img class="poly-component__picture" src="https://http2.mlstatic.com/D_Q_NP_123.webp">
  <a class="poly-component__title" href="https://produto.mercadolivre.com.br/MLB-4012345678-fone-bluetooth-_JM?tracking=1">Fone Bluetooth JBL</a>
  <span class="poly-reviews__rating">4.7</span><span class="poly-reviews__total">(2.345)</span>
  <s class="andes-money-amount andes-money-amount--previous"><span class="andes-money-amount__fraction">399</span></s>
  <div class="poly-price__current"><span class="andes-money-amount"><span class="andes-money-amount__fraction">1.249</span><span class="andes-money-amount__cents">90</span></span></div>
</div>
<div class="poly-card">
  <a class="poly-component__title" href="https://www.mercadolivre.com.br/smartwatch/p/MLB19876543">Smartwatch</a>
  <div class="poly-price__current"><span class="andes-money-amount"><span class="andes-money-amount__fraction">199</span></span></div>
</div>
HTML;
        $offers = (new MlPageParser())->parseOfferList($html, 'ml_ofertas_dia');
        $this->assertCount(2, $offers);
        $this->assertSame('MLB4012345678', $offers[0]->externalId);
        $this->assertSame(1249.90, $offers[0]->price);
        $this->assertNull($offers[0]->originalPrice); // "de" 399 < por 1249 → ignorado
        $this->assertSame(4.7, $offers[0]->rating);
        $this->assertSame(2345, $offers[0]->salesCount);
        $this->assertStringNotContainsString('tracking', $offers[0]->url);
        $this->assertSame('MLB19876543', $offers[1]->externalId);
        $this->assertSame(199.0, $offers[1]->price);
    }

    public function test_parses_product_page_json_ld(): void
    {
        $html = '<script type="application/ld+json">{"@context":"https://schema.org","@type":"Product","name":"Air Fryer","image":"https://img/1.jpg","sku":"MLB123456789","offers":{"@type":"Offer","price":229.9,"availability":"https://schema.org/InStock"},"aggregateRating":{"ratingValue":4.8}}</script>';
        $offer = (new MlPageParser())->parseProductPage($html, 'https://produto.mercadolivre.com.br/MLB-123456789-air-fryer-_JM');
        $this->assertSame('MLB123456789', $offer->externalId);
        $this->assertSame(229.9, $offer->price);
        $this->assertTrue($offer->inStock);
    }

    public function test_link_generator_calls_endpoint_and_reads_short_url(): void
    {
        Http::fake([
            'www.mercadolivre.com.br/afiliados/linkbuilder' => Http::response('<html><head><meta name="csrf-token" content="TOKEN123"></head></html>'),
            'www.mercadolivre.com.br/affiliate-program/*' => Http::response([
                'status' => 200,
                'urls' => [[
                    'id' => '2FhLB3V', 'created' => true, 'tag' => 'dll',
                    'short_url' => 'https://meli.la/2FhLB3V',
                    'long_url' => 'https://www.mercadolivre.com.br/social/dll?matt_word=dll&matt_tool=13920605',
                    'origin_url' => 'https://www.mercadolivre.com.br/placa-de-video/p/MLB63690358',
                    'type_url' => 'SOCIAL_PROFILE_ENCRYPTED',
                ]],
                'total_items' => 1, 'total_success' => 1, 'total_error' => 0,
            ]),
        ]);
        $gen = new MlLinkGenerator(new MlHttp('_csrf=cookiecsrf; ssid=1'), 'dll');
        $link = $gen->generate('https://www.mercadolivre.com.br/placa-de-video/p/MLB63690358#reco_item_pos=1&reco_backend=x');
        $this->assertSame('https://meli.la/2FhLB3V', $link);

        Http::assertSent(fn ($req) => str_ends_with($req->url(), '/affiliate-program/api/v2/affiliates/linkbuilder/createLink')
            && $req->method() === 'POST'
            && $req['urls'] === ['https://www.mercadolivre.com.br/placa-de-video/p/MLB63690358']
            && $req['tag'] === 'dll'
            && $req->header('x-csrf-token')[0] === 'TOKEN123'
            && $req->header('Origin')[0] === 'https://www.mercadolivre.com.br'
            && str_contains($req->header('Cookie')[0], 'ssid=1'));
    }

    public function test_csrf_extraction_patterns(): void
    {
        $this->assertSame('abc', MlLinkGenerator::extractCsrf('<meta name="csrf-token" content="abc">'));
        $this->assertSame('xyz-1', MlLinkGenerator::extractCsrf('window.__PRELOADED_STATE__ = {"csrfToken":"xyz-1","x":1}'));
        $this->assertNull(MlLinkGenerator::extractCsrf('<html></html>'));
    }

    public function test_link_generator_reports_item_error(): void
    {
        Http::fake([
            'www.mercadolivre.com.br/afiliados/linkbuilder' => Http::response('<meta name="csrf-token" content="T">'),
            'www.mercadolivre.com.br/affiliate-program/*' => Http::response(['status' => 200, 'urls' => [['created' => false, 'error' => 'invalid_url']], 'total_success' => 0, 'total_error' => 1]),
        ]);
        $this->expectExceptionMessage('invalid_url');
        (new MlLinkGenerator(new MlHttp('ssid=2'), 'dll'))->generate('https://www.mercadolivre.com.br/qualquer');
    }

    public function test_expired_session_is_flagged(): void
    {
        Http::fake([
            'www.mercadolivre.com.br/afiliados/linkbuilder' => Http::response(''),
            'www.mercadolivre.com.br/affiliate-program/*' => Http::response(['message' => 'unauthorized'], 401),
        ]);
        try {
            (new MlLinkGenerator(new MlHttp('_csrf=x; ssid=3'), 'tag'))->generate('https://produto.mercadolivre.com.br/MLB-1-x');
            $this->fail('deveria lançar');
        } catch (IntegrationException $e) {
            $this->assertTrue($e->sessionExpired);
        }
    }

    public function test_suspicious_traffic_page_is_detected(): void
    {
        Http::fake(['*' => Http::response('<html data-assets-prefix="https://http2.mlstatic.com/frontend-assets/suspicious-traffic-frontend/">')]);
        $this->expectException(IntegrationException::class);
        (new MlHttp(''))->getHtml('https://www.mercadolivre.com.br/ofertas');
    }

    public function test_cookie_normalization(): void
    {
        $this->assertSame('a=1; b=2', MlHttp::normalizeCookies("cookie: a=1; b=2"));
        $this->assertSame('a=1; b=2', MlHttp::normalizeCookies('[{"name":"a","value":"1"},{"name":"b","value":"2"}]'));
        $this->assertSame('a=1; b=2', MlHttp::normalizeCookies("a=1\nb=2"));
    }
}
