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
            $table->text('review_note')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('completion_token_hash', 64)->nullable();
            $table->foreignId('invitation_id')->nullable()->constrained('user_invitations')->nullOnDelete();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('two_factor_approved_at')->nullable();
            $table->foreignId('two_factor_approved_by')->nullable()->constrained('users')->nullOnDelete();
        });

        DB::table('users')
            ->whereNotNull('two_factor_confirmed_at')
            ->update(['two_factor_approved_at' => now()]);

        Schema::table('financial_transactions', function (Blueprint $table): void {
            $table->decimal('exchange_rate', 18, 6)->nullable();
            $table->decimal('tax_amount', 18, 2)->nullable();
        });

        Schema::table('documents', function (Blueprint $table): void {
            $table->string('document_type', 30)->nullable();
            $table->date('retain_until')->nullable();
        });

        Schema::create('beacon_settings', function (Blueprint $table): void {
            $table->string('key')->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('financial_periods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('enterprise_id')->constrained('enterprises')->cascadeOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['enterprise_id', 'period_start', 'period_end']);
        });

        Schema::create('subscription_plans', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name_ar');
            $table->decimal('monthly_price', 12, 2);
            $table->char('currency', 3)->default('USD');
            $table->unsignedInteger('operation_limit')->nullable();
            $table->unsignedInteger('user_limit')->default(1);
            $table->boolean('active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('enterprise_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('enterprise_id')->unique()->constrained('enterprises')->cascadeOnDelete();
            $table->foreignId('subscription_plan_id')->nullable()->constrained('subscription_plans')->nullOnDelete();
            $table->foreignId('pending_plan_id')->nullable()->constrained('subscription_plans')->nullOnDelete();
            $table->string('status', 30)->default('free_year');
            $table->string('billing_cycle', 20)->default('monthly');
            $table->string('payer', 30)->default('mixed');
            $table->date('starts_on');
            $table->date('free_until')->nullable();
            $table->date('period_starts_on')->nullable();
            $table->date('period_ends_on')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->date('access_until')->nullable();
            $table->timestamps();
        });

        Schema::create('subscription_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('enterprise_subscription_id')->constrained('enterprise_subscriptions')->cascadeOnDelete();
            $table->foreignId('subscription_plan_id')->nullable()->constrained('subscription_plans')->nullOnDelete();
            $table->decimal('amount', 12, 2);
            $table->char('currency', 3)->default('USD');
            $table->string('method', 20);
            $table->string('billing_cycle', 20)->default('monthly');
            $table->string('status', 20)->default('pending');
            $table->string('reference', 150)->nullable();
            $table->string('payer', 30)->default('mixed');
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('subscription_notices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('enterprise_subscription_id')->constrained('enterprise_subscriptions')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('notice_date');
            $table->string('type', 40);
            $table->timestamps();
            $table->unique(['enterprise_subscription_id', 'user_id', 'notice_date', 'type'], 'subscription_notice_daily_unique');
        });

        $now = now();
        $plans = [
            ['code' => 'basic_100', 'name_ar' => 'أساسية — حتى 100 عملية', 'monthly_price' => 25, 'operation_limit' => 100, 'sort_order' => 1],
            ['code' => 'operations_300', 'name_ar' => 'حتى 300 عملية', 'monthly_price' => 50, 'operation_limit' => 300, 'sort_order' => 2],
            ['code' => 'operations_500', 'name_ar' => 'حتى 500 عملية', 'monthly_price' => 75, 'operation_limit' => 500, 'sort_order' => 3],
            ['code' => 'unlimited', 'name_ar' => 'مفتوح للعمليات', 'monthly_price' => 100, 'operation_limit' => null, 'sort_order' => 4],
        ];
        foreach ($plans as $plan) {
            DB::table('subscription_plans')->insert($plan + [
                'currency' => 'USD',
                'user_limit' => 1,
                'active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        DB::table('beacon_settings')->insert([
            ['key' => 'referral_summary_months', 'value' => '12', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'bank_account_details', 'value' => '', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'document_retention_years', 'value' => '5', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'free_year_enterprise_cap', 'value' => '200', 'created_at' => $now, 'updated_at' => $now],
        ]);

        foreach (DB::table('enterprises')->get(['id', 'created_at']) as $enterprise) {
            $start = $enterprise->created_at ? substr((string) $enterprise->created_at, 0, 10) : now()->toDateString();
            DB::table('enterprise_subscriptions')->insert([
                'enterprise_id' => $enterprise->id,
                'status' => 'free_year',
                'billing_cycle' => 'monthly',
                'payer' => 'mixed',
                'starts_on' => $start,
                'free_until' => \Carbon\Carbon::parse($start)->addYear()->toDateString(),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        DB::table('currencies')->where('code', 'AED')->update(['enabled' => false, 'updated_at' => $now]);
        foreach (DB::table('documents')->whereNull('retain_until')->get(['id', 'created_at']) as $document) {
            DB::table('documents')->where('id', $document->id)->update([
                'retain_until' => \Carbon\Carbon::parse($document->created_at ?? now())->addYears(5)->toDateString(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_notices');
        Schema::dropIfExists('subscription_payments');
        Schema::dropIfExists('enterprise_subscriptions');
        Schema::dropIfExists('subscription_plans');
        Schema::dropIfExists('financial_periods');
        Schema::dropIfExists('beacon_settings');

        Schema::table('documents', function (Blueprint $table): void {
            $table->dropColumn(['document_type', 'retain_until']);
        });
        Schema::table('financial_transactions', function (Blueprint $table): void {
            $table->dropColumn(['exchange_rate', 'tax_amount']);
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('two_factor_approved_by');
            $table->dropColumn('two_factor_approved_at');
        });
        Schema::table('registration_applications', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('invitation_id');
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn(['review_note', 'reviewed_at', 'completion_token_hash']);
        });
    }
};
