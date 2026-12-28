<?php

namespace App\Cart\Domain;

use App\Shared\Money;

final readonly class Discount
{
    public function __construct(
        public DiscountKind $kind,
        public Money $amount,
    ) {
        if ($amount->cents < 1) {
            throw new \InvalidArgumentException('Une remise de 0 centime n\'est pas une remise.');
        }
    }
}
