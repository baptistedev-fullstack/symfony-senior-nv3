<?php

namespace App\Cart\Domain;

use App\Shared\Money;

/**
 * Ce que le Panier sait d'un produit du Catalogue : assez pour le chiffrer.
 */
final readonly class Offer
{
    public function __construct(
        public string $ref,
        public string $name,
        public Money $price,
    ) {
        if ('' === $ref || '' === $name || $price->cents < 1) {
            throw new \InvalidArgumentException('Une offre a une référence, un nom et un prix.');
        }
    }
}
