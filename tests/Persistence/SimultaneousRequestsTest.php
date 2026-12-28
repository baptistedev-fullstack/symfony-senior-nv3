<?php

namespace App\Tests\Persistence;

use App\Catalog\Domain\Product;
use App\Ordering\Contract\OrderCancelled;
use App\Ordering\Domain\Order;
use App\Ordering\Domain\OrderLine;
use App\Ordering\Domain\OrderStatus;
use App\Ordering\Domain\Refusal\NotCancellable;
use App\Shared\Money;
use App\Stock\Domain\Reservation;
use App\Stock\Domain\ReservationStatus;
use App\Stock\Domain\StockItem;
use App\Tests\Support\DrainsQueue;
use App\Tests\Support\Race\RaceTestCase;
use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use PHPUnit\Framework\Attributes\TestWith;

#[SkipDatabaseRollback]
final class SimultaneousRequestsTest extends RaceTestCase
{
    use DrainsQueue;

    private const CART = '7f1c3c1e-6a53-4a8e-9a55-1f0d0f3b0001';
    private const ORDER = '0192f000-0000-7000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->ports->transaction->run(function (): void {
            $this->ports->products->add(Product::list('THEIERE', 'Théière', Money::ofCents(3000)));
            $this->ports->products->add(Product::list('TASSE', 'Tasse', Money::ofCents(800)));
        });
    }

    /**
     * Le changement est validé pendant la lecture, arrêtée sur l'une ou l'autre table. Lire en deux requêtes, dans un
     * ordre ou dans l'autre, mélangerait l'ancienne version et les nouvelles lignes, ou l'inverse.
     */
    #[TestWith(['cart.cart'])]
    #[TestWith(['cart.cart_line'])]
    public function testACartChangedWhileItIsReadIsNeverMixed(string $table): void
    {
        $this->ports->fillCart->add(self::CART, 'THEIERE', 2);

        $this->connection->beginTransaction();
        $this->connection->executeStatement("LOCK TABLE $table IN ACCESS EXCLUSIVE MODE");
        $reader = $this->startAPerson('read', self::CART);
        $this->waitUntilBlocked($reader);
        $this->ports->fillCart->add(self::CART, 'THEIERE', 1);
        $this->connection->commit();

        self::assertContains($reader->answer(), [
            ['version' => 2, 'quantities' => ['THEIERE' => 2]],
            ['version' => 3, 'quantities' => ['THEIERE' => 3]],
        ]);
    }

    /**
     * La même promesse jusqu'à la Commande : un changement glissé entre une première et une seconde lecture du panier
     * donnerait l'ancienne version et les nouvelles lignes.
     */
    public function testACartToOrderIsReadOnlyOnce(): void
    {
        $this->ports->fillCart->add(self::CART, 'THEIERE', 2);

        $this->connection->beginTransaction();
        $this->connection->executeStatement('LOCK TABLE cart.cart IN ACCESS EXCLUSIVE MODE');
        $reader = $this->startAPerson('read', self::CART);
        $this->waitUntilBlocked($reader);
        $changer = $this->startAPerson('add-after-reading', self::CART, 'THEIERE');
        $this->waitUntilBlocked($changer);
        $this->connection->commit();

        self::assertSame(['version' => 2, 'quantities' => ['THEIERE' => 2]], $reader->answer());
        self::assertNull($changer->answer());
        self::assertSame(['THEIERE' => 3], $this->ports->carts->find(self::CART)?->quantities());
    }

    public function testTwoFirstAddsKeepBothProducts(): void
    {
        // Un panier non validé arrête les deux personnes sur leur propre création, puis disparaît.
        $this->connection->beginTransaction();
        $this->connection->executeStatement('INSERT INTO cart.cart (id, version) VALUES (?, 1)', [self::CART]);
        $people = [$this->startAPerson('add', self::CART, 'THEIERE'), $this->startAPerson('add', self::CART, 'TASSE')];
        $this->waitUntilBlocked(...$people);
        $this->connection->rollBack();

        self::assertSame([null, null], [$people[0]->answer(), $people[1]->answer()]);
        $cart = $this->ports->carts->find(self::CART);
        self::assertEqualsCanonicalizing(['THEIERE', 'TASSE'], array_keys($cart?->quantities() ?? []));
        self::assertSame(3, $cart?->version());
    }

    public function testTwoSimultaneousAddsToAnExistingCartAreBothCounted(): void
    {
        $this->ports->fillCart->add(self::CART, 'TASSE', 1);
        $this->connection->beginTransaction();
        $this->connection->executeStatement('SELECT id FROM cart.cart FOR UPDATE');
        $people = [$this->startAPerson('add', self::CART, 'TASSE'), $this->startAPerson('add', self::CART, 'TASSE')];
        $this->waitUntilBlocked(...$people);
        $this->connection->commit();

        self::assertSame([null, null], [$people[0]->answer(), $people[1]->answer()]);
        self::assertSame(['TASSE' => 3], $this->ports->carts->find(self::CART)?->quantities());
    }

    public function testTwoSimultaneousOrdersOfOneCartGiveOneOrder(): void
    {
        $this->ports->fillCart->add(self::CART, 'THEIERE', 2);
        $this->connection->beginTransaction();
        // Le verrou d'ofCart, pris avant elles.
        $this->ports->orders->ofCart(self::CART);
        $people = [$this->startAPerson('order', self::CART, '2', '6000'), $this->startAPerson('order', self::CART, '2', '6000')];
        $this->waitUntilBlocked(...$people);
        $this->connection->commit();

        $references = [$people[0]->answer(), $people[1]->answer()];

        self::assertSame($references[0], $references[1]);
        self::assertSame($references[0], $this->connection->fetchOne('SELECT string_agg(reference, \',\') FROM ordering.purchase'));
    }

    /**
     * Les deux ont déjà lu la commande confirmée quand elles attendent son verrou.
     */
    public function testTwoSimultaneousCancellationsGiveTheStockBackOnce(): void
    {
        $this->addAConfirmedOrderOfTwoCups();
        $this->connection->beginTransaction();
        $this->connection->executeStatement('SELECT id FROM ordering.purchase FOR UPDATE');
        $people = [$this->startAPerson('cancel', 'C-0001'), $this->startAPerson('cancel', 'C-0001')];
        $this->waitUntilBlocked(...$people);
        $this->connection->commit();

        self::assertEqualsCanonicalizing([null, NotCancellable::class], [$people[0]->answer(), $people[1]->answer()]);
        self::assertSame(OrderStatus::Cancelled, $this->ports->orders->byReference('C-0001')?->status());
        self::assertEquals([new OrderCancelled(self::ORDER)], self::queued());
        self::drain();
        $this->assertTheCupsAreBack();
    }

    /**
     * Le même message traité deux fois en même temps : la commande n'est plus là pour arrêter le second.
     */
    public function testTwoSimultaneousReleasesGiveTheStockBackOnce(): void
    {
        $this->addAConfirmedOrderOfTwoCups();
        $this->connection->beginTransaction();
        $this->connection->executeStatement('SELECT order_id FROM stock.reservation FOR UPDATE');
        $people = [$this->startAPerson('release', self::ORDER), $this->startAPerson('release', self::ORDER)];
        $this->waitUntilBlocked(...$people);
        $this->connection->commit();

        self::assertSame([null, null], [$people[0]->answer(), $people[1]->answer()]);
        $this->assertTheCupsAreBack();
    }

    /**
     * ReserveStock tient les articles quand il cherche la réservation ; ReleaseStock tient la réservation quand il
     * demande les articles. Si la recherche attendait, les deux se bloqueraient.
     */
    public function testLookingForAReservationNeverWaits(): void
    {
        $this->addAConfirmedOrderOfTwoCups();
        $this->connection->beginTransaction();
        $this->connection->executeStatement('SELECT order_id FROM stock.reservation FOR UPDATE');

        // La réponse arrive alors que la ligne est toujours verrouillée.
        self::assertSame(ReservationStatus::Accepted->value, $this->startAPerson('reservation', self::ORDER)->answer());
        self::assertTrue($this->connection->isTransactionActive());
    }

    private function addAConfirmedOrderOfTwoCups(): void
    {
        $this->ports->transaction->run(function (): void {
            $order = Order::place(self::ORDER, 'C-0001', self::CART, [new OrderLine('TASSE', 'Tasse', Money::ofCents(800), 2)], null, $this->ports->clock->now());
            $order->confirm();
            $this->ports->orders->add($order);
            $this->ports->stockItems->add(StockItem::open('TASSE', 5));
            $this->ports->reservations->add(Reservation::accepted(self::ORDER, ['TASSE' => 2]));
        });
    }

    private function assertTheCupsAreBack(): void
    {
        self::assertSame(['TASSE' => 7], $this->connection->fetchAllKeyValue('SELECT ref, available FROM stock.stock_item'));
    }
}
