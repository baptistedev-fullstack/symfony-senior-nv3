<?php

namespace App\Cart\Infrastructure;

use App\Cart\Application\Promotions;
use App\Cart\Domain\Percentage;
use App\Cart\Domain\PromoCode;
use App\Cart\Domain\ThreeForTwo;
use App\Platform\ShopInstaller;
use App\Shared\LocalTime;
use App\Shared\Money;
use BcMath\Number;
use Psr\Clock\ClockInterface;

final readonly class CartInstaller implements ShopInstaller
{
    public function __construct(
        private Promotions $promotions,
        private ClockInterface $clock,
    ) {
    }

    public function install(): void
    {
        if (null === $this->promotions->threeForTwo()) {
            $this->promotions->replaceThreeForTwo(ThreeForTwo::on(['THEIERE', 'TASSE']));
        }
        if (null === $this->promotions->code('BIENVENUE')) {
            $today = LocalTime::today($this->clock->now());
            $this->promotions->addCode(PromoCode::create('BIENVENUE', Percentage::of(new Number(10)), Money::ofCents(5000), $today->modify('+1 year'), $today));
        }
    }
}
