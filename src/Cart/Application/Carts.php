<?php

namespace App\Cart\Application;

use App\Cart\Domain\Cart;

interface Carts
{
    public function find(string $id): ?Cart;

    /** Crée le panier s'il manque, et le verrouille jusqu'à la fin de la transaction. */
    public function getForChange(string $id): Cart;

    public function save(Cart $cart): void;
}
