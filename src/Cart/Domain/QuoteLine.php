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
        // Les limites d'une quantité sont celles de Quantity : ici, une valeur fausse est une erreur du code.
        if ($quantity < 1 || $quantity > 10) {
            throw new \InvalidArgumentException('Une ligne compte de 1 à 10 exemplaires.');
        }
        $this->total = $unitPrice->times($quantity);
    }
}
