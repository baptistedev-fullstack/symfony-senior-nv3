<?php

namespace App\Cart\Domain;

use App\Shared\Money;

/**
 * Service de domaine : le total dépend du panier, des prix et des promotions, donc d'aucun agrégat seul.
 */
final class Pricing
{
    /**
     * @param array<string, Offer> $offers par référence, au moins pour chaque produit du panier
     */
    public function quote(Cart $cart, array $offers, ?PromoCode $code, ?ThreeForTwo $threeForTwo, \DateTimeImmutable $today): Quote
    {
        $lines = [];
        $subtotal = Money::ofCents(0);
        foreach ($cart->quantities() as $ref => $quantity) {
            $offer = $offers[$ref] ?? throw new \LogicException("Aucune offre pour le produit $ref.");
            $lines[] = $line = new QuoteLine($ref, $offer->name, $offer->price, $quantity);
            $subtotal = $subtotal->plus($line->total);
        }

        $offerGain = $threeForTwo?->discountOn($lines) ?? Money::ofCents(0);
        $status = CodeStatus::None;
        // Un montant dès que le code est appliqué ou battu, même nul ; rien sinon.
        $codeGain = null;

        if (null !== $code) {
            if ($code->isExpired($today)) {
                $status = CodeStatus::Expired;
            } elseif ($subtotal->isLessThan($code->minimum)) {
                $status = CodeStatus::BelowMinimum;
            } else {
                $codeGain = $code->percentage->discountOn($subtotal);
                // Pas de cumul : la remise la plus forte, et l'offre à égalité.
                $beaten = $offerGain->cents > 0 && !$offerGain->isLessThan($codeGain);
                $status = $beaten ? CodeStatus::Beaten : CodeStatus::Applied;
            }
        }

        [$kind, $gain] = CodeStatus::Applied === $status ? [DiscountKind::Code, $codeGain] : [DiscountKind::ThreeForTwo, $offerGain];

        return new Quote(
            $cart->version(),
            $lines,
            0 === $gain->cents ? null : new Discount($kind, $gain),
            $cart->code(),
            $status,
            $codeGain,
            $code?->minimum,
        );
    }
}
