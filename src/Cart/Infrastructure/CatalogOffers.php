<?php

namespace App\Cart\Infrastructure;

use App\Cart\Application\Offers;
use App\Cart\Domain\Offer;
use App\Catalog\Contract\PublishedPrices;
use App\Catalog\Contract\PublishedProduct;
use App\Shared\Money;

/**
 * Traduit un produit publié par le Catalogue dans les mots du Panier.
 */
final readonly class CatalogOffers implements Offers
{
    public function __construct(private PublishedPrices $prices)
    {
    }

    public function of(array $refs): array
    {
        return array_map(
            static fn (PublishedProduct $product): Offer => new Offer($product->ref, $product->name, Money::ofCents($product->cents)),
            $this->prices->of($refs),
        );
    }
}
