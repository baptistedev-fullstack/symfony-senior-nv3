<?php

namespace App\Ordering\Contract;

/** Publié : les articles de cette commande sont à remettre en stock. */
final readonly class OrderCancelled
{
    public function __construct(public string $orderId)
    {
    }
}
