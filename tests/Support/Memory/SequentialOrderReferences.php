<?php

namespace App\Tests\Support\Memory;

use App\Ordering\Application\OrderReferences;

final class SequentialOrderReferences implements OrderReferences
{
    private int $ids = 0;

    private int $references = 0;

    public function id(): string
    {
        return \sprintf('0192f000-0000-7000-8000-%012d', ++$this->ids);
    }

    public function reference(): string
    {
        return \sprintf('C-%04d', ++$this->references);
    }
}
