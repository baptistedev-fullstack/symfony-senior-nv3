<?php

namespace App\Tests\Ordering\Domain;

use App\Ordering\Domain\AppliedDiscount;
use App\Ordering\Domain\ContradictoryAnswer;
use App\Ordering\Domain\CorruptedOrder;
use App\Ordering\Domain\Event\OrderWasCancelled;
use App\Ordering\Domain\Event\OrderWasPlaced;
use App\Ordering\Domain\Order;
use App\Ordering\Domain\OrderLine;
use App\Ordering\Domain\OrderStatus;
use App\Ordering\Domain\Refusal\CancellationTooLate;
use App\Ordering\Domain\Refusal\NotCancellable;
use App\Ordering\Domain\Refusal\NothingToOrder;
use App\Ordering\Domain\Shortage;
use App\Shared\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class OrderTest extends TestCase
{
    private const PLACED_AT = '2026-12-28 12:00:00 UTC';

    public function testPlacingFreezesLinesDiscountAndTotal(): void
    {
        $lines = [self::line('THEIERE', 3000, 3), self::line('TASSE', 800, 2)];
        $discount = new AppliedDiscount('Offre « 3 pour 2 »', Money::ofCents(3000));

        $order = Order::place('id', 'C-1', 'panier', $lines, $discount, self::at(self::PLACED_AT));

        self::assertSame(['id', 'C-1', 'panier'], [$order->id, $order->reference, $order->cartId]);
        self::assertSame($lines, $order->lines);
        self::assertSame($discount, $order->discount);
        self::assertEquals(self::at(self::PLACED_AT), $order->placedAt);
        self::assertSame(7600, $order->total()->cents);
        self::assertSame(OrderStatus::Pending, $order->status());
        self::assertSame([], $order->shortages());
    }

    public function testADiscountMayEqualTheSubtotal(): void
    {
        $order = Order::place('id', 'C-1', 'panier', [self::line()], new AppliedDiscount('Tout', Money::ofCents(800)), self::at(self::PLACED_AT));

        self::assertSame(0, $order->total()->cents);
    }

    public function testAnOrderWithoutLinesIsRefused(): void
    {
        $this->expectException(NothingToOrder::class);
        Order::place('id', 'C-1', 'panier', [], null, self::at(self::PLACED_AT));
    }

    public function testPlacingRefusesWhatRestoreWouldRefuse(): void
    {
        $this->expectException(CorruptedOrder::class);
        Order::place('id', 'C-1', 'panier', [self::line(), self::line()], null, self::at(self::PLACED_AT));
    }

    public function testPlacingRecordsOneEvent(): void
    {
        $lines = [self::line()];
        $order = Order::place('id', 'C-1', 'panier', $lines, null, self::at(self::PLACED_AT));

        self::assertEquals([new OrderWasPlaced('id', $lines)], $order->pullEvents());
        self::assertSame([], $order->pullEvents());
    }

    public function testARestoredOrderRecordsNothing(): void
    {
        self::assertSame([], self::order(OrderStatus::Pending)->pullEvents());
    }

    /** @return iterable<string, array{OrderStatus, string, string}> */
    public static function transitions(): iterable
    {
        yield 'en attente, confirmer' => [OrderStatus::Pending, 'confirm', 'confirmed'];
        yield 'en attente, refuser' => [OrderStatus::Pending, 'refuse', 'refused'];
        yield 'en attente, annuler' => [OrderStatus::Pending, 'cancel', NotCancellable::class];
        yield 'confirmée, confirmer' => [OrderStatus::Confirmed, 'confirm', 'confirmed'];
        yield 'confirmée, refuser' => [OrderStatus::Confirmed, 'refuse', ContradictoryAnswer::class];
        yield 'confirmée, annuler' => [OrderStatus::Confirmed, 'cancel', 'cancelled'];
        yield 'refusée, confirmer' => [OrderStatus::Refused, 'confirm', ContradictoryAnswer::class];
        yield 'refusée, refuser' => [OrderStatus::Refused, 'refuse', 'refused'];
        yield 'refusée, annuler' => [OrderStatus::Refused, 'cancel', NotCancellable::class];
        yield 'annulée, confirmer' => [OrderStatus::Cancelled, 'confirm', 'cancelled'];
        yield 'annulée, refuser' => [OrderStatus::Cancelled, 'refuse', ContradictoryAnswer::class];
        yield 'annulée, annuler' => [OrderStatus::Cancelled, 'cancel', NotCancellable::class];
    }

    #[DataProvider('transitions')]
    public function testTransitions(OrderStatus $from, string $action, string $expected): void
    {
        $order = self::order($from);
        $shortages = $order->shortages();

        try {
            match ($action) {
                'confirm' => $order->confirm(),
                // Un autre disponible que celui déjà noté : un doublon ne doit pas le remplacer.
                'refuse' => $order->refuse([new Shortage('TASSE', 2, 0)]),
                'cancel' => $order->cancel(self::at(self::PLACED_AT)),
                default => self::fail("Action inconnue : $action"),
            };
        } catch (ContradictoryAnswer|NotCancellable $refusal) {
            self::assertSame($expected, $refusal::class);
            self::assertSame($from, $order->status());
            self::assertSame($shortages, $order->shortages());
            self::assertSame([], $order->pullEvents());

            return;
        }

        self::assertSame($expected, $order->status()->value);
        if (OrderStatus::Refused === $from) {
            self::assertSame($shortages, $order->shortages());
        } else {
            self::assertCount(OrderStatus::Refused === $order->status() ? 1 : 0, $order->shortages());
        }
        self::assertEquals('cancel' === $action ? [new OrderWasCancelled('id')] : [], $order->pullEvents());
    }

    public function testARefusalWithoutAShortageIsRefused(): void
    {
        $order = self::order(OrderStatus::Pending);

        try {
            $order->refuse([]);
            self::fail('InvalidArgumentException attendue');
        } catch (\InvalidArgumentException) {
            self::assertSame(OrderStatus::Pending, $order->status());
        }
    }

    /** @return iterable<string, array{list<Shortage>}> des manques qui ne sont pas ceux d'une commande de 2 tasses et 1 théière */
    public static function foreignShortages(): iterable
    {
        yield 'article absent de la commande' => [[new Shortage('LAMPE', 9, 0)]];
        yield 'plus que la quantité commandée' => [[new Shortage('TASSE', 3, 1)]];
        yield 'moins que la quantité commandée' => [[new Shortage('TASSE', 1, 0)]];
        yield 'quantité d’un autre article' => [[new Shortage('THEIERE', 2, 1)]];
        yield 'même article deux fois' => [[new Shortage('TASSE', 2, 1), new Shortage('TASSE', 2, 0)]];
        yield 'un vrai manque, puis un étranger' => [[new Shortage('TASSE', 2, 1), new Shortage('LAMPE', 1, 0)]];
    }

    /** @param list<Shortage> $shortages */
    #[DataProvider('foreignShortages')]
    public function testAShortageBelongsToTheOrder(array $shortages): void
    {
        $known = [new Shortage('THEIERE', 1, 0)];

        foreach ([[self::restored(OrderStatus::Pending, []), []], [self::restored(OrderStatus::Refused, $known), $known]] as [$order, $before]) {
            $status = $order->status();
            try {
                $order->refuse($shortages);
                self::fail('CorruptedOrder attendu');
            } catch (CorruptedOrder) {
                self::assertSame($status, $order->status());
                self::assertSame($before, $order->shortages());
                self::assertSame([], $order->pullEvents());
            }
        }

        $this->expectException(CorruptedOrder::class);
        self::restored(OrderStatus::Refused, $shortages);
    }

    /** @param list<Shortage> $shortages */
    private static function restored(OrderStatus $status, array $shortages): Order
    {
        return Order::restore('id', 'C-1', 'panier', [self::line(quantity: 2), self::line('THEIERE')], null, self::at(self::PLACED_AT), Money::ofCents(2400), $status, $shortages);
    }

    public function testEveryLineMayBeMissing(): void
    {
        $order = Order::place('id', 'C-1', 'panier', [self::line(quantity: 2), self::line('THEIERE')], null, self::at(self::PLACED_AT));
        $shortages = [new Shortage('THEIERE', 1, 0), new Shortage('TASSE', 2, 1)];

        $order->refuse($shortages);

        self::assertSame($shortages, $order->shortages());
    }

    #[TestWith(['', 'C-1', 'panier'])]
    #[TestWith(['id', '', 'panier'])]
    #[TestWith(['id', 'C-1', ''])]
    public function testAnOrderHasAnIdentifierAReferenceAndACart(string $id, string $reference, string $cartId): void
    {
        foreach ([
            static fn (): Order => Order::place($id, $reference, $cartId, [self::line()], null, self::at(self::PLACED_AT)),
            static fn (): Order => Order::restore($id, $reference, $cartId, [self::line()], null, self::at(self::PLACED_AT), Money::ofCents(800), OrderStatus::Pending, []),
        ] as $forge) {
            try {
                $forge();
                self::fail('CorruptedOrder attendu');
            } catch (CorruptedOrder) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /** Une référence PHP gardée sur une case d'un tableau permettrait de changer la commande sans passer par elle. */
    public function testTheCallerKeepsNoHoldOnAnOrder(): void
    {
        $line = $bought = self::line(quantity: 2);
        $lines = [&$line];
        $shortage = $missing = new Shortage('TASSE', 2, 1);
        $shortages = [&$shortage];

        $placed = Order::place('id', 'C-1', 'panier', $lines, null, self::at(self::PLACED_AT));
        $placed->refuse($shortages);
        $event = new OrderWasPlaced('id', $lines);
        $restored = Order::restore('id', 'C-1', 'panier', $lines, null, self::at(self::PLACED_AT), Money::ofCents(1600), OrderStatus::Refused, $shortages);
        $line = self::line('LAMPE');
        $shortage = new Shortage('LAMPE', 9, 0);

        foreach ([$placed, $restored] as $order) {
            self::assertSame([$bought], $order->lines);
            self::assertSame([$missing], $order->shortages());
        }
        self::assertSame([$bought], $event->lines);
        self::assertEquals([$event], $placed->pullEvents());
    }

    public function testALateDuplicateAnswerKeepsTheOrderCancelled(): void
    {
        $order = Order::place('id', 'C-1', 'panier', [self::line()], null, self::at(self::PLACED_AT));
        $order->confirm();
        $order->cancel(self::at(self::PLACED_AT));
        $order->pullEvents();

        $order->confirm();

        self::assertSame(OrderStatus::Cancelled, $order->status());
        self::assertSame([], $order->pullEvents());
    }

    /** @return iterable<string, array{string, bool}> */
    public static function delays(): iterable
    {
        yield 'tout de suite' => ['+0 seconds', true];
        yield '24 h 00 min 00 s' => ['+24 hours', true];
        yield 'une seconde de plus' => ['+24 hours +1 second', false];
        yield 'une microseconde de plus' => ['+24 hours +1 microsecond', false];
    }

    #[DataProvider('delays')]
    public function testCancellationDelay(string $after, bool $accepted): void
    {
        $order = self::order(OrderStatus::Confirmed);
        $now = self::at(self::PLACED_AT)->modify($after);

        self::assertSame($accepted, $order->canBeCancelled($now));
        try {
            $order->cancel($now);
            self::assertTrue($accepted, 'CancellationTooLate attendu');
            self::assertSame(OrderStatus::Cancelled, $order->status());
        } catch (CancellationTooLate) {
            self::assertFalse($accepted);
            self::assertSame(OrderStatus::Confirmed, $order->status());
            self::assertSame([], $order->pullEvents());
        }
    }

    /** La nuit du passage à l'heure d'été : 24 heures réelles, pas le même horaire le lendemain. */
    #[TestWith(['2027-03-28 13:00:00', true])]
    #[TestWith(['2027-03-28 13:00:01', false])]
    public function testTheDelayCountsRealHours(string $now, bool $accepted): void
    {
        $paris = new \DateTimeZone('Europe/Paris');
        $order = Order::restore('id', 'C-1', 'panier', [self::line()], null, new \DateTimeImmutable('2027-03-27 12:00:00', $paris), Money::ofCents(800), OrderStatus::Confirmed, []);

        self::assertSame($accepted, $order->canBeCancelled(new \DateTimeImmutable($now, $paris)));
    }

    #[TestWith([OrderStatus::Pending])]
    #[TestWith([OrderStatus::Refused])]
    #[TestWith([OrderStatus::Cancelled])]
    public function testOnlyAConfirmedOrderCanBeCancelled(OrderStatus $status): void
    {
        self::assertFalse(self::order($status)->canBeCancelled(self::at(self::PLACED_AT)));
    }

    /** @return iterable<string, array{list<OrderLine>, ?AppliedDiscount, int, OrderStatus, list<Shortage>}> */
    public static function corruptedOrders(): iterable
    {
        $lines = [self::line()];
        $shortages = [new Shortage('TASSE', 1, 0)];

        yield 'aucune ligne' => [[], null, 0, OrderStatus::Pending, []];
        yield 'produit en double' => [[self::line(), self::line()], null, 1600, OrderStatus::Pending, []];
        yield 'remise plus forte que le sous-total' => [$lines, new AppliedDiscount('Trop', Money::ofCents(801)), 0, OrderStatus::Pending, []];
        yield 'total trop grand' => [$lines, null, 801, OrderStatus::Pending, []];
        yield 'total sans la remise' => [$lines, new AppliedDiscount('Code', Money::ofCents(100)), 800, OrderStatus::Pending, []];
        yield 'refusée sans manque' => [$lines, null, 800, OrderStatus::Refused, []];
        yield 'en attente avec un manque' => [$lines, null, 800, OrderStatus::Pending, $shortages];
        yield 'confirmée avec un manque' => [$lines, null, 800, OrderStatus::Confirmed, $shortages];
        yield 'annulée avec un manque' => [$lines, null, 800, OrderStatus::Cancelled, $shortages];
    }

    /**
     * @param list<OrderLine> $lines
     * @param list<Shortage>  $shortages
     */
    #[DataProvider('corruptedOrders')]
    public function testRestoreRefusesACorruptedOrder(array $lines, ?AppliedDiscount $discount, int $total, OrderStatus $status, array $shortages): void
    {
        $this->expectException(CorruptedOrder::class);
        Order::restore('id', 'C-1', 'panier', $lines, $discount, self::at(self::PLACED_AT), Money::ofCents($total), $status, $shortages);
    }

    public function testARestoredOrderKeepsItsState(): void
    {
        $shortages = [new Shortage('TASSE', 2, 1)];

        $order = Order::restore('id', 'C-1', 'panier', [self::line('TASSE', 800, 2)], new AppliedDiscount('Code', Money::ofCents(100)), self::at(self::PLACED_AT), Money::ofCents(1500), OrderStatus::Refused, $shortages);

        self::assertSame(1500, $order->total()->cents);
        self::assertSame(OrderStatus::Refused, $order->status());
        self::assertSame($shortages, $order->shortages());
    }

    #[TestWith(['', 'Tasse', 800, 1])]
    #[TestWith(['TASSE', '', 800, 1])]
    #[TestWith(['TASSE', 'Tasse', 0, 1])]
    #[TestWith(['TASSE', 'Tasse', 800, 0])]
    #[TestWith(['TASSE', 'Tasse', 800, 11])]
    public function testAnInvalidLineCannotBeBuilt(string $ref, string $name, int $cents, int $quantity): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new OrderLine($ref, $name, Money::ofCents($cents), $quantity);
    }

    public function testLineLimitsAndTotal(): void
    {
        self::assertSame(1, (new OrderLine('BILLE', 'Bille', Money::ofCents(1), 1))->total()->cents);
        self::assertSame(8000, (new OrderLine('TASSE', 'Tasse', Money::ofCents(800), 10))->total()->cents);
    }

    #[TestWith(['', 100])]
    #[TestWith(['Code', 0])]
    public function testAnInvalidDiscountCannotBeBuilt(string $label, int $cents): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new AppliedDiscount($label, Money::ofCents($cents));
    }

    public function testOneCentIsADiscount(): void
    {
        self::assertSame(1, (new AppliedDiscount('Code', Money::ofCents(1)))->amount->cents);
    }

    #[TestWith(['', 1, 0])]
    #[TestWith(['TASSE', 0, 0])]
    #[TestWith(['TASSE', 2, -1])]
    #[TestWith(['TASSE', 2, 2])]
    public function testAnInvalidShortageCannotBeBuilt(string $ref, int $wanted, int $available): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Shortage($ref, $wanted, $available);
    }

    public function testEventsHoldWhatTheyAnnounce(): void
    {
        foreach ([
            static fn (): object => new OrderWasPlaced('', [self::line()]),
            static fn (): object => new OrderWasPlaced('id', []),
            static fn (): object => new OrderWasPlaced('id', [self::line(), self::line()]),
            static fn (): object => new OrderWasCancelled(''),
        ] as $label => $forge) {
            try {
                $forge();
                self::fail("Événement $label accepté");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    private static function order(OrderStatus $status): Order
    {
        $shortages = OrderStatus::Refused === $status ? [new Shortage('TASSE', 2, 1)] : [];

        return Order::restore('id', 'C-1', 'panier', [self::line(quantity: 2)], null, self::at(self::PLACED_AT), Money::ofCents(1600), $status, $shortages);
    }

    private static function line(string $ref = 'TASSE', int $cents = 800, int $quantity = 1): OrderLine
    {
        return new OrderLine($ref, 'Article', Money::ofCents($cents), $quantity);
    }

    private static function at(string $instant): \DateTimeImmutable
    {
        return new \DateTimeImmutable($instant);
    }
}
