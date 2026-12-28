<?php

namespace App\Ordering\Application;

/** Le Panier, vu de la Commande. */
interface CartsToOrder
{
    public function find(string $cartId): ?CartToOrder;
}
