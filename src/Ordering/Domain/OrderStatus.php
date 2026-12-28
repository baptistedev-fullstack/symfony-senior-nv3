<?php

namespace App\Ordering\Domain;

enum OrderStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Refused = 'refused';
    case Cancelled = 'cancelled';
}
