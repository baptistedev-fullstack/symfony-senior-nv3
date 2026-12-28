<?php

namespace App\Tests\Shared;

use App\Shared\LocalTime;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class LocalTimeTest extends TestCase
{
    #[TestWith(['2026-12-28 22:59:59 UTC', '2026-12-28'])]
    #[TestWith(['2026-12-28 23:00:00 UTC', '2026-12-29'])]
    #[TestWith(['2026-06-30 22:00:00 UTC', '2026-07-01'])]
    public function testTodayIsTheDayInParis(string $now, string $day): void
    {
        $today = LocalTime::today(new \DateTimeImmutable($now));

        self::assertSame($day.' 00:00:00 UTC', $today->format('Y-m-d H:i:s T'));
    }
}
