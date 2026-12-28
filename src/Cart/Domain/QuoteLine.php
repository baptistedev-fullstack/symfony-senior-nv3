<?php

namespace App\Cart\Domain;

use App\Shared\Money;

final readonly class QuoteLine
{
    public Money $total;

    public function __construct(
        public string $ref,
        public string $name,
        public Money $unitPrice,
        public int $quantity,
    ) {
        // La limite d'une quantité est celle de Quantity : ici, une valeur fausse est une erreur du code.
        if ($quantity < 1 || $quantity > Quantity::MAX) {
            throw new \InvalidArgumentException('Une ligne compte de 1 à '.Quantity::MAX.' exemplaires.');
        }
        $this->total = $unitPrice->times($quantity);
    }
}
