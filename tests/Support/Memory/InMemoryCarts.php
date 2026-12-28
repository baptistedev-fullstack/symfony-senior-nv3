<?php

namespace App\Tests\Support\Memory;

use App\Cart\Application\Carts;
use App\Cart\Domain\Cart;

final class InMemoryCarts implements Carts
{
    /** @var array<string, Cart> */
    private array $carts = [];

    public function __construct(private readonly InMemoryTransaction $transaction)
    {
    }

    public function find(string $id): ?Cart
    {
        return isset($this->carts[$id]) ? self::copy($this->carts[$id]) : null;
    }

    public function getForChange(string $id): Cart
    {
        $this->transaction->requireOpen('lock cart');

        return self::copy($this->carts[$id] ??= Cart::start($id));
    }

    public function save(Cart $cart): void
    {
        $this->transaction->requireOpen('save cart');
        if (!isset($this->carts[$cart->id])) {
            throw new \LogicException("Le panier {$cart->id} n'existe pas.");
        }
        $this->carts[$cart->id] = self::copy($cart);
    }

    private static function copy(Cart $cart): Cart
    {
        return Cart::restore($cart->id, $cart->quantities(), $cart->code(), $cart->version());
    }
}
