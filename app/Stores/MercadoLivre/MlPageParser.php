<?php

namespace App\Stores\MercadoLivre;

use App\Support\RawOffer;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Lê cards de ofertas (layout "poly-card") e páginas de produto (JSON-LD) do ML.
 */
class MlPageParser
{
    /** @return RawOffer[] */
    public function parseOfferList(string $html, string $source): array
    {
        $crawler = new Crawler($html);
        $offers = [];

        $crawler->filter('.poly-card, .promotion-item, .andes-card.poly-card')->each(function (Crawler $card) use (&$offers, $source) {
            $link = $card->filter('a.poly-component__title, a.promotion-item__link-container, a[href*="mercadolivre.com.br"]')->first();
            if (!$link->count()) {
                return;
            }
            $url = (string) $link->attr('href');
            $id = self::extractId($url);
            if (!$id) {
                return;
            }
            $title = trim($link->text('')) ?: trim($card->filter('.poly-component__title, .promotion-item__title')->first()->text(''));

            $current = self::money($card, '.poly-price__current .andes-money-amount, .andes-money-amount--cents-superscript');
            $previous = self::money($card, 's.andes-money-amount--previous, .andes-money-amount--previous');
            if (!$current) {
                return;
            }

            $img = $card->filter('img')->first();
            $image = $img->count() ? ($img->attr('data-src') ?: $img->attr('src')) : null;
            if ($image && str_starts_with($image, 'data:')) {
                $image = null;
            }

            $rating = null;
            $ratingNode = $card->filter('.poly-reviews__rating');
            if ($ratingNode->count()) {
                $rating = (float) str_replace(',', '.', trim($ratingNode->text('')));
            }
            $sales = null;
            $totalNode = $card->filter('.poly-reviews__total');
            if ($totalNode->count()) {
                $sales = self::parseCount($totalNode->text(''));
            }

            $offers[$id] = new RawOffer(
                storeKey: 'ml',
                externalId: $id,
                title: $title,
                url: self::cleanUrl($url),
                price: $current,
                originalPrice: $previous && $previous > $current ? $previous : null,
                imageUrl: $image,
                rating: $rating ?: null,
                salesCount: $sales,
                source: $source,
            );
        });

        return array_values($offers);
    }

    /** Página de produto: usa JSON-LD (schema.org Product). */
    public function parseProductPage(string $html, string $url): ?RawOffer
    {
        $crawler = new Crawler($html);
        $product = null;
        $crawler->filter('script[type="application/ld+json"]')->each(function (Crawler $node) use (&$product) {
            $data = json_decode($node->text(''), true);
            foreach ((isset($data['@graph']) ? $data['@graph'] : [$data]) as $item) {
                if (($item['@type'] ?? null) === 'Product') {
                    $product = $item;
                }
            }
        });
        if (!$product) {
            return null;
        }
        $offer = $product['offers'] ?? [];
        if (isset($offer[0])) {
            $offer = $offer[0];
        }
        $price = (float) ($offer['price'] ?? $offer['lowPrice'] ?? 0);
        if ($price <= 0) {
            return null;
        }
        $previous = self::money($crawler, '.ui-pdp-price__original-value .andes-money-amount, s.andes-money-amount--previous');
        $id = self::extractId($url) ?? self::extractId((string) ($product['sku'] ?? '')) ?? (string) ($product['productID'] ?? '');
        if (!$id) {
            return null;
        }
        $image = $product['image'] ?? null;
        if (is_array($image)) {
            $image = $image[0] ?? null;
        }

        return new RawOffer(
            storeKey: 'ml',
            externalId: $id,
            title: (string) ($product['name'] ?? ''),
            url: self::cleanUrl($url),
            price: $price,
            originalPrice: $previous && $previous > $price ? $previous : null,
            imageUrl: $image,
            rating: isset($product['aggregateRating']['ratingValue']) ? (float) $product['aggregateRating']['ratingValue'] : null,
            salesCount: null,
            inStock: !str_contains((string) ($offer['availability'] ?? 'InStock'), 'OutOfStock'),
            source: 'page',
        );
    }

    public static function extractId(string $url): ?string
    {
        if (preg_match('~/p/(MLB\d+)~i', $url, $m)) {
            return strtoupper($m[1]);
        }
        if (preg_match('~(MLB)-?(\d{6,})~i', $url, $m)) {
            return 'MLB' . $m[2];
        }
        return null;
    }

    public static function cleanUrl(string $url): string
    {
        $url = strtok($url, '#') ?: $url;
        // mantém o caminho, remove rastreio
        return strtok($url, '?') ?: $url;
    }

    protected static function money(Crawler $scope, string $selector): ?float
    {
        $node = $scope->filter($selector)->first();
        if (!$node->count()) {
            return null;
        }
        $fraction = $node->filter('.andes-money-amount__fraction')->first();
        if (!$fraction->count()) {
            return null;
        }
        $int = preg_replace('/\D/', '', $fraction->text(''));
        $centsNode = $node->filter('.andes-money-amount__cents')->first();
        $cents = $centsNode->count() ? preg_replace('/\D/', '', $centsNode->text('')) : '00';
        return $int === '' ? null : (float) ($int . '.' . str_pad($cents, 2, '0'));
    }

    protected static function parseCount(string $text): ?int
    {
        // "(1234)" | "+5mil vendidos"
        if (preg_match('/([\d.,]+)\s*mil/i', $text, $m)) {
            return (int) round((float) str_replace(',', '.', $m[1]) * 1000);
        }
        if (preg_match('/(\d[\d.]*)/', $text, $m)) {
            return (int) str_replace('.', '', $m[1]);
        }
        return null;
    }
}
