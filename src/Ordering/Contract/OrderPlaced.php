<?php

namespace App\Ordering\Contract;

/** Publié : une commande attend la réponse du stock. */
final readonly class OrderPlaced
{
    /**
     * @param array<string, int> $quantities
     */
    public function __construct(
        public string $orderId,
        public array $quantities,
    ) {
    }
}
