<?php

namespace App\Ordering\Domain\Refusal;

use App\Shared\Refusal;

/** Une commande s'annule pendant 24 heures, limite comprise. */
final class CancellationTooLate extends Refusal
{
}
