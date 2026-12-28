<?php

namespace App\Cart\Domain;

use App\Shared\Money;

/**
 * Le panier chiffré aux prix du moment. Le sous-total et le total se déduisent des lignes et de la remise.
 */
final readonly class Quote
{
    public Money $subtotal;

    public Money $total;

    /**
     * @param list<QuoteLine> $lines
     * @param ?string         $code         le code gardé par le panier, même sans effet
     * @param ?Money          $codeDiscount ce que le code ferait gagner, retenu ou non
     * @param ?Money          $codeMinimum  le total à atteindre pour le code gardé
     */
    public function __construct(
        public int $cartVersion,
        public array $lines,
        public ?Discount $discount,
        public ?string $code,
        public CodeStatus $codeStatus,
        public ?Money $codeDiscount,
        public ?Money $codeMinimum = null,
    ) {
        $subtotal = Money::ofCents(0);
        foreach ($lines as $line) {
            $subtotal = $subtotal->plus($line->total);
        }
        $this->subtotal = $subtotal;
        // Une remise plus forte que le sous-total est refusée par Money.
        $this->total = null === $discount ? $subtotal : $subtotal->minus($discount->amount);
    }
}
