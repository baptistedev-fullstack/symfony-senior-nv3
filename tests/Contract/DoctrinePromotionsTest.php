<?php

namespace App\Tests\Contract;

use App\Cart\Application\Promotions;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrinePromotionsTest extends KernelTestCase
{
    use DoctrineAdapter;
    use PromotionsContract;

    private function promotions(): Promotions
    {
        return $this->ports()->promotions;
    }
}
