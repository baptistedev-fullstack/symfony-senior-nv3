<?php

namespace App\Stock\Infrastructure\Messaging;

use App\Stock\Application\StockEvents;
use App\Stock\Contract\StockRefused;
use App\Stock\Contract\StockReserved;
use App\Stock\Domain\Event\StockWasRefused;
use App\Stock\Domain\Event\StockWasReserved;
use App\Stock\Domain\Shortage;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Traduit chaque réponse du Stock en message publié, envoyé dans la transaction du cas d'usage.
 */
final readonly class QueuedStockEvents implements StockEvents
{
    public function __construct(private MessageBusInterface $eventBus)
    {
    }

    public function publish(object ...$events): void
    {
        foreach ($events as $event) {
            $this->eventBus->dispatch(match ($event::class) {
                StockWasReserved::class => new StockReserved($event->orderId),
                StockWasRefused::class => new StockRefused($event->orderId, array_map(
                    static fn (Shortage $shortage): array => ['ref' => $shortage->ref, 'wanted' => $shortage->wanted, 'available' => $shortage->available],
                    $event->shortages,
                )),
                default => throw new \LogicException('Événement sans traduction : '.$event::class),
            });
        }
    }
}
