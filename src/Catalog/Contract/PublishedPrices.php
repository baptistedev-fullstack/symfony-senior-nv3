<?php

namespace App\Catalog\Contract;

/**
 * Ce que les autres contextes peuvent demander au Catalogue.
 */
interface PublishedPrices
{
    /**
     * @param list<string> $refs
     *
     * @return array<string, PublishedProduct> par référence ; un produit inconnu est absent
     */
    public function of(array $refs): array;
}
