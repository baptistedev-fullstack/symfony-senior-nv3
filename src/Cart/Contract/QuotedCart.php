<?php

namespace App\Cart\Contract;

/**
 * Un panier chiffré. La version prouve plus tard qu'il n'a pas bougé.
 */
final readonly class QuotedCart
{
    /**
     * @param list<QuotedLine> $lines
     */
    public function __construct(
        public string $cartId,
        public int $version,
        public array $lines,
        public ?string $discountLabel,
        public int $discountCents,
        public int $totalCents,
    ) {
    }
}
