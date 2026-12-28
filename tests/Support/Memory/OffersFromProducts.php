<?php

namespace App\Tests\Support\Memory;

use App\Cart\Application\Offers;
use App\Cart\Domain\Offer;
use App\Catalog\Application\Products;

/** Relie le Panier au Catalogue, le temps d'un test. */
final readonly class OffersFromProducts implements Offers
{
    public function __construct(private Products $products)
    {
    }

    public function of(array $refs): array
    {
        $offers = [];
        foreach ($refs as $ref) {
            $product = $this->products->find($ref);
            if (null !== $product) {
                $offers[$ref] = new Offer($ref, $product->name, $product->price);
            }
        }

        return $offers;
    }
}
