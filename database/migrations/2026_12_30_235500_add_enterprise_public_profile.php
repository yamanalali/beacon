<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enterprises', function (Blueprint $table) {
            $table->boolean('public_profile_enabled')->default(false)->after('progress_summary');
            $table->boolean('public_show_sector')->default(true)->after('public_profile_enabled');
            $table->boolean('public_show_location')->default(true)->after('public_show_sector');
            $table->boolean('public_show_registration')->default(true)->after('public_show_location');
        });
    }

    public function down(): void
    {
        Schema::table('enterprises', function (Blueprint $table) {
            $table->dropColumn([
                'public_profile_enabled',
                'public_show_sector',
                'public_show_location',
                'public_show_registration',
            ]);
        });
    }
};
