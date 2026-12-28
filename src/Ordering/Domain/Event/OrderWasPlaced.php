<?php

namespace App\Ordering\Domain\Event;

use App\Ordering\Domain\OrderLine;

final readonly class OrderWasPlaced
{
    /** @var list<OrderLine> */
    public array $lines;

    /**
     * @param list<OrderLine> $lines
     */
    public function __construct(
        public string $orderId,
        array $lines,
    ) {
        if ('' === $orderId || [] === $lines) {
            throw new \InvalidArgumentException('Une commande passée a un identifiant et des lignes.');
        }
        // La file publie une quantité par produit : une seconde ligne effacerait la première.
        if (\count(array_column($lines, 'ref', 'ref')) !== \count($lines)) {
            throw new \InvalidArgumentException('Un produit tient sur une seule ligne.');
        }
        // Recopiées : l'appelant ne garde aucune référence PHP sur les lignes.
        $this->lines = array_map(static fn (OrderLine $line): OrderLine => $line, $lines);
    }
}
