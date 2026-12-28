<?php

namespace App\Cart\Infrastructure\Persistence;

use App\Cart\Domain\ThreeForTwo;

final readonly class ThreeForTwoTranslator
{
    public function toDomain(ThreeForTwoRecord $record): ThreeForTwo
    {
        return ThreeForTwo::on($record->refs);
    }

    public function copy(ThreeForTwo $offer, ThreeForTwoRecord $record): void
    {
        $record->refs = $offer->refs;
    }
}
