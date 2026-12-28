<?php

namespace App\Cart\Domain;

use App\Shared\Money;

/**
 * Le panier chiffré aux prix du moment. Le sous-total et le total se déduisent des lignes et de la remise.
 */
final readonly class Quote
{
    /** @var list<QuoteLine> */
    public array $lines;

    public Money $subtotal;

    public Money $total;

    /**
     * @param list<QuoteLine> $lines
     * @param ?string         $code         le code gardé par le panier, même sans effet
     * @param ?Money          $codeDiscount ce que le code gagne, ou gagnerait s'il est battu, 0 compris
     * @param ?Money          $codeMinimum  le total à atteindre pour le code gardé
     */
    public function __construct(
        public int $cartVersion,
        array $lines,
        public ?Discount $discount,
        public ?string $code,
        public CodeStatus $codeStatus,
        public ?Money $codeDiscount,
        public ?Money $codeMinimum = null,
    ) {
        if ($cartVersion < 1) {
            throw new \InvalidArgumentException('La version d\'un panier commence à 1.');
        }
        // Recopiées : une référence PHP gardée par l'appelant changerait les lignes sans changer le total.
        $this->lines = array_map(static fn (QuoteLine $line): QuoteLine => $line, $lines);
        if (\count(array_column($lines, 'ref', 'ref')) !== \count($lines)) {
            throw new \InvalidArgumentException('Un produit tient sur une seule ligne.');
        }
        // Ce que la page annonce pour chaque état du code doit être là, et la remise doit être celle que cet état explique.
        $gain = $codeDiscount?->cents;
        $fromCode = DiscountKind::Code === $discount?->kind;
        $coherent = match ($codeStatus) {
            CodeStatus::None, CodeStatus::Expired => null === $gain && !$fromCode,
            CodeStatus::BelowMinimum => null === $gain && !$fromCode && null !== $codeMinimum,
            // Un gain arrondi à 0 centime ne donne aucune remise.
            CodeStatus::Applied => null !== $gain && $gain === ($discount->amount->cents ?? 0) && (null === $discount || $fromCode),
            CodeStatus::Beaten => null !== $gain && null !== $discount && !$fromCode && $gain <= $discount->amount->cents,
        };
        if (!$coherent || (null === $code && CodeStatus::None !== $codeStatus)) {
            throw new \InvalidArgumentException('Le devis ne correspond pas à l\'état du code.');
        }

        $subtotal = Money::ofCents(0);
        foreach ($lines as $line) {
            $subtotal = $subtotal->plus($line->total);
        }
        $this->subtotal = $subtotal;
        // Une remise plus forte que le sous-total est refusée par Money.
        $this->total = null === $discount ? $subtotal : $subtotal->minus($discount->amount);
    }
}
