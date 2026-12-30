<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enterprises', function (Blueprint $table) {
            $table->boolean('public_profile_enabled')->default(true)->change();
        });

        DB::table('enterprises')->update(['public_profile_enabled' => true]);
    }

    public function down(): void
    {
        Schema::table('enterprises', function (Blueprint $table) {
            $table->boolean('public_profile_enabled')->default(false)->change();
        });
    }
};
