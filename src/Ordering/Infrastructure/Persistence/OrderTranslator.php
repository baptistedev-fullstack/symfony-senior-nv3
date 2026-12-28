<?php

namespace App\Ordering\Infrastructure\Persistence;

use App\Ordering\Domain\AppliedDiscount;
use App\Ordering\Domain\Order;
use App\Ordering\Domain\OrderLine;
use App\Ordering\Domain\Shortage;
use App\Shared\Money;

final readonly class OrderTranslator
{
    public function toDomain(OrderRecord $record): Order
    {
        $lines = [];
        foreach ($record->lines as $line) {
            $lines[] = new OrderLine($line->ref, $line->name, Money::ofCents($line->cents), $line->quantity);
        }

        return Order::restore(
            $record->id,
            $record->reference,
            $record->cartId,
            $lines,
            null === $record->discountLabel ? null : new AppliedDiscount($record->discountLabel, Money::ofCents($record->discountCents ?? 0)),
            $record->placedAt,
            Money::ofCents($record->totalCents),
            $record->status,
            array_map(static fn (array $shortage): Shortage => new Shortage(...$shortage), $record->shortages),
        );
    }

    public function copy(Order $order, OrderRecord $record): void
    {
        $record->id = $order->id;
        $record->reference = $order->reference;
        $record->cartId = $order->cartId;
        $record->placedAt = $order->placedAt;
        $record->discountLabel = $order->discount?->label;
        $record->discountCents = $order->discount?->amount->cents;
        $record->totalCents = $order->total()->cents;
        $record->status = $order->status();
        $record->shortages = array_map(static fn (Shortage $shortage): array => ['ref' => $shortage->ref, 'wanted' => $shortage->wanted, 'available' => $shortage->available], $order->shortages());

        // Aucune ligne à retirer : elles sont figées dès la commande.
        foreach ($order->lines as $position => $line) {
            $lineRecord = $record->lines->get($line->ref) ?? new OrderLineRecord();
            $lineRecord->order = $record;
            $lineRecord->ref = $line->ref;
            $lineRecord->name = $line->name;
            $lineRecord->cents = $line->unitPrice->cents;
            $lineRecord->quantity = $line->quantity;
            $lineRecord->position = $position;
            $record->lines->set($line->ref, $lineRecord);
        }
    }
}
