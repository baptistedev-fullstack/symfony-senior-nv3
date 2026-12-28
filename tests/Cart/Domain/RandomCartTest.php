<?php

namespace App\Tests\Cart\Domain;

use App\Cart\Domain\Cart;
use App\Cart\Domain\Offer;
use App\Cart\Domain\Percentage;
use App\Cart\Domain\Pricing;
use App\Cart\Domain\PromoCode;
use App\Cart\Domain\Quantity;
use App\Cart\Domain\ThreeForTwo;
use App\Shared\Money;
use App\Shared\Refusal;
use BcMath\Number;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Des gestes au hasard, acceptés ou refusés : les invariants du panier tiennent après chacun.
 * Pour rejouer un échec : SEED=1234 composer test:domaine.
 */
final class RandomCartTest extends TestCase
{
    public function testInvariantsHoldAfterAnySequenceOfActions(): void
    {
        $seed = false === getenv('SEED') ? random_int(1, 1_000_000) : (int) getenv('SEED');
        $random = new Randomizer(new Mt19937($seed));
        $today = new \DateTimeImmutable('2026-12-28');

        $offers = [];
        for ($i = 1; $i <= 25; ++$i) {
            $offers["P$i"] = new Offer("P$i", "Produit $i", Money::ofCents($random->getInt(1, 5000)));
        }
        $code = PromoCode::restore('HASARD', Percentage::of(new Number('50')), Money::ofCents(2000), $today);
        $threeForTwo = ThreeForTwo::on(['P1', 'P2', 'P3']);
        $refused = [];

        for ($sequence = 0; $sequence < 500; ++$sequence) {
            // Une suite sur deux joue sur trois produits, pour faire monter les quantités ;
            // l'autre part d'un panier presque plein, pour atteindre la limite des produits.
            $few = 0 === $sequence % 2;
            $cart = $few ? Cart::start('id') : Cart::restore('id', array_fill_keys(array_map(static fn (int $i): string => "P$i", range(1, $random->getInt(17, 20))), 1), null, 1);
            $last = $few ? 3 : 25;

            for ($step = 0; $step < 30; ++$step) {
                $where = "SEED=$seed, suite $sequence, geste $step";
                // Parfois sans référence : une erreur du code, que le panier refuse aussi.
                $ref = 0 === $random->getInt(0, 20) ? '' : 'P'.$random->getInt(1, $last);
                $quantity = $random->getInt(0, 11);
                $before = [$cart->quantities(), $cart->code(), $cart->version()];

                try {
                    match ($random->getInt(0, 9)) {
                        0 => $cart->change($ref, Quantity::of($quantity)),
                        1 => $cart->remove($ref),
                        2 => $cart->useCode(0 === $quantity % 3 ? 'x!' : ' hasard '),
                        3 => $cart->dropCode(),
                        default => $cart->add($ref, Quantity::of($few ? $quantity : 1)),
                    };
                    $changed = [$before[0], $before[1]] !== [$cart->quantities(), $cart->code()];
                    self::assertSame($before[2] + ($changed ? 1 : 0), $cart->version(), $where);
                } catch (Refusal|\InvalidArgumentException $refusal) {
                    $refused[$refusal::class] = true;
                    self::assertSame($before, [$cart->quantities(), $cart->code(), $cart->version()], $where);
                }

                self::assertLessThanOrEqual(20, \count($cart->quantities()), $where);
                foreach ($cart->quantities() as $kept => $wanted) {
                    self::assertTrue('' !== $kept && $wanted >= 1 && $wanted <= 10, $where);
                }
                // Ce que le panier est devenu doit pouvoir se relire depuis la base.
                self::assertEquals($cart, Cart::restore($cart->id, $cart->quantities(), $cart->code(), $cart->version()), $where);

                $quote = (new Pricing())->quote($cart, $offers, null === $cart->code() ? null : $code, $threeForTwo, $today);
                $discount = $quote->discount->amount->cents ?? 0;
                self::assertSame($quote->subtotal->cents - $discount, $quote->total->cents, $where);
                self::assertGreaterThanOrEqual(0, $quote->total->cents, $where);
            }
        }

        // Des suites qui n'atteindraient aucune limite ne prouveraient rien : quantité, nombre de produits, code, référence.
        self::assertCount(4, $refused, "SEED=$seed : ".implode(', ', array_keys($refused)));
    }
}
