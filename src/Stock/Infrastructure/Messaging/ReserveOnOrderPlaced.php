<?php

namespace App\Stock\Infrastructure\Messaging;

use App\Ordering\Contract\OrderPlaced;
use App\Stock\Application\ReserveStock;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class ReserveOnOrderPlaced
{
    public function __construct(private ReserveStock $reserveStock)
    {
    }

    public function __invoke(OrderPlaced $message): void
    {
        ($this->reserveStock)($message->orderId, $message->quantities);
    }
}
