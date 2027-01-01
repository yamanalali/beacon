<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('last_login_at')->nullable()->after('remember_token')->index();
        });

        if (! Schema::hasTable('sessions')) {
            return;
        }

        $latest = DB::table('sessions')
            ->whereNotNull('user_id')
            ->select('user_id', DB::raw('max(last_activity) as last_activity'))
            ->groupBy('user_id')
            ->get();

        foreach ($latest as $row) {
            DB::table('users')
                ->where('id', $row->user_id)
                ->whereNull('last_login_at')
                ->update([
                    'last_login_at' => date('Y-m-d H:i:s', (int) $row->last_activity),
                ]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['last_login_at']);
            $table->dropColumn('last_login_at');
        });
    }
};
