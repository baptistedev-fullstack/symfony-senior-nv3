<?php

namespace App\Ordering\Application;

use App\Ordering\Application\Refusal\OrderNotFound;
use App\Shared\Transaction;
use Psr\Clock\ClockInterface;

final readonly class CancelOrder
{
    public function __construct(
        private Orders $orders,
        private OrderEvents $events,
        private Transaction $transaction,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(string $reference): void
    {
        $this->transaction->run(function () use ($reference): void {
            $id = $this->orders->byReference($reference)->id ?? throw new OrderNotFound();
            // Relue sous verrou : deux annulations simultanées ne rendent pas deux fois le stock.
            $order = $this->orders->getForChange($id) ?? throw new OrderNotFound();
            $order->cancel($this->clock->now());
            $this->orders->save($order);
            $this->events->publish(...$order->pullEvents());
        });
    }
}
