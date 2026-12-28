<?php

namespace App\Ordering\Application\Refusal;

use App\Shared\Money;
use App\Shared\Refusal;

/** Le panier ou un prix a changé depuis l'affichage : la personne doit revoir avant de commander. */
final class CartChanged extends Refusal
{
    public function __construct(public readonly Money $total)
    {
        parent::__construct();
    }
}
