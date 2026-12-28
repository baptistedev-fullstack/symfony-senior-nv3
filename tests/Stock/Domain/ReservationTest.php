<?php

namespace App\Tests\Stock\Domain;

use App\Stock\Domain\Event\StockWasRefused;
use App\Stock\Domain\Event\StockWasReserved;
use App\Stock\Domain\Reservation;
use App\Stock\Domain\ReservationStatus;
use App\Stock\Domain\Shortage;
use App\Stock\Domain\StockItem;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ReservationTest extends TestCase
{
    public function testAnAcceptedReservationRecordsOneEvent(): void
    {
        $reservation = Reservation::accepted('commande', ['TASSE' => 2]);

        self::assertSame('commande', $reservation->orderId);
        self::assertSame(ReservationStatus::Accepted, $reservation->status());
        self::assertSame(['TASSE' => 2], $reservation->quantities());
        self::assertSame([], $reservation->shortages());
        self::assertEquals([new StockWasReserved('commande')], $reservation->pullEvents());
        self::assertSame([], $reservation->pullEvents());
    }

    public function testARefusedReservationRecordsItsShortages(): void
    {
        $shortages = [new Shortage('TASSE', 2, 1)];

        $reservation = Reservation::refused('commande', ['TASSE' => 2], $shortages);

        self::assertSame(ReservationStatus::Refused, $reservation->status());
        self::assertSame($shortages, $reservation->shortages());
        self::assertEquals([new StockWasRefused('commande', $shortages)], $reservation->pullEvents());
        self::assertSame([], $reservation->pullEvents());
    }

    public function testReleasingTwiceGivesBackOnce(): void
    {
        $item = StockItem::open('TASSE', 3);
        $reservation = Reservation::restore('commande', ['TASSE' => 2], ReservationStatus::Accepted, []);

        foreach ([true, false] as $first) {
            self::assertSame($first, $released = $reservation->release());
            if ($released) {
                $item->giveBack($reservation->quantities()['TASSE']);
            }
        }

        self::assertSame(5, $item->available());
        self::assertSame(ReservationStatus::Released, $reservation->status());
        self::assertSame([], $reservation->pullEvents());
    }

    public function testARefusedReservationCannotBeReleased(): void
    {
        $reservation = Reservation::refused('commande', ['TASSE' => 2], [new Shortage('TASSE', 2, 1)]);
        $reservation->pullEvents();

        try {
            $reservation->release();
            self::fail('DomainException attendue');
        } catch (\DomainException) {
            self::assertSame(ReservationStatus::Refused, $reservation->status());
            self::assertSame([], $reservation->pullEvents());
        }
    }

    /** @return iterable<string, array{string, array<string, int>, ReservationStatus, list<Shortage>}> */
    public static function corrupted(): iterable
    {
        $shortages = [new Shortage('TASSE', 2, 1)];

        yield 'sans commande' => ['', ['TASSE' => 2], ReservationStatus::Accepted, []];
        yield 'sans article' => ['commande', [], ReservationStatus::Accepted, []];
        yield 'quantité nulle' => ['commande', ['TASSE' => 0], ReservationStatus::Accepted, []];
        yield 'onze exemplaires' => ['commande', ['THEIERE' => 1, 'TASSE' => 11], ReservationStatus::Accepted, []];
        yield 'refusée sans manque' => ['commande', ['TASSE' => 2], ReservationStatus::Refused, []];
        yield 'acceptée avec un manque' => ['commande', ['TASSE' => 2], ReservationStatus::Accepted, $shortages];
        yield 'rendue avec un manque' => ['commande', ['TASSE' => 2], ReservationStatus::Released, $shortages];
    }

    /**
     * @param array<string, int> $quantities
     * @param list<Shortage>     $shortages
     */
    #[DataProvider('corrupted')]
    public function testRestoreRefusesAnImpossibleReservation(string $orderId, array $quantities, ReservationStatus $status, array $shortages): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Reservation::restore($orderId, $quantities, $status, $shortages);
    }

    public function testAReservationHoldsUpToTenOfEachProduct(): void
    {
        $quantities = ['TASSE' => 1, 'THEIERE' => 10];

        self::assertSame($quantities, Reservation::restore('commande', $quantities, ReservationStatus::Accepted, [])->quantities());
    }

    public function testARestoredReservationRecordsNothing(): void
    {
        self::assertSame([], Reservation::restore('commande', ['TASSE' => 1], ReservationStatus::Released, [])->pullEvents());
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
            static fn (): object => new StockWasReserved(''),
            static fn (): object => new StockWasRefused('', [new Shortage('TASSE', 1, 0)]),
            static fn (): object => new StockWasRefused('commande', []),
        ] as $label => $forge) {
            try {
                $forge();
                self::fail("Événement $label accepté");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
