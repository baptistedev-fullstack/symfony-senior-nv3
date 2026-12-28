<?php

namespace App\Stock\Domain;

use App\Stock\Domain\Event\StockWasRefused;
use App\Stock\Domain\Event\StockWasReserved;

/**
 * La réponse du stock à une commande, une seule : acceptée ou refusée, puis rendue si la commande est annulée.
 */
final class Reservation
{
    private const MAX_QUANTITY = 10;

    /** @var list<object> */
    private array $events = [];

    /**
     * @param array<string, int> $quantities
     * @param list<Shortage>     $shortages
     */
    private function __construct(
        public readonly string $orderId,
        private readonly array $quantities,
        private ReservationStatus $status,
        private readonly array $shortages,
    ) {
        if ('' === $orderId || [] === $quantities || min($quantities) < 1 || max($quantities) > self::MAX_QUANTITY) {
            throw new \InvalidArgumentException('Une réservation désigne une commande et de 1 à '.self::MAX_QUANTITY.' exemplaires par produit.');
        }
        if ((ReservationStatus::Refused === $status) !== ([] !== $shortages)) {
            throw new \InvalidArgumentException('Seule une réservation refusée a des manques, et elle en a toujours.');
        }
    }

    /**
     * @param array<string, int> $quantities
     */
    public static function accepted(string $orderId, array $quantities): self
    {
        $reservation = new self($orderId, $quantities, ReservationStatus::Accepted, []);
        $reservation->events[] = new StockWasReserved($orderId);

        return $reservation;
    }

    /**
     * @param array<string, int> $quantities
     * @param list<Shortage>     $shortages
     */
    public static function refused(string $orderId, array $quantities, array $shortages): self
    {
        $reservation = new self($orderId, $quantities, ReservationStatus::Refused, $shortages);
        $reservation->events[] = new StockWasRefused($orderId, $shortages);

        return $reservation;
    }

    /**
     * @param array<string, int> $quantities
     * @param list<Shortage>     $shortages
     */
    public static function restore(string $orderId, array $quantities, ReservationStatus $status, array $shortages): self
    {
        return new self($orderId, $quantities, $status, $shortages);
    }

    /**
     * Vrai la première fois seulement : les articles ne sont rendus qu'une fois.
     */
    public function release(): bool
    {
        if (ReservationStatus::Refused === $this->status) {
            throw new \DomainException('Une réservation refusée n\'a rien à rendre.');
        }
        if (ReservationStatus::Released === $this->status) {
            return false;
        }

        $this->status = ReservationStatus::Released;

        return true;
    }

    public function status(): ReservationStatus
    {
        return $this->status;
    }

    /**
     * @return array<string, int>
     */
    public function quantities(): array
    {
        return $this->quantities;
    }

    /**
     * @return list<Shortage>
     */
    public function shortages(): array
    {
        return $this->shortages;
    }

    /**
     * Rend les événements enregistrés, une seule fois.
     *
     * @return list<object>
     */
    public function pullEvents(): array
    {
        $events = $this->events;
        $this->events = [];

        return $events;
    }
}
