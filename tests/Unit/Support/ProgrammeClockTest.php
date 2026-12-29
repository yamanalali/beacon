<?php

namespace Tests\Unit\Support;

use App\Support\ProgrammeClock;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class ProgrammeClockTest extends TestCase
{
    public function test_default_timezone_is_damascus(): void
    {
        config(['beacon.timezone' => 'Asia/Damascus']);
        $today = ProgrammeClock::today();
        $local = CarbonImmutable::now('Asia/Damascus')->startOfDay();

        $this->assertSame($local->toDateString(), $today->toDateString());
    }
}