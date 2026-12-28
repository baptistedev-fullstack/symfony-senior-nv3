<?php

namespace App\Stock\Contract;

/** Publié : tous les articles de la commande sont réservés. */
final readonly class StockReserved
{
    public function __construct(public string $orderId)
    {
    }
}
