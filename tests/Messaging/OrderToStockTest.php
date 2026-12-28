<?php

namespace App\Tests\Messaging;

use App\Ordering\Contract\OrderCancelled;
use App\Ordering\Contract\OrderPlaced;
use App\Ordering\Domain\OrderStatus;
use App\Ordering\Domain\Shortage;
use App\Stock\Contract\StockRefused;
use App\Stock\Contract\StockReserved;
use App\Tests\Support\BuysInShop;
use App\Tests\Support\DrainsQueue;
use App\Tests\Support\ShopState;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * L'aller-retour entre la Commande et le Stock, par la vraie file.
 */
final class OrderToStockTest extends KernelTestCase
{
    use BuysInShop;
    use DrainsQueue;

    public function testAnOrderIsPendingThenConfirmed(): void
    {
        self::openShop(['TASSE' => 5]);

        $order = self::order(['TASSE' => 2]);
        self::assertEquals(new ShopState(['pending'], [], ['TASSE' => 5], messages: 1), $this->state());

        self::drain();
        self::assertSame(OrderStatus::Confirmed, self::reload($order)->status());
        self::assertEquals(new ShopState(['confirmed'], ['accepted'], ['TASSE' => 3], messages: 0), $this->state());
    }

    public function testAnOrderIsPendingThenRefusedWithItsShortages(): void
    {
        self::openShop(['TASSE' => 1, 'THEIERE' => null, 'ASSIETTE' => 5]);

        $order = self::order(['TASSE' => 2, 'ASSIETTE' => 1, 'THEIERE' => 1]);
        self::assertSame(OrderStatus::Pending, self::reload($order)->status());
        self::drain();

        $refused = self::reload($order);
        self::assertSame(OrderStatus::Refused, $refused->status());
        self::assertEquals([new Shortage('TASSE', 2, 1), new Shortage('THEIERE', 1, 0)], $refused->shortages());
        self::assertEquals(new ShopState(['refused'], ['refused'], ['ASSIETTE' => 5, 'TASSE' => 1], messages: 0), $this->state());
    }

    public function testCancellingGivesTheStockBack(): void
    {
        self::openShop(['TASSE' => 5, 'ASSIETTE' => 5]);
        $order = self::order(['TASSE' => 2, 'ASSIETTE' => 1]);
        self::drain();

        (self::ports()->cancelOrder)($order->reference);
        self::assertEquals(new ShopState(['cancelled'], ['accepted'], ['ASSIETTE' => 4, 'TASSE' => 3], messages: 1), $this->state());

        self::drain();
        self::assertEquals(new ShopState(['cancelled'], ['released'], ['ASSIETTE' => 5, 'TASSE' => 5], messages: 0), $this->state());
    }

    /**
     * La file promet « au moins une fois » : un worker arrêté juste après son travail le refait.
     */
    public function testRepeatedMessagesChangeNothing(): void
    {
        self::openShop(['TASSE' => 5]);
        $kept = self::order(['TASSE' => 2]);
        self::drain();
        $placed = new OrderPlaced($kept->id, ['TASSE' => 2]);
        $this->assertRepeatingChangesNothing($placed, new StockReserved($kept->id));

        $refused = self::order(['TASSE' => 9]);
        self::drain();
        $this->assertRepeatingChangesNothing(
            new OrderPlaced($refused->id, ['TASSE' => 9]),
            new StockRefused($refused->id, [['ref' => 'TASSE', 'wanted' => 9, 'available' => 3]]),
        );

        (self::ports()->cancelOrder)($kept->reference);
        self::drain();
        // Les anciens messages de cette commande aussi : ni elle ni son stock ne reviennent en arrière.
        $this->assertRepeatingChangesNothing(new OrderCancelled($kept->id), $placed, new StockReserved($kept->id));
        self::assertEquals(new ShopState(['cancelled', 'refused'], ['released', 'refused'], ['TASSE' => 5], messages: 0), $this->state());
    }

    private function assertRepeatingChangesNothing(object ...$messages): void
    {
        $before = $this->state();
        foreach ($messages as $message) {
            $bus = self::getContainer()->get(MessageBusInterface::class);
            $bus->dispatch($message);
            $bus->dispatch($message);
            self::assertSame(2, $this->state()->messages);

            self::drain();

            // « messages » compte aussi la file « failed » : aucun doublon n'est une erreur.
            self::assertEquals($before, $this->state(), $message::class);
        }
    }

    private function state(): ShopState
    {
        return ShopState::read(self::getContainer()->get(Connection::class));
    }
}
