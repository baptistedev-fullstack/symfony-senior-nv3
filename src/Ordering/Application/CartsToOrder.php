<?php

namespace App\Ordering\Application;

/** Le Panier, vu de la Commande. */
interface CartsToOrder
{
    /** La version et les lignes datent du même instant : sans cela, on commanderait des lignes jamais vues. */
    public function find(string $cartId): ?CartToOrder;
}
