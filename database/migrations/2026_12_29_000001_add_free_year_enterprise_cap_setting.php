<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('beacon_settings')) {
            return;
        }

        $now = now();
        DB::table('beacon_settings')->insertOrIgnore([
            'key' => 'free_year_enterprise_cap',
            'value' => '200',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('beacon_settings')) {
            return;
        }

        DB::table('beacon_settings')->where('key', 'free_year_enterprise_cap')->delete();
    }
};