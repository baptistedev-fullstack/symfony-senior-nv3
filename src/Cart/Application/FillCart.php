<?php

namespace App\Cart\Application;

use App\Cart\Application\Refusal\UnknownCode;
use App\Cart\Application\Refusal\UnknownProduct;
use App\Cart\Domain\Cart;
use App\Cart\Domain\PromoCode;
use App\Cart\Domain\Quantity;
use App\Shared\Transaction;

/**
 * Tout ce que la personne fait à son panier.
 */
final readonly class FillCart
{
    public function __construct(
        private Carts $carts,
        private Offers $offers,
        private Promotions $promotions,
        private Transaction $transaction,
    ) {
    }

    public function add(string $cartId, string $ref, int $quantity): void
    {
        $quantity = Quantity::of($quantity);
        if ([] === $this->offers->of([$ref])) {
            throw new UnknownProduct();
        }

        $this->update($cartId, static fn (Cart $cart) => $cart->add($ref, $quantity));
    }

    public function change(string $cartId, string $ref, int $quantity): void
    {
        $quantity = Quantity::of($quantity);

        $this->update($cartId, static fn (Cart $cart) => $cart->change($ref, $quantity));
    }

    public function remove(string $cartId, string $ref): void
    {
        $this->update($cartId, static fn (Cart $cart) => $cart->remove($ref));
    }

    public function useCode(string $cartId, string $typed): void
    {
        // Un code périmé est gardé : le total dira pourquoi il est sans effet.
        $code = $this->promotions->code(PromoCode::normalize($typed)) ?? throw new UnknownCode();

        $this->update($cartId, static fn (Cart $cart) => $cart->useCode($code->code));
    }

    public function dropCode(string $cartId): void
    {
        $this->update($cartId, static fn (Cart $cart) => $cart->dropCode());
    }

    /**
     * @param \Closure(Cart): void $change
     */
    private function update(string $cartId, \Closure $change): void
    {
        $this->transaction->run(function () use ($cartId, $change): void {
            $cart = $this->carts->getForChange($cartId);
            $change($cart);
            $this->carts->save($cart);
        });
    }
}
