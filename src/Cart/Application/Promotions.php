<?php

namespace App\Cart\Application;

use App\Cart\Domain\PromoCode;
use App\Cart\Domain\ThreeForTwo;

interface Promotions
{
    /** @param string $code tel que PromoCode::normalize() le lit */
    public function code(string $code): ?PromoCode;

    public function threeForTwo(): ?ThreeForTwo;

    public function addCode(PromoCode $code): void;

    /** Il n'y a qu'une offre « 3 pour 2 » : la nouvelle prend la place de l'ancienne. */
    public function replaceThreeForTwo(ThreeForTwo $offer): void;
}
