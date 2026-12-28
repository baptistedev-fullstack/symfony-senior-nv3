<?php

namespace App\Cart\Domain;

use App\Shared\Money;

/**
 * « 3 pour 2 » : dans chaque groupe de trois exemplaires d'un même produit concerné, un est offert.
 */
final readonly class ThreeForTwo
{
    /**
     * @param list<string> $refs
     */
    private function __construct(public array $refs)
    {
    }

    /**
     * @param list<string> $refs
     */
    public static function on(array $refs): self
    {
        if ([] === $refs || \count(array_unique($refs)) !== \count($refs)) {
            throw new \InvalidArgumentException('Une offre « 3 pour 2 » liste au moins un produit, sans doublon.');
        }

        return new self($refs);
    }

    /**
     * @param list<QuoteLine> $lines
     */
    public function discountOn(array $lines): Money
    {
        $gain = Money::ofCents(0);
        foreach ($lines as $line) {
            if (\in_array($line->ref, $this->refs, true)) {
                $gain = $gain->plus($line->unitPrice->times(intdiv($line->quantity, 3)));
            }
        }

        return $gain;
    }
}
