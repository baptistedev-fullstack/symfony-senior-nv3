<?php

namespace App\Stock\Domain;

enum ReservationStatus: string
{
    case Accepted = 'accepted';
    case Refused = 'refused';
    case Released = 'released';
}
