<?php

namespace App\Cart\Domain;

enum DiscountKind
{
    case Code;
    case ThreeForTwo;
}
