<?php

namespace App\Tests\Contract;

use App\Ordering\Application\Orders;
use App\Ordering\Domain\AppliedDiscount;
use App\Ordering\Domain\Order;
use App\Ordering\Domain\OrderLine;
use App\Ordering\Domain\OrderStatus;
use App\Ordering\Domain\Shortage;
use App\Shared\Money;
use App\Shared\Transaction;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Ce que tout adaptateur de Orders doit faire. Il part vide.
 */
trait OrdersContract
{
    private const ID = '0192f000-0000-7000-8000-000000000001';
    private const OTHER_ID = '0192f000-0000-7000-8000-000000000002';
    private const CART = '7f1c3c1e-6a53-4a8e-9a55-1f0d0f3b0001';
    private const OTHER_CART = '7f1c3c1e-6a53-4a8e-9a55-1f0d0f3b0002';

    abstract private function orders(): Orders;

    abstract private function transaction(): Transaction;

    /** @return class-string<\Throwable> ce que lève l'adaptateur pour un doublon, quel que soit le champ : rien ne reste en mémoire d'une transaction à l'autre */
    abstract private function duplicateError(): string;

    /** @return iterable<string, array{OrderStatus, ?AppliedDiscount, list<Shortage>}> */
    public static function storedOrders(): iterable
    {
        $discount = new AppliedDiscount('Offre « 3 pour 2 »', Money::ofCents(3000));

        yield 'en attente, avec remise' => [OrderStatus::Pending, $discount, []];
        yield 'confirmée, sans remise' => [OrderStatus::Confirmed, null, []];
        yield 'refusée, avec ses manques' => [OrderStatus::Refused, $discount, [new Shortage('THEIERE', 3, 1), new Shortage('TASSE', 2, 0)]];
        yield 'annulée' => [OrderStatus::Cancelled, null, []];
    }

    /**
     * @param list<Shortage> $shortages
     */
    #[DataProvider('storedOrders')]
    public function testAnOrderComesBackIdentical(OrderStatus $status, ?AppliedDiscount $discount, array $shortages): void
    {
        $orders = $this->orders();
        $order = self::order(status: $status, discount: $discount, shortages: $shortages);
        $this->transaction()->run(static fn () => $orders->add($order));

        self::assertEquals($order, $orders->byReference('C-0001'));
        self::assertEquals($order, $this->transaction()->run(static fn () => $orders->getForChange(self::ID)));
        self::assertEquals($order, $this->transaction()->run(static fn () => $orders->ofCart(self::CART)));
    }

    public function testAnUnknownOrderGivesNothing(): void
    {
        $orders = $this->orders();
        $this->transaction()->run(static fn () => $orders->add(self::order()));

        self::assertNull($orders->byReference('C-ABSENTE'));
        self::assertNull($this->transaction()->run(static fn () => $orders->getForChange(self::OTHER_ID)));
        self::assertNull($this->transaction()->run(static fn () => $orders->ofCart(self::OTHER_CART)));
    }

    public function testAChangeIsKeptOnlyWhenSaved(): void
    {
        $orders = $this->orders();
        $added = self::order();
        $this->transaction()->run(static fn () => $orders->add($added));
        $added->confirm();

        $this->transaction()->run(static fn () => $orders->getForChange(self::ID)?->confirm());
        $orders->byReference('C-0001')?->confirm();
        self::assertSame(OrderStatus::Pending, $orders->byReference('C-0001')?->status());

        $this->transaction()->run(static function () use ($orders): void {
            $order = $orders->getForChange(self::ID) ?? throw new \LogicException();
            $order->refuse([new Shortage('THEIERE', 3, 1)]);
            $orders->save($order);
        });

        $read = $orders->byReference('C-0001');
        self::assertSame(OrderStatus::Refused, $read?->status());
        self::assertEquals([new Shortage('THEIERE', 3, 1)], $read->shortages());
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function duplicates(): iterable
    {
        yield 'même identifiant' => [self::ID, 'C-0002', self::OTHER_CART];
        yield 'même référence' => [self::OTHER_ID, 'C-0001', self::OTHER_CART];
        yield 'même panier' => [self::OTHER_ID, 'C-0002', self::CART];
    }

    #[DataProvider('duplicates')]
    public function testADuplicateIsRefused(string $id, string $reference, string $cartId): void
    {
        $orders = $this->orders();
        $this->transaction()->run(static fn () => $orders->add(self::order()));

        $this->expectException($this->duplicateError());
        $this->transaction()->run(static fn () => $orders->add(self::order($id, $reference, $cartId)));
    }

    /**
     * @param list<Shortage> $shortages
     */
    private static function order(
        string $id = self::ID,
        string $reference = 'C-0001',
        string $cartId = self::CART,
        OrderStatus $status = OrderStatus::Pending,
        ?AppliedDiscount $discount = null,
        array $shortages = [],
    ): Order {
        // L'ordre des lignes n'est pas alphabétique : il doit être gardé tel quel.
        $lines = [new OrderLine('THEIERE', 'Théière', Money::ofCents(3000), 3), new OrderLine('TASSE', 'Tasse', Money::ofCents(800), 2)];
        $total = Money::ofCents(10600 - ($discount?->amount->cents ?? 0));

        return Order::restore($id, $reference, $cartId, $lines, $discount, new \DateTimeImmutable('2026-12-28 23:30:45', new \DateTimeZone('UTC')), $total, $status, $shortages);
    }
}
