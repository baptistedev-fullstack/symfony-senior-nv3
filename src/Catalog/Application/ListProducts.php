<?php

namespace App\Catalog\Application;

use App\Catalog\Domain\Product;

final readonly class ListProducts
{
    public function __construct(private Products $products)
    {
    }

    /**
     * @return list<Product>
     */
    public function __invoke(): array
    {
        return $this->products->all();
    }
}
