<?php

namespace App\Cart\Domain;

/** Ce que devient le code saisi, pour le dire à la personne. */
enum CodeStatus
{
    case None;
    case Applied;
    /** L'offre « 3 pour 2 » est au moins aussi avantageuse. */
    case Beaten;
    case BelowMinimum;
    case Expired;
}
