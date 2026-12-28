<?php

namespace App\Tests\Contract;

use App\Cart\Application\Carts;
use App\Cart\Domain\Cart;
use App\Cart\Domain\Quantity;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineCartsTest extends KernelTestCase
{
    use CartsContract;
    use DoctrineAdapter;

    /**
     * @param array<string, int> $expected
     */
    #[TestWith(['UPDATE cart.cart_line SET quantity = 7', ['TASSE' => 7]])]
    #[TestWith(['DELETE FROM cart.cart_line', []])]
    public function testACartIsAlwaysReadAgain(string $change, array $expected): void
    {
        $carts = $this->carts();
        $this->change($carts, self::FIRST, static fn (Cart $cart) => $cart->add('TASSE', Quantity::of(1)));

        $this->transaction()->run(function () use ($carts, $change, $expected): void {
            self::assertSame(['TASSE' => 1], $carts->find(self::FIRST)?->quantities());
            $this->changeElsewhere($change);
            $this->changeElsewhere('UPDATE cart.cart SET version = 9');

            foreach ([$carts->find(self::FIRST), $carts->getForChange(self::FIRST)] as $cart) {
                self::assertSame($expected, $cart?->quantities());
                self::assertSame(9, $cart->version());
            }
        });
    }

    private function carts(): Carts
    {
        return $this->ports()->carts;
    }
}
