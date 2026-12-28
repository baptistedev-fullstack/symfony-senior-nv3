<?php

namespace App\Ordering\Application;

use App\Ordering\Application\Refusal\CartChanged;
use App\Ordering\Domain\Order;
use App\Ordering\Domain\Refusal\NothingToOrder;
use App\Shared\Transaction;
use Psr\Clock\ClockInterface;

/**
 * Transforme un panier en commande, au prix affiché et une seule fois.
 */
final readonly class PlaceOrder
{
    public function __construct(
        private Orders $orders,
        private CartsToOrder $carts,
        private OrderReferences $references,
        private OrderEvents $events,
        private Transaction $transaction,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(string $cartId, int $seenVersion, int $seenTotalCents): Order
    {
        return $this->transaction->run(function () use ($cartId, $seenVersion, $seenTotalCents): Order {
            // En premier : le verrou fait attendre un second clic, qui retrouve alors la commande.
            $existing = $this->orders->ofCart($cartId);
            if (null !== $existing) {
                return $existing;
            }

            $cart = $this->carts->find($cartId);
            if (null === $cart || [] === $cart->lines) {
                throw new NothingToOrder();
            }
            // Le total ne suffit pas : un autre contenu peut coûter le même prix.
            if ($cart->version !== $seenVersion || $cart->total->cents !== $seenTotalCents) {
                throw new CartChanged($cart->total);
            }

            $order = Order::place($this->references->id(), $this->references->reference(), $cartId, $cart->lines, $cart->discount, $this->clock->now());
            $this->orders->add($order);
            $this->events->publish(...$order->pullEvents());

            return $order;
        });
    }
}
