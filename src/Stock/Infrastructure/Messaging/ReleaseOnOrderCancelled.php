<?php

namespace App\Stock\Infrastructure\Messaging;

use App\Ordering\Contract\OrderCancelled;
use App\Stock\Application\ReleaseStock;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class ReleaseOnOrderCancelled
{
    public function __construct(private ReleaseStock $releaseStock)
    {
    }

    public function __invoke(OrderCancelled $message): void
    {
        ($this->releaseStock)($message->orderId);
    }
}
