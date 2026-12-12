<?php

namespace App\Modules\ServiceTime\Services;

use Carbon\CarbonImmutable;

final class Timing
{
    public static function instant(mixed $value): ?CarbonImmutable
    {
        return $value === null ? null : CarbonImmutable::parse($value, 'UTC')->utc()->startOfSecond();
    }

    public static function elapsed(CarbonImmutable $start, CarbonImmutable $end): ?int
    {
        $seconds = $end->getTimestamp() - $start->getTimestamp();

        return $seconds < 0 ? null : $seconds;
    }

    public static function delay(int $elapsed, ?int $target): ?int
    {
        return $target === null ? null : max(0, $elapsed - $target);
    }
}
