<?php

namespace App\Tests\Contract;

use App\Ordering\Application\Orders;
use App\Ordering\Domain\OrderStatus;
use Doctrine\ORM\TransactionRequiredException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineOrdersTest extends KernelTestCase
{
    use DoctrineAdapter;
    use OrdersContract;

    public function testALockedOrderIsReadAgain(): void
    {
        $orders = $this->orders();
        $this->transaction()->run(static fn () => $orders->add(self::order()));

        $order = $this->transaction()->run(function () use ($orders) {
            self::assertSame(OrderStatus::Pending, $orders->byReference('C-0001')?->status());
            $this->changeElsewhere("UPDATE ordering.purchase SET status = 'confirmed'");

            return $orders->getForChange(self::ID);
        });

        self::assertSame(OrderStatus::Confirmed, $order?->status());
    }

    public function testACartCannotBeLockedOutsideATransaction(): void
    {
        $this->expectException(TransactionRequiredException::class);
        $this->orders()->ofCart(self::CART);
    }

    private function orders(): Orders
    {
        return $this->ports()->orders;
    }
}
