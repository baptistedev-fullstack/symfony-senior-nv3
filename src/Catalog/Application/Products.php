<?php

namespace App\Catalog\Application;

use App\Catalog\Domain\Product;

interface Products
{
    /**
     * @return list<Product> par nom, dans l'ordre du français
     */
    public function all(): array;

    public function find(string $ref): ?Product;

    /** Verrouille le produit jusqu'à la fin de la transaction, et le rend à jour. */
    public function getForChange(string $ref): ?Product;

    public function add(Product $product): void;

    public function save(Product $product): void;
}
