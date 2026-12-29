<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/** Business-facing calendar (dashboards, reminders, default report periods). */
final class ProgrammeClock
{
    public static function timezone(): string
    {
        return (string) config('beacon.timezone', 'Asia/Damascus');
    }

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(self::timezone())->startOfDay();
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::timezone());
    }
}