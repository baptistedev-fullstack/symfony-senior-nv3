<?php

namespace App\Cart\Infrastructure\Persistence;

use App\Cart\Domain\Cart;

final readonly class CartTranslator
{
    public function toDomain(CartRecord $record): Cart
    {
        $quantities = [];
        foreach ($record->lines as $line) {
            $quantities[$line->ref] = $line->quantity;
        }

        return Cart::restore($record->id, $quantities, $record->code, $record->version);
    }

    public function copy(Cart $cart, CartRecord $record): void
    {
        $record->id = $cart->id;
        $record->code = $cart->code();
        $record->version = $cart->version();

        $quantities = $cart->quantities();
        foreach (array_diff($record->lines->getKeys(), array_keys($quantities)) as $ref) {
            $record->lines->remove($ref);
        }
        $position = 0;
        foreach ($quantities as $ref => $quantity) {
            // Une ligne déjà là est modifiée : Doctrine insère avant de supprimer, la remplacer doublerait sa clé.
            $line = $record->lines->get($ref) ?? new CartLineRecord();
            $line->cart = $record;
            $line->ref = $ref;
            $line->quantity = $quantity;
            $line->position = $position++;
            $record->lines->set($ref, $line);
        }
    }
}
