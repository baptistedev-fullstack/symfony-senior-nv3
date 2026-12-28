<?php

namespace App\Cart\Contract;

/**
 * Ce que les autres contextes peuvent demander au Panier.
 */
interface QuotedCarts
{
    /** La version et les lignes datent du même instant. */
    public function find(string $cartId): ?QuotedCart;
}
