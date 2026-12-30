<?php

namespace Tests\Feature;

use App\Actions\Bookkeeping\CreateTransactionAction;
use App\Actions\Bookkeeping\CorrectTransactionAction;
use App\Actions\Readiness\CreateAssessmentsForPublishedRules;
use App\Ai\Models\AiEscalation;
use App\Enums\UserRole;
use App\Models\Enterprise;
use App\Models\EnterpriseSubscription;
use App\Models\FinancialPeriod;
use App\Models\FinancialTransaction;
use App\Models\ReadinessAssessment;
use App\Models\ReadinessRuleSet;
use App\Models\RegistrationApplication;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Notifications\RegistrationApplicationDecisionNotification;
use App\Services\Subscriptions\SubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class BeaconDecisionsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::BeaconAdmin]);
    }

    public function test_beacon_can_approve_reject_or_request_completion_and_the_applicant_is_notified(): void
    {
        Notification::fake();
        $application = RegistrationApplication::query()->create([
            'name' => 'عميل',
            'email' => 'client@example.com',
            'business_name' => 'منشأة العميل',
            'city' => 'حلب',
            'status' => 'pending',
        ]);

        $this->actingAs($this->admin())
            ->post("/admin/registration-applications/{$application->public_id}", [
                'decision' => 'needs_completion',
                'review_note' => 'أضف رقم الهاتف',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('needs_completion', $application->fresh()->status);
        Notification::assertSentOnDemand(RegistrationApplicationDecisionNotification::class);

        $this->actingAs($this->admin())
            ->get('/admin/registration-applications')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Administration/RegistrationApplications'));

        $approved = RegistrationApplication::query()->create([
            'name' => 'عميل ثان',
            'email' => 'second@example.com',
            'business_name' => 'منشأة ثانية',
            'city' => 'حمص',
            'status' => 'pending',
            'subscription_plan_id' => SubscriptionPlan::query()->where('code', 'basic_100')->value('id'),
        ]);

        $this->actingAs($this->admin())
            ->post("/admin/registration-applications/{$approved->public_id}", ['decision' => 'approved'])
            ->assertSessionHas('invitation_link');

        $enterprise = Enterprise::query()->where('business_name', 'منشأة ثانية')->sole();
        $this->assertSame('pending_registration', $enterprise->programme_stage);
        $this->assertSame('homs', $enterprise->location);
        $this->assertDatabaseHas('enterprise_subscriptions', [
            'enterprise_id' => $enterprise->id,
            'status' => 'pending',
            'subscription_plan_id' => SubscriptionPlan::query()->where('code', 'basic_100')->value('id'),
        ]);
    }

    public function test_non_admin_cannot_review_registration_applications(): void
    {
        $sme = User::factory()->create(['role' => UserRole::SmeUser]);

        $this->actingAs($sme)->get('/admin/registration-applications')->assertForbidden();
    }

    public function test_subscription_page_lists_beacon_prices_and_payment_waits_for_confirmation(): void
    {
        $enterprise = Enterprise::query()->create(['business_name' => 'منشأة', 'location' => 'damascus']);
        $sme = User::factory()->create(['role' => UserRole::SmeUser]);
        $enterprise->members()->attach($sme);

        $this->actingAs($sme)->get('/subscription')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Subscriptions/Show')
                ->where('subscription.is_lifetime', true)
                ->where('plans.0.monthly_price', '25.00')
                ->where('plans.0.annual_price', '250.00')
                ->where('plans.3.monthly_price', '100.00'));

        $plan = SubscriptionPlan::query()->where('code', 'operations_300')->sole();
        $this->actingAs($sme)->post("/enterprises/{$enterprise->public_id}/subscription/payments", [
            'subscription_plan_id' => $plan->id,
            'billing_cycle' => 'monthly',
            'method' => 'online',
            'payer' => 'mixed',
            'reference' => 'TRX-1',
        ])->assertSessionHasNoErrors();

        $payment = \App\Models\SubscriptionPayment::query()->sole();
        $this->assertSame('pending', $payment->status);
        $this->assertSame('50.00', (string) $payment->amount);

        $this->actingAs($sme)->post("/admin/subscription-payments/{$payment->id}/confirm")->assertForbidden();

        $this->actingAs($this->admin())->post("/admin/subscription-payments/{$payment->id}/confirm")->assertRedirect();
        $subscription = EnterpriseSubscription::query()->where('enterprise_id', $enterprise->id)->sole();
        $this->assertSame('active', $subscription->status);
        $this->assertSame($plan->id, $subscription->subscription_plan_id);
    }

    public function test_immediate_upgrade_waits_until_the_price_difference_is_confirmed(): void
    {
        $enterprise = Enterprise::query()->create(['business_name' => 'منشأة ترقية', 'location' => 'damascus']);
        $sme = User::factory()->create(['role' => UserRole::SmeUser]);
        $enterprise->members()->attach($sme);

        $basic = SubscriptionPlan::query()->where('code', 'basic_100')->sole();
        $higher = SubscriptionPlan::query()->where('code', 'operations_300')->sole();
        EnterpriseSubscription::query()->updateOrCreate(
            ['enterprise_id' => $enterprise->id],
            [
            'subscription_plan_id' => $basic->id,
            'status' => 'active',
            'billing_cycle' => 'monthly',
            'payer' => 'enterprise',
            'starts_on' => now()->subMonths(13)->toDateString(),
            'free_until' => now()->subMonth()->toDateString(),
            'period_starts_on' => now()->startOfMonth()->toDateString(),
            'period_ends_on' => now()->endOfMonth()->toDateString(),
            'access_until' => now()->endOfMonth()->toDateString(),
        ]);

        $this->actingAs($sme)->post("/enterprises/{$enterprise->public_id}/subscription/plan", [
            'subscription_plan_id' => $higher->id,
            'timing' => 'immediate',
        ])->assertSessionHasNoErrors();

        $subscription = EnterpriseSubscription::query()->where('enterprise_id', $enterprise->id)->sole();
        $this->assertSame($basic->id, $subscription->subscription_plan_id);

        $payment = \App\Models\SubscriptionPayment::query()->where('purpose', 'upgrade')->sole();
        $this->assertSame('25.00', (string) $payment->amount);
        $this->assertSame('pending', $payment->status);

        $this->actingAs($this->admin())->post("/admin/subscription-payments/{$payment->id}/confirm")->assertRedirect();

        $subscription->refresh();
        $this->assertSame($higher->id, $subscription->subscription_plan_id);
        $this->assertSame(now()->endOfMonth()->toDateString(), $subscription->period_ends_on?->toDateString());
    }

    public function test_closed_financial_period_blocks_new_transactions_inside_it(): void
    {
        $enterprise = Enterprise::query()->create(['business_name' => 'منشأة', 'location' => 'damascus']);
        $sme = User::factory()->create(['role' => UserRole::SmeUser]);
        $enterprise->members()->attach($sme);

        $this->actingAs($sme)->post("/enterprises/{$enterprise->public_id}/financial-periods", [
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->toDateString(),
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, FinancialPeriod::query()->whereNotNull('closed_at')->count());

        $this->actingAs($sme)->post(route('enterprises.transactions.store', $enterprise), [
            'type' => 'sale',
            'transaction_date' => now()->toDateString(),
            'amount' => '100',
            'currency' => 'SYP',
            'category' => 'general_sales',
            'payment_status' => 'paid',
        ])->assertSessionHasErrors('transaction_date');

        $this->assertDatabaseCount('financial_transactions', 0);
    }

    public function test_all_syrian_governorates_are_accepted(): void
    {
        $this->actingAs($this->admin())->post('/enterprises', [
            'business_name' => 'منشأة حلب',
            'location' => 'aleppo',
            'contact_phone' => '0944000001',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('enterprises', ['business_name' => 'منشأة حلب', 'location' => 'aleppo']);
    }

    public function test_correction_to_usd_requires_exchange_rate_and_cannot_leave_closed_period(): void
    {
        $enterprise = Enterprise::query()->create(['business_name' => 'منشأة مالية', 'location' => 'damascus']);
        $sme = User::factory()->create(['role' => UserRole::SmeUser]);
        $enterprise->members()->attach($sme->id);

        $closedDay = now()->subDays(5)->toDateString();

        $original = app(CreateTransactionAction::class)->execute($sme, $enterprise, [
            'type' => 'sale',
            'transaction_date' => $closedDay,
            'amount' => '100',
            'currency' => 'SYP',
            'category' => 'general_sales',
            'payment_status' => 'unpaid',
        ]);
        $this->assertNull($original->exchange_rate);

        FinancialPeriod::query()->create([
            'enterprise_id' => $enterprise->id,
            'period_start' => now()->subMonth()->startOfMonth()->toDateString(),
            'period_end' => now()->toDateString(),
            'closed_at' => now(),
            'closed_by' => $sme->id,
        ]);

        try {
            app(CorrectTransactionAction::class)->execute($sme, $original, [
                'type' => 'sale',
                'transaction_date' => now()->toDateString(),
                'amount' => '100',
                'currency' => 'USD',
                'category' => 'general_sales',
                'correction_reason' => 'تصحيح عملة',
            ]);
            $this->fail('Moving out of a closed period should be blocked.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('transaction_date', $exception->errors());
        }

        try {
            app(CorrectTransactionAction::class)->execute($sme, $original->fresh(), [
                'type' => 'sale',
                'transaction_date' => $closedDay,
                'amount' => '100',
                'currency' => 'USD',
                'category' => 'general_sales',
                'correction_reason' => 'تصحيح عملة',
            ]);
            $this->fail('USD correction without exchange rate should be rejected.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('exchange_rate', $exception->errors());
        }

        $corrected = app(CorrectTransactionAction::class)->execute($sme, $original->fresh(), [
            'type' => 'sale',
            'transaction_date' => $closedDay,
            'amount' => '100',
            'currency' => 'USD',
            'category' => 'general_sales',
            'exchange_rate' => '13000',
            'correction_reason' => 'تصحيح عملة',
        ]);
        $this->assertEqualsWithDelta(13000, (float) $corrected->exchange_rate, 0.001);
    }

    public function test_transaction_form_shows_subscription_block_reason(): void
    {
        $enterprise = Enterprise::query()->create(['business_name' => 'منشأة', 'location' => 'damascus']);
        $sme = User::factory()->create(['role' => UserRole::SmeUser]);
        $enterprise->members()->attach($sme);
        $plan = SubscriptionPlan::query()->where('code', 'basic_100')->sole();
        EnterpriseSubscription::query()->updateOrCreate(
            ['enterprise_id' => $enterprise->id],
            [
            'subscription_plan_id' => $plan->id,
            'status' => 'active',
            'billing_cycle' => 'monthly',
            'payer' => 'mixed',
            'starts_on' => now()->subMonths(2)->toDateString(),
            'free_until' => now()->subMonth()->toDateString(),
            'period_starts_on' => now()->startOfMonth()->toDateString(),
            'period_ends_on' => now()->endOfMonth()->toDateString(),
            'access_until' => now()->endOfMonth()->toDateString(),
        ]);
        foreach (range(1, 100) as $i) {
            FinancialTransaction::query()->forceCreate([
                'enterprise_id' => $enterprise->id,
                'public_id' => (string) str()->ulid(),
                'type' => 'sale',
                'transaction_date' => now()->toDateString(),
                'amount' => '1',
                'currency' => 'SYP',
                'category' => 'general_sales',
                'payment_status' => 'paid',
                'status' => 'posted',
                'created_by' => $sme->id,
            ]);
        }

        $this->actingAs($sme)->get(route('enterprises.transactions.create', $enterprise))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('subscription_block_message', fn ($message) => is_string($message) && str_contains($message, 'حد العمليات')));
    }

    public function test_annual_subscription_counts_operations_per_calendar_month(): void
    {
        $enterprise = Enterprise::query()->create(['business_name' => 'سنوي', 'location' => 'damascus']);
        $subscription = EnterpriseSubscription::query()->updateOrCreate(
            ['enterprise_id' => $enterprise->id],
            [
            'subscription_plan_id' => SubscriptionPlan::query()->where('code', 'basic_100')->value('id'),
            'status' => 'active',
            'billing_cycle' => 'annual',
            'payer' => 'mixed',
            'starts_on' => now()->subYear()->toDateString(),
            'free_until' => now()->subYear()->toDateString(),
            'period_starts_on' => now()->subMonths(6)->startOfMonth()->toDateString(),
            'period_ends_on' => now()->addMonths(6)->endOfMonth()->toDateString(),
            'access_until' => now()->addMonths(6)->endOfMonth()->toDateString(),
        ]);
        $sme = User::factory()->create(['role' => UserRole::SmeUser]);
        FinancialTransaction::query()->forceCreate([
            'enterprise_id' => $enterprise->id,
            'public_id' => (string) str()->ulid(),
            'type' => 'sale',
            'transaction_date' => now()->subMonths(2)->toDateString(),
            'amount' => '1',
            'currency' => 'SYP',
            'category' => 'general_sales',
            'payment_status' => 'paid',
            'status' => 'posted',
            'created_by' => $sme->id,
            'created_at' => now()->subMonths(2),
        ]);
        FinancialTransaction::query()->forceCreate([
            'enterprise_id' => $enterprise->id,
            'public_id' => (string) str()->ulid(),
            'type' => 'sale',
            'transaction_date' => now()->toDateString(),
            'amount' => '1',
            'currency' => 'SYP',
            'category' => 'general_sales',
            'payment_status' => 'paid',
            'status' => 'posted',
            'created_by' => $sme->id,
        ]);

        $service = app(SubscriptionService::class);
        $this->assertSame(1, $service->operationsUsed($subscription->fresh()));
    }

    public function test_early_renewal_extends_current_period_instead_of_delaying_start(): void
    {
        $enterprise = Enterprise::query()->create(['business_name' => 'تجديد', 'location' => 'damascus']);
        $plan = SubscriptionPlan::query()->where('code', 'basic_100')->sole();
        $subscription = EnterpriseSubscription::query()->updateOrCreate(
            ['enterprise_id' => $enterprise->id],
            [
            'subscription_plan_id' => $plan->id,
            'status' => 'active',
            'billing_cycle' => 'monthly',
            'payer' => 'mixed',
            'starts_on' => now()->subMonth()->toDateString(),
            'free_until' => now()->subMonth()->toDateString(),
            'period_starts_on' => now()->startOfMonth()->toDateString(),
            'period_ends_on' => now()->endOfMonth()->toDateString(),
            'access_until' => now()->endOfMonth()->toDateString(),
        ]);
        $payment = $subscription->payments()->create([
            'subscription_plan_id' => $plan->id,
            'amount' => '25.00',
            'currency' => 'USD',
            'method' => 'offline',
            'billing_cycle' => 'monthly',
            'status' => 'pending',
            'payer' => 'mixed',
            'submitted_by' => User::factory()->create(['role' => UserRole::SmeUser])->id,
        ]);
        $originalStart = $subscription->period_starts_on?->toDateString();
        app(SubscriptionService::class)->confirmPayment($payment, $this->admin());
        $subscription->refresh();
        $this->assertSame($originalStart, $subscription->period_starts_on?->toDateString());
        $this->assertSame(now()->endOfMonth()->addMonth()->toDateString(), $subscription->period_ends_on?->toDateString());
    }

    public function test_registration_approval_rejects_existing_email(): void
    {
        User::factory()->create(['role' => UserRole::SmeUser, 'email' => 'exists@example.com']);
        $application = RegistrationApplication::query()->create([
            'name' => 'عميل',
            'email' => 'exists@example.com',
            'business_name' => 'منشأة',
            'city' => 'دمشق',
            'status' => 'pending',
        ]);

        $this->actingAs($this->admin())
            ->post("/admin/registration-applications/{$application->public_id}", ['decision' => 'approved'])
            ->assertSessionHasErrors('decision');
        $this->assertDatabaseCount('enterprises', 0);
    }

    public function test_publishing_rules_creates_draft_assessments_without_copying_scores(): void
    {
        $enterprise = Enterprise::query()->create(['business_name' => 'جاهزية', 'location' => 'damascus']);
        $admin = $this->admin();
        $ruleA = ReadinessRuleSet::query()->create([
            'version_number' => 1,
            'name_ar' => 'أ',
            'status' => ReadinessRuleSet::STATUS_DRAFT,
        ]);
        $ruleA->criteria()->create(['code' => 'a', 'label_ar' => 'أ', 'weight' => 1, 'missing_data_treatment' => 'counts_as_unmet', 'is_mandatory' => false]);
        $ruleA->update(['status' => ReadinessRuleSet::STATUS_PUBLISHED, 'published_at' => now()]);
        $assessment = ReadinessAssessment::query()->create([
            'enterprise_id' => $enterprise->id,
            'readiness_rule_set_id' => $ruleA->id,
            'status' => ReadinessAssessment::STATUS_FINALIZED,
            'score' => '90',
            'finalized_at' => now(),
            'assessed_by' => $admin->id,
        ]);
        $assessment->results()->create([
            'readiness_criterion_id' => $ruleA->criteria()->first()->id,
            'outcome' => 'met',
        ]);

        $ruleB = ReadinessRuleSet::query()->create(['version_number' => 2, 'name_ar' => 'ب', 'status' => ReadinessRuleSet::STATUS_DRAFT]);
        $ruleB->criteria()->create(['code' => 'b', 'label_ar' => 'ب', 'weight' => 1, 'missing_data_treatment' => 'counts_as_unmet', 'is_mandatory' => false]);

        app(CreateAssessmentsForPublishedRules::class)->execute($ruleB, $admin);

        $draft = ReadinessAssessment::query()->where('readiness_rule_set_id', $ruleB->id)->first();
        $this->assertNotNull($draft);
        $this->assertSame(ReadinessAssessment::STATUS_DRAFT, $draft->status);
        $this->assertNull($draft->finalized_at);
        $this->assertSame('missing', $draft->results()->sole()->outcome);
    }

    public function test_reopened_escalation_counts_as_open_on_dashboard(): void
    {
        $enterprise = Enterprise::query()->create(['business_name' => 'منشأة', 'location' => 'damascus']);
        $sme = User::factory()->create(['role' => UserRole::SmeUser]);
        $enterprise->members()->attach($sme);
        AiEscalation::query()->create([
            'public_id' => (string) str()->ulid(),
            'user_id' => $sme->id,
            'enterprise_id' => $enterprise->id,
            'question' => 'سؤال',
            'status' => AiEscalation::STATUS_RETURNED,
        ]);

        $this->actingAs($this->admin())->get(route('dashboard.beacon'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('programme.kpis.open_escalations_count', 1));
    }

    public function test_registration_decision_notification_is_queued(): void
    {
        $notification = new RegistrationApplicationDecisionNotification('موافقة', 'رسالة', null, null);
        $this->assertInstanceOf(\Illuminate\Contracts\Queue\ShouldQueue::class, $notification);
    }

    public function test_second_sme_user_cannot_join_an_enterprise(): void
    {
        $enterprise = Enterprise::query()->create(['business_name' => 'منشأة', 'location' => 'damascus']);
        $first = User::factory()->create(['role' => UserRole::SmeUser]);
        $second = User::factory()->create(['role' => UserRole::SmeUser]);
        $enterprise->members()->attach($first);

        $this->actingAs($this->admin())->post("/enterprises/{$enterprise->public_id}/members", [
            'user_id' => $second->id,
        ]);

        $this->assertFalse($enterprise->members()->whereKey($second->id)->exists());
    }
}
