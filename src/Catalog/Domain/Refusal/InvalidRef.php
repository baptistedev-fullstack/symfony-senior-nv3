<?php

namespace App\Catalog\Domain\Refusal;

use App\Shared\Refusal;

/** La référence fait de 2 à 20 majuscules ou chiffres, et commence par une lettre. */
final class InvalidRef extends Refusal
{
}
