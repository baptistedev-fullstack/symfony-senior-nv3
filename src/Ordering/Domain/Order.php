<?php

namespace App\Ordering\Domain;

use App\Ordering\Domain\Event\OrderWasCancelled;
use App\Ordering\Domain\Event\OrderWasPlaced;
use App\Ordering\Domain\Refusal\CancellationTooLate;
use App\Ordering\Domain\Refusal\NotCancellable;
use App\Ordering\Domain\Refusal\NothingToOrder;
use App\Shared\Money;

/**
 * Une commande : des lignes et un total figés, et un état qui n'avance que dans un sens.
 *
 * La réponse du stock arrive par une file : elle peut être reçue deux fois, ou après une annulation.
 */
final class Order
{
    private const CANCELLATION_DELAY = 'PT24H';

    /** @var list<OrderLine> */
    public readonly array $lines;

    private readonly Money $total;

    /** @var list<Shortage> */
    private array $shortages;

    /** @var list<object> */
    private array $events = [];

    /**
     * @param list<OrderLine> $lines
     * @param list<Shortage>  $shortages
     */
    private function __construct(
        public readonly string $id,
        public readonly string $reference,
        public readonly string $cartId,
        array $lines,
        public readonly ?AppliedDiscount $discount,
        public readonly \DateTimeImmutable $placedAt,
        private OrderStatus $status,
        array $shortages,
    ) {
        if ('' === $id || '' === $reference || '' === $cartId) {
            throw new CorruptedOrder('Une commande a un identifiant, une référence et un panier.');
        }
        if ([] === $lines) {
            throw new CorruptedOrder('Une commande a au moins une ligne.');
        }
        $refs = array_map(static fn (OrderLine $line): string => $line->ref, $lines);
        if (\count(array_unique($refs)) !== \count($refs)) {
            throw new CorruptedOrder('Un produit tient sur une seule ligne.');
        }
        $subtotal = Money::ofCents(0);
        foreach ($lines as $line) {
            $subtotal = $subtotal->plus($line->total());
        }
        if (null !== $discount && $subtotal->isLessThan($discount->amount)) {
            throw new CorruptedOrder('La remise dépasse le sous-total.');
        }
        if ((OrderStatus::Refused === $status) !== ([] !== $shortages)) {
            throw new CorruptedOrder('Seule une commande refusée a des manques, et elle en a toujours.');
        }

        // Recopiées : une référence PHP gardée par l'appelant changerait la commande sans passer par elle.
        $this->lines = array_map(static fn (OrderLine $line): OrderLine => $line, $lines);
        $this->shortages = $this->shortagesOfLines($shortages);
        $this->total = null === $discount ? $subtotal : $subtotal->minus($discount->amount);
    }

    /**
     * @param list<OrderLine> $lines
     */
    public static function place(string $id, string $reference, string $cartId, array $lines, ?AppliedDiscount $discount, \DateTimeImmutable $now): self
    {
        if ([] === $lines) {
            throw new NothingToOrder();
        }

        $order = new self($id, $reference, $cartId, $lines, $discount, $now, OrderStatus::Pending, []);
        $order->events[] = new OrderWasPlaced($id, $lines);

        return $order;
    }

    /**
     * Relit une commande enregistrée : ses invariants sont revérifiés, et le total relu doit être le bon.
     *
     * @param list<OrderLine> $lines
     * @param list<Shortage>  $shortages
     */
    public static function restore(string $id, string $reference, string $cartId, array $lines, ?AppliedDiscount $discount, \DateTimeImmutable $placedAt, Money $total, OrderStatus $status, array $shortages): self
    {
        $order = new self($id, $reference, $cartId, $lines, $discount, $placedAt, $status, $shortages);
        if (!$order->total->equals($total)) {
            throw new CorruptedOrder('Le total n\'est pas celui des lignes moins la remise.');
        }

        return $order;
    }

    public function confirm(): void
    {
        if (OrderStatus::Refused === $this->status) {
            throw new ContradictoryAnswer();
        }
        // Déjà confirmée, voire annulée depuis : un doublon ne change rien.
        if (OrderStatus::Pending === $this->status) {
            $this->status = OrderStatus::Confirmed;
        }
    }

    /**
     * @param list<Shortage> $shortages
     */
    public function refuse(array $shortages): void
    {
        if ([] === $shortages) {
            throw new \InvalidArgumentException('Un refus dit ce qui manque.');
        }
        $shortages = $this->shortagesOfLines($shortages);
        if (OrderStatus::Refused === $this->status) {
            return;
        }
        if (OrderStatus::Pending !== $this->status) {
            throw new ContradictoryAnswer();
        }

        $this->status = OrderStatus::Refused;
        $this->shortages = $shortages;
    }

    public function cancel(\DateTimeImmutable $now): void
    {
        if (OrderStatus::Confirmed !== $this->status) {
            throw new NotCancellable();
        }
        if (!$this->canBeCancelled($now)) {
            throw new CancellationTooLate();
        }

        $this->status = OrderStatus::Cancelled;
        $this->events[] = new OrderWasCancelled($this->id);
    }

    public function canBeCancelled(\DateTimeImmutable $now): bool
    {
        // En UTC, 24 heures durent toujours 24 heures, même la nuit d'un changement d'heure.
        $deadline = $this->placedAt->setTimezone(new \DateTimeZone('UTC'))->add(new \DateInterval(self::CANCELLATION_DELAY));

        return OrderStatus::Confirmed === $this->status && $now <= $deadline;
    }

    public function total(): Money
    {
        return $this->total;
    }

    public function status(): OrderStatus
    {
        return $this->status;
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

    /**
     * Un manque désigne un produit commandé, avec la quantité commandée, et une seule fois.
     *
     * @param list<Shortage> $shortages
     *
     * @return list<Shortage>
     */
    private function shortagesOfLines(array $shortages): array
    {
        $ordered = array_column($this->lines, 'quantity', 'ref');
        $checked = [];
        foreach ($shortages as $shortage) {
            if (($ordered[$shortage->ref] ?? null) !== $shortage->wanted) {
                throw new CorruptedOrder('Un manque ne correspond pas à la commande.');
            }
            unset($ordered[$shortage->ref]);
            $checked[] = $shortage;
        }

        return $checked;
    }
}
