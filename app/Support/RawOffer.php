<?php

namespace App\Support;

use Carbon\CarbonInterface;

/** Oferta normalizada vinda de qualquer loja. */
class RawOffer
{
    public function __construct(
        public string $storeKey,
        public string $externalId,
        public string $title,
        public string $url,
        public float $price,
        public ?float $originalPrice = null,
        public ?string $imageUrl = null,
        public ?string $category = null,
        public ?float $rating = null,
        public ?int $salesCount = null,
        public ?float $commissionRate = null,
        public bool $inStock = true,
        public string $source = 'catalog',
        public ?CarbonInterface $expiresAt = null,
    ) {
    }

    public function discountPct(): float
    {
        if (!$this->originalPrice || $this->originalPrice <= $this->price) {
            return 0;
        }
        return round((1 - $this->price / $this->originalPrice) * 100, 2);
    }
}
