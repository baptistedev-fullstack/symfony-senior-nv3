<?php

namespace App\Ordering\Application;

use App\Ordering\Application\Refusal\OrderNotFound;
use App\Ordering\Domain\Order;

final readonly class ViewOrder
{
    public function __construct(private Orders $orders)
    {
    }

    public function __invoke(string $reference): Order
    {
        return $this->orders->byReference($reference) ?? throw new OrderNotFound();
    }
}
