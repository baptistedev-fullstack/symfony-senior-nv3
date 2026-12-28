<?php

namespace App\Stock\Domain\Event;

use App\Stock\Domain\Shortage;

final readonly class StockWasRefused
{
    /**
     * @param list<Shortage> $shortages
     */
    public function __construct(
        public string $orderId,
        public array $shortages,
    ) {
        if ('' === $orderId || [] === $shortages) {
            throw new \InvalidArgumentException('Un refus du stock désigne une commande et ce qui manque.');
        }
    }
}
