<?php

namespace App\Ordering\Domain\Refusal;

use App\Shared\Refusal;

/** Seule une commande confirmée s'annule. */
final class NotCancellable extends Refusal
{
}
