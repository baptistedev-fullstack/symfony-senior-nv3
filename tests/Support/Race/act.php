<?php

// Une action, dans son propre processus. Écrit en JSON ce qu'elle rend, ou la classe du refus.

use App\Kernel;
use App\Ordering\Application\CancelOrder;
use App\Ordering\Application\OrderEvents;
use App\Ordering\Application\PlaceOrder;
use App\Ordering\Domain\Event\OrderWasCancelled;
use App\Shared\Refusal;
use App\Stock\Application\ReleaseStock;
use App\Tests\Support\Ports;

require dirname(__DIR__, 2).'/bootstrap.php';

$kernel = new Kernel('test', true);
$kernel->boot();
/** @var Ports $ports */
$ports = $kernel->getContainer()->get(Ports::class);

// En attendant la file de messages : le stock est rendu tout de suite, dans la même transaction.
$events = new readonly class($ports->releaseStock) implements OrderEvents {
    public function __construct(private ReleaseStock $releaseStock)
    {
    }

    public function publish(object ...$events): void
    {
        foreach ($events as $event) {
            if ($event instanceof OrderWasCancelled) {
                ($this->releaseStock)($event->orderId);
            }
        }
    }
};

// Une seule lecture : c'est elle que le test veut juger.
$read = static function (string $id) use ($ports): array {
    $cart = $ports->carts->find($id) ?? throw new LogicException('Panier absent.');

    return ['version' => $cart->version(), 'quantities' => $cart->quantities()];
};

[, $action, $id] = $_SERVER['argv'];
$arguments = array_slice($_SERVER['argv'], 3);
try {
    $answer = match ($action) {
        'add' => $ports->fillCart->add($id, $arguments[0], 1),
        'read' => $read($id),
        'order' => (new PlaceOrder($ports->orders, $ports->cartsToOrder, $ports->references, $events, $ports->transaction, $ports->clock))($id, (int) $arguments[0], (int) $arguments[1])->reference,
        'cancel' => (new CancelOrder($ports->orders, $events, $ports->transaction, $ports->clock))($id),
        'release' => ($ports->releaseStock)($id),
        'reservation' => $ports->transaction->run(static fn () => $ports->reservations->find($id)?->status()),
        default => throw new InvalidArgumentException("Action inconnue : $action"),
    };
} catch (Refusal $refusal) {
    $answer = $refusal::class;
}
echo json_encode($answer, \JSON_THROW_ON_ERROR);
