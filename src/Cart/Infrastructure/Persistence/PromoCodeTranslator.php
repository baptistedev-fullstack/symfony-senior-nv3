<?php

namespace App\Cart\Infrastructure\Persistence;

use App\Cart\Domain\Percentage;
use App\Cart\Domain\PromoCode;
use App\Shared\Money;

final readonly class PromoCodeTranslator
{
    public function toDomain(PromoCodeRecord $record): PromoCode
    {
        return PromoCode::restore($record->code, Percentage::of($record->percentage), Money::ofCents($record->minimumCents), $record->lastDay);
    }

    public function copy(PromoCode $code, PromoCodeRecord $record): void
    {
        $record->code = $code->code;
        $record->percentage = $code->percentage->value;
        $record->minimumCents = $code->minimum->cents;
        $record->lastDay = $code->lastDay;
    }
}
