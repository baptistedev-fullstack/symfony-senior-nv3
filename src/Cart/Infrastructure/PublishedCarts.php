<?php

namespace App\Cart\Infrastructure;

use App\Cart\Application\Carts;
use App\Cart\Application\ViewCart;
use App\Cart\Contract\QuotedCart;
use App\Cart\Contract\QuotedCarts;
use App\Cart\Contract\QuotedLine;
use App\Cart\Domain\DiscountKind;
use App\Cart\Domain\QuoteLine;

final readonly class PublishedCarts implements QuotedCarts
{
    public function __construct(
        private Carts $carts,
        private ViewCart $viewCart,
    ) {
    }

    public function find(string $cartId): ?QuotedCart
    {
        // Dit seulement si le panier existe : version et lignes viennent toutes deux de la lecture de ViewCart.
        if (null === $this->carts->find($cartId)) {
            return null;
        }
        $quote = ($this->viewCart)($cartId);

        return new QuotedCart(
            $cartId,
            $quote->cartVersion,
            array_map(static fn (QuoteLine $line): QuotedLine => new QuotedLine($line->ref, $line->name, $line->unitPrice->cents, $line->quantity), $quote->lines),
            match ($quote->discount?->kind) {
                null => null,
                DiscountKind::Code => "Code de réduction {$quote->code}",
                DiscountKind::ThreeForTwo => 'Offre « 3 pour 2 »',
            },
            $quote->discount->amount->cents ?? 0,
            $quote->total->cents,
        );
    }
}
