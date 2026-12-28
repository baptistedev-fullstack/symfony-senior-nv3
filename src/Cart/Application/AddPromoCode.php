<?php

namespace App\Cart\Application;

use App\Cart\Application\Refusal\CodeAlreadyExists;
use App\Cart\Domain\Percentage;
use App\Cart\Domain\PromoCode;
use App\Shared\LocalTime;
use App\Shared\Money;
use App\Shared\Transaction;
use Psr\Clock\ClockInterface;

final readonly class AddPromoCode
{
    public function __construct(
        private Promotions $promotions,
        private Transaction $transaction,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(string $code, Percentage $percentage, Money $minimum, \DateTimeImmutable $lastDay): void
    {
        $promoCode = PromoCode::create($code, $percentage, $minimum, $lastDay, LocalTime::today($this->clock->now()));

        $this->transaction->run(function () use ($promoCode): void {
            if (null !== $this->promotions->code($promoCode->code)) {
                throw new CodeAlreadyExists();
            }
            $this->promotions->addCode($promoCode);
        });
    }
}
