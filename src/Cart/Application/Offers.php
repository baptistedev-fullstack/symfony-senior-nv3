<?php

namespace App\Cart\Application;

use App\Cart\Domain\Offer;

/** Le Catalogue, vu du Panier. */
interface Offers
{
    /**
     * @param list<string> $refs
     *
     * @return array<string, Offer> par référence ; un produit inconnu est absent
     */
    public function of(array $refs): array;
}
