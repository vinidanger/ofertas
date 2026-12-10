<?php

namespace App\Contracts;

use App\Models\Product;
use App\Models\StoreConnection;
use App\Support\RawOffer;

/**
 * Contrato único para todas as lojas. O resto do sistema só conversa com isto.
 */
interface StoreProvider
{
    /** 'shopee' | 'ml' */
    public function key(): string;

    /** Coleta global de ofertas (credenciais da plataforma). @return iterable<RawOffer> */
    public function collect(): iterable;

    /** Gera link de afiliado com a conta DO CLIENTE. */
    public function affiliateLink(StoreConnection $connection, Product $product, string $subId = ''): string;

    /** Reconsulta preço/estoque atual do produto. */
    public function refresh(Product $product): ?RawOffer;

    /** Lê um produto a partir de uma URL qualquer da loja (oferta manual / watchlist). */
    public function resolveUrl(string $url): ?RawOffer;

    /** A URL pertence a esta loja? */
    public function supportsUrl(string $url): bool;

    /** Testa a conexão do cliente gerando um link real. Lança exceção se falhar. */
    public function testConnection(StoreConnection $connection): string;
}
