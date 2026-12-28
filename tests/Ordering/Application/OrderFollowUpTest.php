<?php

namespace App\Tests\Ordering\Application;

use App\Ordering\Application\ApplyStockAnswer;
use App\Ordering\Application\CancelOrder;
use App\Ordering\Application\Refusal\OrderNotFound;
use App\Ordering\Application\ViewOrder;
use App\Ordering\Domain\Event\OrderWasCancelled;
use App\Ordering\Domain\Order;
use App\Ordering\Domain\OrderStatus;
use App\Ordering\Domain\Refusal\CancellationTooLate;
use App\Ordering\Domain\Refusal\NotCancellable;
use App\Ordering\Domain\Shortage;
use App\Tests\Support\Shop;
use PHPUnit\Framework\TestCase;

/**
 * Après la commande : la réponse du stock, la consultation et l'annulation.
 */
final class OrderFollowUpTest extends TestCase
{
    private Shop $shop;
    private Order $order;

    protected function setUp(): void
    {
        $this->shop = new Shop();
        $this->shop->fillCart->add(Shop::CART, 'TASSE', 2);
        $this->order = $this->shop->order();
        $this->shop->events->published = [];
    }

    public function testAConfirmationIsSaved(): void
    {
        $this->answer()->confirm($this->order->id);

        self::assertSame(OrderStatus::Confirmed, $this->view()->status());
    }

    public function testARefusalIsSavedWithItsShortages(): void
    {
        $this->answer()->refuse($this->order->id, [new Shortage('TASSE', 2, 1)]);

        self::assertSame(OrderStatus::Refused, $this->view()->status());
        self::assertEquals([new Shortage('TASSE', 2, 1)], $this->view()->shortages());
    }

    public function testAConfirmationForAnUnknownOrderFails(): void
    {
        $this->expectException(OrderNotFound::class);
        $this->answer()->confirm('inconnue');
    }

    public function testARefusalForAnUnknownOrderFails(): void
    {
        $this->expectException(OrderNotFound::class);
        $this->answer()->refuse('inconnue', [new Shortage('TASSE', 2, 1)]);
    }

    public function testAnUnknownReferenceCannotBeViewed(): void
    {
        $this->expectException(OrderNotFound::class);
        (new ViewOrder($this->shop->orders))('C-ABSENTE');
    }

    public function testCancellingIsSavedAndAnnounced(): void
    {
        $this->answer()->confirm($this->order->id);
        $this->shop->transaction->journal = [];

        $this->cancel($this->order->reference);

        self::assertSame(['lock order', 'save order', 'publish'], $this->shop->transaction->journal);
        self::assertSame(OrderStatus::Cancelled, $this->view()->status());
        self::assertEquals([new OrderWasCancelled($this->order->id)], $this->shop->events->published);
    }

    public function testAPendingOrderCannotBeCancelled(): void
    {
        $this->expectException(NotCancellable::class);
        $this->cancel($this->order->reference);
    }

    public function testCancellingTooLateChangesNothing(): void
    {
        $this->answer()->confirm($this->order->id);
        $this->shop->clock->moveTo('2026-12-29 12:00:01 UTC');

        try {
            $this->cancel($this->order->reference);
            self::fail('CancellationTooLate attendu');
        } catch (CancellationTooLate) {
            self::assertSame(OrderStatus::Confirmed, $this->view()->status());
            self::assertSame([], $this->shop->events->published);
        }
    }

    public function testAnUnknownOrderCannotBeCancelled(): void
    {
        $this->expectException(OrderNotFound::class);
        $this->cancel('C-ABSENTE');
    }

    private function answer(): ApplyStockAnswer
    {
        return new ApplyStockAnswer($this->shop->orders, $this->shop->transaction);
    }

    private function cancel(string $reference): void
    {
        (new CancelOrder($this->shop->orders, $this->shop->events, $this->shop->transaction, $this->shop->clock))($reference);
    }

    private function view(): Order
    {
        return (new ViewOrder($this->shop->orders))($this->order->reference);
    }
}
