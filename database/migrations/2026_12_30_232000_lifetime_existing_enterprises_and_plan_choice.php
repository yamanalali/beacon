<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('registration_applications', function (Blueprint $table): void {
            $table->foreignId('subscription_plan_id')->nullable()->after('notes')->constrained('subscription_plans')->nullOnDelete();
        });

        $now = now();

        foreach (DB::table('enterprises')->orderBy('id')->get(['id', 'created_at']) as $enterprise) {
            $start = $enterprise->created_at ? substr((string) $enterprise->created_at, 0, 10) : $now->toDateString();
            $existing = DB::table('enterprise_subscriptions')->where('enterprise_id', $enterprise->id)->first();

            $values = [
                'subscription_plan_id' => null,
                'pending_plan_id' => null,
                'status' => 'lifetime',
                'billing_cycle' => 'monthly',
                'payer' => 'beacon',
                'starts_on' => $existing->starts_on ?? $start,
                'free_until' => null,
                'period_starts_on' => null,
                'period_ends_on' => null,
                'cancelled_at' => null,
                'access_until' => null,
                'updated_at' => $now,
            ];

            if ($existing) {
                DB::table('enterprise_subscriptions')->where('id', $existing->id)->update($values);
            } else {
                DB::table('enterprise_subscriptions')->insert($values + [
                    'enterprise_id' => $enterprise->id,
                    'created_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('registration_applications', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('subscription_plan_id');
        });
    }
};
