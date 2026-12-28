<?php

namespace App\Cart\Domain;

use App\Cart\Domain\Refusal\InvalidQuantity;

/**
 * Le nombre d'exemplaires d'un produit dans un panier.
 */
final readonly class Quantity
{
    private const MAX = 10;

    private function __construct(public int $value)
    {
    }

    public static function of(int $value): self
    {
        if ($value < 1 || $value > self::MAX) {
            throw new InvalidQuantity();
        }

        return new self($value);
    }
}
