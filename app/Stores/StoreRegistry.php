<?php

namespace App\Stores;

use App\Contracts\StoreProvider;
use App\Stores\MercadoLivre\MercadoLivreProvider;
use App\Stores\Shopee\ShopeeProvider;
use InvalidArgumentException;

/** Lista de lojas suportadas. Nova loja = nova linha aqui. */
class StoreRegistry
{
    protected const PROVIDERS = [
        'shopee' => ShopeeProvider::class,
        'ml' => MercadoLivreProvider::class,
    ];

    public function get(string $key): StoreProvider
    {
        $class = self::PROVIDERS[$key] ?? throw new InvalidArgumentException("Loja desconhecida: {$key}");
        return app($class);
    }

    /** @return StoreProvider[] */
    public function all(): array
    {
        return array_map(fn ($c) => app($c), self::PROVIDERS);
    }

    public function forUrl(string $url): ?StoreProvider
    {
        foreach ($this->all() as $provider) {
            if ($provider->supportsUrl($url)) {
                return $provider;
            }
        }
        return null;
    }

    public function keys(): array
    {
        return array_keys(self::PROVIDERS);
    }
}
