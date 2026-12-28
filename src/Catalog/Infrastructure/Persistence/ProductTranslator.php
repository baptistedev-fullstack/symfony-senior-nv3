<?php

namespace App\Catalog\Infrastructure\Persistence;

use App\Catalog\Domain\Product;
use App\Shared\Money;

final readonly class ProductTranslator
{
    public function toDomain(ProductRecord $record): Product
    {
        return Product::restore($record->ref, $record->name, Money::ofCents($record->cents));
    }

    public function copy(Product $product, ProductRecord $record): void
    {
        $record->ref = $product->ref;
        $record->name = $product->name;
        $record->cents = $product->price->cents;
    }
}
