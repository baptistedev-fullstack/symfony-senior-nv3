<?php

namespace App\Ordering\Application;

use App\Ordering\Domain\AppliedDiscount;
use App\Ordering\Domain\OrderLine;
use App\Shared\Money;

/**
 * Ce qu'on s'apprête à commander, dans les mots de la Commande.
 */
final readonly class CartToOrder
{
    /**
     * @param list<OrderLine> $lines
     */
    public function __construct(
        public int $version,
        public array $lines,
        public ?AppliedDiscount $discount,
        public Money $total,
    ) {
    }
}
