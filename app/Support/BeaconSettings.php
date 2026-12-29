<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BeaconSettings
{
    public static function get(string $key, ?string $default = null): ?string
    {
        if (! Schema::hasTable('beacon_settings')) {
            return $default;
        }

        $value = DB::table('beacon_settings')->where('key', $key)->value('value');

        return $value === null ? $default : (string) $value;
    }

    public static function put(string $key, ?string $value): void
    {
        DB::table('beacon_settings')->updateOrInsert(
            ['key' => $key],
            ['value' => $value, 'updated_at' => now(), 'created_at' => now()],
        );
    }

    public static function referralSummaryMonths(): int
    {
        $months = (int) self::get('referral_summary_months', '12');

        return in_array($months, [3, 6, 12], true) ? $months : 12;
    }
}
