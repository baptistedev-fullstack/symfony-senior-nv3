<?php

namespace App\Cart\Contract;

/**
 * Ce que les autres contextes peuvent demander au Panier.
 */
interface QuotedCarts
{
    public function find(string $cartId): ?QuotedCart;
}
