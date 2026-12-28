<?php

namespace App\Ordering\Application;

use App\Ordering\Application\Refusal\OrderNotFound;
use App\Ordering\Domain\Order;
use App\Ordering\Domain\Shortage;
use App\Shared\Transaction;

/**
 * Reporte la réponse du stock sur la commande. Une commande inconnue est une erreur : le message n'est pas perdu.
 */
final readonly class ApplyStockAnswer
{
    public function __construct(
        private Orders $orders,
        private Transaction $transaction,
    ) {
    }

    public function confirm(string $orderId): void
    {
        $this->update($orderId, static fn (Order $order) => $order->confirm());
    }

    /**
     * @param list<Shortage> $shortages
     */
    public function refuse(string $orderId, array $shortages): void
    {
        $this->update($orderId, static fn (Order $order) => $order->refuse($shortages));
    }

    /**
     * @param \Closure(Order): void $change
     */
    private function update(string $orderId, \Closure $change): void
    {
        $this->transaction->run(function () use ($orderId, $change): void {
            $order = $this->orders->getForChange($orderId) ?? throw new OrderNotFound();
            $change($order);
            $this->orders->save($order);
        });
    }
}
