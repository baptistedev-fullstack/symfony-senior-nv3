<?php

namespace App\Cart\Infrastructure;

use App\Cart\Application\ViewCart;
use App\Cart\Contract\QuotedCart;
use App\Cart\Contract\QuotedCarts;
use App\Cart\Contract\QuotedLine;
use App\Cart\Domain\DiscountKind;
use App\Cart\Domain\QuoteLine;

final readonly class PublishedCarts implements QuotedCarts
{
    public function __construct(private ViewCart $viewCart)
    {
    }

    public function find(string $cartId): ?QuotedCart
    {
        // Une seule lecture du panier : la version et les lignes en viennent toutes deux.
        $quote = $this->viewCart->find($cartId);
        if (null === $quote) {
            return null;
        }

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
