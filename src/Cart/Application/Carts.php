<?php

namespace App\Cart\Application;

use App\Cart\Domain\Cart;

interface Carts
{
    /** La version et les lignes datent du même instant : la commande se fie à la version pour juger les lignes. */
    public function find(string $id): ?Cart;

    /** Crée le panier s'il manque, le verrouille jusqu'à la fin de la transaction, et le rend à jour. */
    public function getForChange(string $id): Cart;

    public function save(Cart $cart): void;
}
