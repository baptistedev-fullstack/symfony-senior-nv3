<?php

namespace App\Cart\Infrastructure;

use App\Cart\Domain\DiscountKind;
use App\Cart\Domain\Quote;
use Twig\Attribute\AsTwigFilter;

/**
 * Le nom d'une remise : le même sur la page du panier et sur la commande.
 */
final class DiscountLabel
{
    #[AsTwigFilter('discount_label')]
    public static function of(Quote $quote): ?string
    {
        return match ($quote->discount?->kind) {
            null => null,
            DiscountKind::Code => "Code de réduction {$quote->code}",
            DiscountKind::ThreeForTwo => 'Offre « 3 pour 2 »',
        };
    }
}
