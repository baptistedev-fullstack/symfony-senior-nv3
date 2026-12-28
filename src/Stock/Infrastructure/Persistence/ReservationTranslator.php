<?php

namespace App\Stock\Infrastructure\Persistence;

use App\Stock\Domain\Reservation;
use App\Stock\Domain\Shortage;

final readonly class ReservationTranslator
{
    public function toDomain(ReservationRecord $record): Reservation
    {
        return Reservation::restore(
            $record->orderId,
            $record->quantities,
            $record->status,
            array_map(static fn (array $shortage): Shortage => new Shortage(...$shortage), $record->shortages),
        );
    }

    public function copy(Reservation $reservation, ReservationRecord $record): void
    {
        $record->orderId = $reservation->orderId;
        $record->quantities = $reservation->quantities();
        $record->status = $reservation->status();
        $record->shortages = array_map(static fn (Shortage $shortage): array => ['ref' => $shortage->ref, 'wanted' => $shortage->wanted, 'available' => $shortage->available], $reservation->shortages());
    }
}
