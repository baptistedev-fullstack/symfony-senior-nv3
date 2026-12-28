<?php

namespace App\Ordering\Infrastructure;

use App\Cart\Contract\QuotedCarts;
use App\Cart\Contract\QuotedLine;
use App\Ordering\Application\CartsToOrder;
use App\Ordering\Application\CartToOrder;
use App\Ordering\Domain\AppliedDiscount;
use App\Ordering\Domain\OrderLine;
use App\Shared\Money;

/**
 * Traduit un panier chiffré dans les mots de la Commande.
 */
final readonly class QuotedCartsToOrder implements CartsToOrder
{
    public function __construct(private QuotedCarts $carts)
    {
    }

    public function find(string $cartId): ?CartToOrder
    {
        $cart = $this->carts->find($cartId);
        if (null === $cart) {
            return null;
        }

        return new CartToOrder(
            $cart->version,
            array_map(static fn (QuotedLine $line): OrderLine => new OrderLine($line->ref, $line->name, Money::ofCents($line->unitCents), $line->quantity), $cart->lines),
            null === $cart->discountLabel ? null : new AppliedDiscount($cart->discountLabel, Money::ofCents($cart->discountCents)),
            Money::ofCents($cart->totalCents),
        );
    }
}
