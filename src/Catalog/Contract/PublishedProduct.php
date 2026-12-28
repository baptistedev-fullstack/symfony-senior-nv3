<?php

namespace App\Catalog\Contract;

final readonly class PublishedProduct
{
    public function __construct(
        public string $ref,
        public string $name,
        public int $cents,
    ) {
    }
}
