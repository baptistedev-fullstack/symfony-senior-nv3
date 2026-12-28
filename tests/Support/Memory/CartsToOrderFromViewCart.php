<?php

namespace App\Tests\Support\Memory;

use App\Cart\Application\Carts;
use App\Cart\Application\ViewCart;
use App\Cart\Domain\DiscountKind;
use App\Cart\Domain\QuoteLine;
use App\Ordering\Application\CartsToOrder;
use App\Ordering\Application\CartToOrder;
use App\Ordering\Domain\AppliedDiscount;
use App\Ordering\Domain\OrderLine;

/** Relie la Commande au Panier, le temps d'un test. */
final readonly class CartsToOrderFromViewCart implements CartsToOrder
{
    public function __construct(
        private Carts $carts,
        private ViewCart $viewCart,
        private InMemoryTransaction $transaction,
    ) {
    }

    public function find(string $cartId): ?CartToOrder
    {
        $this->transaction->note('read cart');
        if (null === $this->carts->find($cartId)) {
            return null;
        }
        $quote = ($this->viewCart)($cartId);
        $discount = null;
        if (null !== $quote->discount) {
            $label = DiscountKind::Code === $quote->discount->kind ? 'Code de réduction' : 'Offre « 3 pour 2 »';
            $discount = new AppliedDiscount($label, $quote->discount->amount);
        }

        return new CartToOrder(
            $quote->cartVersion,
            array_map(static fn (QuoteLine $line): OrderLine => new OrderLine($line->ref, $line->name, $line->unitPrice, $line->quantity), $quote->lines),
            $discount,
            $quote->total,
        );
    }
}
