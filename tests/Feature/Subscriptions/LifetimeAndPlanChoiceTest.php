<?php

namespace Tests\Feature\Subscriptions;

use App\Enums\UserRole;
use App\Models\Enterprise;
use App\Models\EnterpriseBaselineProfile;
use App\Models\EnterpriseSubscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Subscriptions\SubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LifetimeAndPlanChoiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_baseline_enterprise_keeps_lifetime_access(): void
    {
        $enterprise = Enterprise::query()->create([
            'business_name' => 'منشأة مستوردة',
            'location' => 'damascus',
            'contact_phone' => '0944111000',
        ]);
        EnterpriseBaselineProfile::query()->create([
            'enterprise_id' => $enterprise->id,
            'answers' => [],
        ]);
        EnterpriseSubscription::query()->where('enterprise_id', $enterprise->id)->delete();

        $subscription = app(SubscriptionService::class)->forEnterprise($enterprise);

        $this->assertTrue($subscription->isLifetime());
        $this->assertSame('مفعّل مدى الحياة', $subscription->statusLabel());
    }

    public function test_new_enterprise_must_choose_and_pay_before_recording_operations(): void
    {
        $enterprise = Enterprise::query()->create(['business_name' => 'منشأة جديدة', 'location' => 'damascus']);
        $sme = User::factory()->create(['role' => UserRole::SmeUser]);
        $enterprise->members()->attach($sme->id);
        app(SubscriptionService::class)->startPending($enterprise);

        $this->actingAs($sme)
            ->post(route('enterprises.transactions.store', $enterprise), [
                'type' => 'sale',
                'transaction_date' => '2026-10-01',
                'amount' => '1000.50',
                'currency' => 'SYP',
                'category' => 'general_sales',
                'payment_status' => 'paid',
            ])
            ->assertSessionHasErrors('subscription');
    }

    public function test_registration_requires_a_plan_choice(): void
    {
        $this->from('/register')->post('/register', [
            'name' => 'طالب انضمام',
            'email' => 'needs-plan@example.test',
            'business_name' => 'منشأة بلا باقة',
        ])->assertRedirect('/register')->assertSessionHasErrors('subscription_plan_id');

        $planId = SubscriptionPlan::query()->where('code', 'basic_100')->value('id');
        $this->post('/register', [
            'name' => 'طالب انضمام',
            'email' => 'with-plan@example.test',
            'business_name' => 'منشأة مع باقة',
            'subscription_plan_id' => $planId,
        ])->assertRedirect(route('register'));

        $this->assertDatabaseHas('registration_applications', [
            'email' => 'with-plan@example.test',
            'subscription_plan_id' => $planId,
        ]);
    }
}
