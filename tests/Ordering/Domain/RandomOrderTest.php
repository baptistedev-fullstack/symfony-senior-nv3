<?php

namespace App\Tests\Ordering\Domain;

use App\Ordering\Domain\AppliedDiscount;
use App\Ordering\Domain\ContradictoryAnswer;
use App\Ordering\Domain\CorruptedOrder;
use App\Ordering\Domain\Event\OrderWasCancelled;
use App\Ordering\Domain\Order;
use App\Ordering\Domain\OrderLine;
use App\Ordering\Domain\OrderStatus;
use App\Ordering\Domain\Refusal\CancellationTooLate;
use App\Ordering\Domain\Refusal\NotCancellable;
use App\Ordering\Domain\Shortage;
use App\Shared\Money;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Des réponses et des annulations au hasard, acceptées ou refusées : les invariants de la commande tiennent après chacune.
 * Pour rejouer un échec : SEED=1234 composer test:domaine.
 */
final class RandomOrderTest extends TestCase
{
    public function testInvariantsHoldAfterAnySequenceOfActions(): void
    {
        $seed = false === getenv('SEED') ? random_int(1, 1_000_000) : (int) getenv('SEED');
        $random = new Randomizer(new Mt19937($seed));
        $placedAt = new \DateTimeImmutable('2026-12-28 12:00:00 UTC');
        $refused = [];
        $reached = [];

        for ($sequence = 0; $sequence < 500; ++$sequence) {
            $lines = [];
            for ($i = $random->getInt(1, 4); $i > 0; --$i) {
                $lines[] = new OrderLine("P$i", "Produit $i", Money::ofCents($random->getInt(1, 5000)), $random->getInt(1, 10));
            }
            $discount = 0 === $sequence % 2 ? null : new AppliedDiscount('Code', Money::ofCents($random->getInt(1, $lines[0]->total()->cents)));
            $order = Order::place('id', 'C-1', 'panier', $lines, $discount, $placedAt);
            $order->pullEvents();
            $total = $order->total();
            $cancellations = 0;

            for ($step = 0; $step < 12; ++$step) {
                $where = "SEED=$seed, suite $sequence, geste $step";
                // Jusqu'à deux jours après : de part et d'autre du délai.
                $now = $placedAt->modify('+'.$random->getInt(0, 48).' hours');
                $before = [$order->status(), $order->shortages()];
                $line = $lines[$random->getInt(0, \count($lines) - 1)];
                $missing = new Shortage($line->ref, $line->quantity, $random->getInt(0, $line->quantity - 1));
                // Une réponse sur quatre ne correspond pas à la commande : autre article, autre quantité, ou manque répété.
                $answer = match ($random->getInt(0, 11)) {
                    0 => [new Shortage('ABSENT', 1, 0)],
                    1 => [new Shortage($line->ref, $line->quantity + 1, 0)],
                    2 => [$missing, $missing],
                    default => [$missing],
                };

                try {
                    match ($random->getInt(0, 2)) {
                        0 => $order->confirm(),
                        1 => $order->refuse($answer),
                        2 => $order->cancel($now),
                    };
                    // Un état ne change qu'en avançant : en attente, puis réponse, puis peut-être annulation.
                    if ($before[0] !== $order->status()) {
                        self::assertContains([$before[0], $order->status()], [
                            [OrderStatus::Pending, OrderStatus::Confirmed],
                            [OrderStatus::Pending, OrderStatus::Refused],
                            [OrderStatus::Confirmed, OrderStatus::Cancelled],
                        ], $where);
                    } else {
                        self::assertSame($before[1], $order->shortages(), $where);
                    }
                } catch (ContradictoryAnswer|CorruptedOrder|NotCancellable|CancellationTooLate $refusal) {
                    $refused[$refusal::class] = true;
                    self::assertSame($before, [$order->status(), $order->shortages()], $where);
                    self::assertSame([], (clone $order)->pullEvents(), $where);
                }

                foreach ($order->pullEvents() as $event) {
                    self::assertInstanceOf(OrderWasCancelled::class, $event, $where);
                    ++$cancellations;
                }
                self::assertSame(OrderStatus::Cancelled === $order->status() ? 1 : 0, $cancellations, $where);
                $reached[$order->status()->value] = true;

                // Ce que la commande est devenue doit pouvoir se relire depuis la base.
                $read = Order::restore($order->id, $order->reference, $order->cartId, $order->lines, $order->discount, $order->placedAt, $total, $order->status(), $order->shortages());
                self::assertTrue($total->equals($read->total()), $where);
            }
        }

        // Des suites qui n'atteindraient pas tout ne prouveraient rien.
        self::assertCount(4, $refused, "SEED=$seed : ".implode(', ', array_keys($refused)));
        self::assertCount(4, $reached, "SEED=$seed : ".implode(', ', array_keys($reached)));
    }
}
