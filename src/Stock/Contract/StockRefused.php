<?php

namespace App\Stock\Contract;

/** Publié : rien n'est réservé, voici tout ce qui manque. */
final readonly class StockRefused
{
    /**
     * @param list<array{ref: string, wanted: int, available: int}> $shortages
     */
    public function __construct(
        public string $orderId,
        public array $shortages,
    ) {
    }
}
