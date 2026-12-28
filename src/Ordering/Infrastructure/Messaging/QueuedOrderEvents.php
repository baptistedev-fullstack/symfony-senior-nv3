<?php

namespace App\Ordering\Infrastructure\Messaging;

use App\Ordering\Application\OrderEvents;
use App\Ordering\Contract\OrderCancelled;
use App\Ordering\Contract\OrderPlaced;
use App\Ordering\Domain\Event\OrderWasCancelled;
use App\Ordering\Domain\Event\OrderWasPlaced;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Traduit chaque événement de la Commande en message publié. La file est dans la même base : le message part avec la
 * transaction du cas d'usage, ou pas du tout.
 */
final readonly class QueuedOrderEvents implements OrderEvents
{
    public function __construct(private MessageBusInterface $eventBus)
    {
    }

    public function publish(object ...$events): void
    {
        foreach ($events as $event) {
            $this->eventBus->dispatch(match ($event::class) {
                OrderWasPlaced::class => new OrderPlaced($event->orderId, array_column($event->lines, 'quantity', 'ref')),
                OrderWasCancelled::class => new OrderCancelled($event->orderId),
                default => throw new \LogicException('Événement sans traduction : '.$event::class),
            });
        }
    }
}
