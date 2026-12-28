<?php

namespace App\Cart\Contract;

final readonly class QuotedLine
{
    public function __construct(
        public string $ref,
        public string $name,
        public int $unitCents,
        public int $quantity,
    ) {
    }
}
