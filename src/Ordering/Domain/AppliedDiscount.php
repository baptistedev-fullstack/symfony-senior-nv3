<?php

namespace App\Ordering\Domain;

use App\Shared\Money;

/**
 * La remise obtenue, figée : la Commande n'a pas à savoir comment elle a été calculée.
 */
final readonly class AppliedDiscount
{
    public function __construct(
        public string $label,
        public Money $amount,
    ) {
        if ('' === $label || $amount->cents < 1) {
            throw new \InvalidArgumentException('Une remise a un libellé et un montant.');
        }
    }
}
