<?php

namespace App\Ordering\Domain\Event;

use App\Ordering\Domain\OrderLine;

final readonly class OrderWasPlaced
{
    /**
     * @param list<OrderLine> $lines
     */
    public function __construct(
        public string $orderId,
        public array $lines,
    ) {
        if ('' === $orderId || [] === $lines) {
            throw new \InvalidArgumentException('Une commande passée a un identifiant et des lignes.');
        }
    }
}
