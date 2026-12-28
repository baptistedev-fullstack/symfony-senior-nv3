<?php

namespace App\Ordering\Application;

use App\Ordering\Domain\Order;

interface Orders
{
    /**
     * Verrouille ce panier jusqu'à la fin de la transaction, même sans commande : un panier n'en donne qu'une.
     */
    public function ofCart(string $cartId): ?Order;

    public function byReference(string $reference): ?Order;

    /** Verrouille la commande jusqu'à la fin de la transaction, et la rend à jour. */
    public function getForChange(string $id): ?Order;

    public function add(Order $order): void;

    public function save(Order $order): void;
}
