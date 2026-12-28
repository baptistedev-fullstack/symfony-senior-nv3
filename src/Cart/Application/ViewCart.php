<?php

namespace App\Cart\Application;

use App\Cart\Domain\Cart;
use App\Cart\Domain\Pricing;
use App\Cart\Domain\Quote;
use App\Shared\LocalTime;
use Psr\Clock\ClockInterface;

/**
 * Le panier chiffré aux prix du moment. Regarder un panier inconnu ne le crée pas.
 */
final readonly class ViewCart
{
    public function __construct(
        private Carts $carts,
        private Offers $offers,
        private Promotions $promotions,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(string $cartId): Quote
    {
        return $this->quote($this->carts->find($cartId) ?? Cart::start($cartId));
    }

    /** Le même, ou rien si le panier n'existe pas. */
    public function find(string $cartId): ?Quote
    {
        $cart = $this->carts->find($cartId);

        return null === $cart ? null : $this->quote($cart);
    }

    private function quote(Cart $cart): Quote
    {
        $code = $cart->code();

        return (new Pricing())->quote(
            $cart,
            $this->offers->of(array_keys($cart->quantities())),
            null === $code ? null : $this->promotions->code($code),
            $this->promotions->threeForTwo(),
            LocalTime::today($this->clock->now()),
        );
    }
}
