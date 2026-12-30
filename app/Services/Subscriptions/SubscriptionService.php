<?php

namespace App\Services\Subscriptions;

use App\Enums\UserRole;
use App\Models\Enterprise;
use App\Models\EnterpriseSubscription;
use App\Models\FinancialTransaction;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Notifications\SubscriptionUsageNotification;
use App\Support\BeaconSettings;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SubscriptionService
{
    public function forEnterprise(Enterprise $enterprise): EnterpriseSubscription
    {
        $existing = EnterpriseSubscription::query()->where('enterprise_id', $enterprise->id)->first();
        if ($existing !== null) {
            return $existing;
        }

        if ($enterprise->baselineProfile()->exists()) {
            return $this->grantLifetime($enterprise);
        }

        return $this->startPending($enterprise);
    }

    public function grantLifetime(Enterprise $enterprise): EnterpriseSubscription
    {
        return EnterpriseSubscription::query()->updateOrCreate(
            ['enterprise_id' => $enterprise->id],
            [
                'subscription_plan_id' => null,
                'pending_plan_id' => null,
                'status' => 'lifetime',
                'billing_cycle' => 'monthly',
                'payer' => 'beacon',
                'starts_on' => ($enterprise->created_at ?? now())->toDateString(),
                'free_until' => null,
                'period_starts_on' => null,
                'period_ends_on' => null,
                'cancelled_at' => null,
                'access_until' => null,
            ],
        );
    }

    public function startPending(Enterprise $enterprise, ?int $planId = null): EnterpriseSubscription
    {
        return EnterpriseSubscription::query()->updateOrCreate(
            ['enterprise_id' => $enterprise->id],
            [
                'subscription_plan_id' => $planId,
                'pending_plan_id' => null,
                'status' => 'pending',
                'billing_cycle' => 'monthly',
                'payer' => 'mixed',
                'starts_on' => ($enterprise->created_at ?? now())->toDateString(),
                'free_until' => null,
                'period_starts_on' => null,
                'period_ends_on' => null,
                'cancelled_at' => null,
                'access_until' => null,
            ],
        );
    }

    public function operationsUsed(EnterpriseSubscription $subscription): int
    {
        $start = $this->operationCountingStart($subscription);

        return FinancialTransaction::query()
            ->where('enterprise_id', $subscription->enterprise_id)
            ->where('status', '!=', 'superseded')
            ->whereDate('created_at', '>=', $start->toDateString())
            ->count();
    }

    /**
     * Operation limits apply per calendar month even when billing is annual.
     */
    public function operationCountingStart(EnterpriseSubscription $subscription): CarbonInterface
    {
        $monthStart = now()->startOfMonth();
        $periodStart = $subscription->period_starts_on ?? $monthStart;

        return $periodStart->gt($monthStart) ? $periodStart : $monthStart;
    }

    public function freeYearEnterpriseCap(): int
    {
        $cap = (int) BeaconSettings::get('free_year_enterprise_cap', '200');

        return max(0, $cap);
    }

    public function freeYearSlotsUsed(): int
    {
        return EnterpriseSubscription::query()
            ->whereNotNull('free_until')
            ->whereDate('free_until', '>=', now()->toDateString())
            ->count();
    }

    public function assertFreeYearSlotAvailable(): void
    {
        $cap = $this->freeYearEnterpriseCap();
        if ($cap === 0) {
            return;
        }

        if ($this->freeYearSlotsUsed() >= $cap) {
            throw ValidationException::withMessages([
                'decision' => 'اكتملت حصة السنة المجانية للبرنامج ('.$cap.' منشأة). تواصل مع بيكون قبل قبول منشآت جديدة.',
            ]);
        }
    }

    public function assertCanAddOperation(Enterprise $enterprise): void
    {
        $subscription = $this->forEnterprise($enterprise)->load('plan');

        if ($subscription->hasComplimentaryAccess()) {
            return;
        }

        $ended = $subscription->access_until !== null
            ? $subscription->access_until->lt(now()->startOfDay())
            : ($subscription->subscription_plan_id === null || $subscription->status === 'pending' || ($subscription->period_ends_on !== null && $subscription->period_ends_on->lt(now()->startOfDay())));

        if ($ended) {
            throw ValidationException::withMessages([
                'subscription' => $subscription->status === 'pending'
                    ? 'اختر باقة وسجّل الدفع. يمكن عرض البيانات، ولا يمكن إضافة عمليات جديدة قبل تأكيد بيكون للاشتراك.'
                    : 'انتهت مدة الاشتراك. يمكن عرض البيانات، ولا يمكن إضافة عمليات جديدة قبل تجديد الاشتراك.',
            ]);
        }

        $limit = $subscription->plan?->operation_limit;
        if ($limit === null) {
            return;
        }

        if ($this->operationsUsed($subscription) >= $limit) {
            throw ValidationException::withMessages([
                'subscription' => 'وصلت إلى حد العمليات في باقتك. يمكن عرض البيانات الحالية، وتحتاج إلى باقة أعلى لإضافة عمليات جديدة.',
            ]);
        }
    }

    public function assertCanAddUser(Enterprise $enterprise): void
    {
        $limit = 1;
        if ($enterprise->members()->count() >= $limit) {
            throw ValidationException::withMessages([
                'user_id' => 'لكل عميل مستخدم واحد فقط.',
            ]);
        }
    }

    public function submitPayment(EnterpriseSubscription $subscription, User $user, array $data): SubscriptionPayment
    {
        $plan = SubscriptionPlan::query()->where('active', true)->findOrFail($data['subscription_plan_id']);
        $cycle = $data['billing_cycle'];
        $amount = $cycle === 'annual' ? $plan->annualPrice() : (string) $plan->monthly_price;

        return $subscription->payments()->create([
            'subscription_plan_id' => $plan->id,
            'amount' => $amount,
            'currency' => $plan->currency,
            'method' => $data['method'],
            'billing_cycle' => $cycle,
            'status' => 'pending',
            'reference' => $data['reference'] ?? null,
            'payer' => $data['payer'],
            'submitted_by' => $user->id,
        ]);
    }

    public function confirmPayment(SubscriptionPayment $payment, User $admin): void
    {
        DB::transaction(function () use ($payment, $admin): void {
            $payment = SubscriptionPayment::query()->lockForUpdate()->findOrFail($payment->id);
            if ($payment->status === 'confirmed') {
                return;
            }

            $subscription = EnterpriseSubscription::query()->lockForUpdate()->findOrFail($payment->enterprise_subscription_id);

            if ($payment->purpose === 'upgrade') {
                $subscription->update([
                    'subscription_plan_id' => $payment->subscription_plan_id,
                    'pending_plan_id' => null,
                ]);
                $payment->update([
                    'status' => 'confirmed',
                    'confirmed_by' => $admin->id,
                    'confirmed_at' => now(),
                ]);

                return;
            }

            $today = now()->startOfDay();
            $stillActive = $subscription->status === 'active'
                && $subscription->period_ends_on !== null
                && $subscription->period_ends_on->gte($today);

            if ($stillActive) {
                $periodStart = $subscription->period_starts_on ?? $today;
                $end = $payment->billing_cycle === 'annual'
                    ? $subscription->period_ends_on->copy()->addYear()
                    : $subscription->period_ends_on->copy()->addMonth();
            } else {
                $periodStart = $today;
                $end = $payment->billing_cycle === 'annual'
                    ? $today->copy()->addYear()->subDay()
                    : $today->copy()->addMonth()->subDay();
            }

            $subscription->update([
                'subscription_plan_id' => $payment->subscription_plan_id,
                'pending_plan_id' => null,
                'status' => 'active',
                'billing_cycle' => $payment->billing_cycle,
                'payer' => $payment->payer,
                'period_starts_on' => $periodStart->toDateString(),
                'period_ends_on' => $end->toDateString(),
                'cancelled_at' => null,
                'access_until' => $end->toDateString(),
            ]);

            $payment->update([
                'status' => 'confirmed',
                'confirmed_by' => $admin->id,
                'confirmed_at' => now(),
            ]);
        });
    }

    /**
     * Immediate upgrade waits for confirmation of the price difference.
     * A change to a lower plan starts from the next billing cycle.
     *
     * @return 'next_cycle'|'applied'|'upgrade_payment'
     */
    public function changePlan(EnterpriseSubscription $subscription, SubscriptionPlan $plan, string $timing, ?User $user = null): string
    {
        $subscription->loadMissing('plan');
        $difference = $this->priceDifference($subscription, $plan);
        $upgrade = bccomp($difference, '0', 2) > 0;

        if ($timing === 'next_cycle' || ! $upgrade) {
            $subscription->update(['pending_plan_id' => $plan->id]);

            return 'next_cycle';
        }

        if ($subscription->hasComplimentaryAccess()) {
            $subscription->update([
                'subscription_plan_id' => $plan->id,
                'pending_plan_id' => null,
            ]);

            return 'applied';
        }

        $active = $subscription->status === 'active'
            && $subscription->subscription_plan_id !== null
            && $subscription->period_ends_on !== null
            && $subscription->period_ends_on->gte(now()->startOfDay());

        if (! $active) {
            throw ValidationException::withMessages([
                'subscription_plan_id' => 'لا يوجد اشتراك فعّال لترقيته. سجّل دفع الاشتراك في الباقة المطلوبة، وتُفعَّل بعد تأكيد بيكون لاستلام المبلغ.',
            ]);
        }

        $existing = $subscription->payments()
            ->where('purpose', 'upgrade')
            ->where('status', 'pending')
            ->where('subscription_plan_id', $plan->id)
            ->exists();

        if (! $existing) {
            $subscription->payments()->create([
                'subscription_plan_id' => $plan->id,
                'amount' => $difference,
                'currency' => $plan->currency,
                'method' => 'offline',
                'billing_cycle' => $subscription->billing_cycle ?: 'monthly',
                'status' => 'pending',
                'purpose' => 'upgrade',
                'payer' => $subscription->payer ?: 'mixed',
                'submitted_by' => $user?->id,
            ]);
        }

        return 'upgrade_payment';
    }

    public function priceDifference(EnterpriseSubscription $subscription, SubscriptionPlan $plan): string
    {
        $annual = $subscription->billing_cycle === 'annual';
        $current = $subscription->plan === null
            ? '0'
            : ($annual ? $subscription->plan->annualPrice() : (string) $subscription->plan->monthly_price);
        $target = $annual ? $plan->annualPrice() : (string) $plan->monthly_price;
        $difference = bcsub($target, $current, 2);

        return bccomp($difference, '0', 2) < 0 ? '0.00' : $difference;
    }

    public function cancel(EnterpriseSubscription $subscription): void
    {
        $until = $subscription->period_ends_on ?? $subscription->free_until ?? now();
        $subscription->update([
            'status' => 'cancelled',
            'cancelled_at' => now(),
            'access_until' => $until->toDateString(),
        ]);
    }

    public function applyPendingPlans(): void
    {
        EnterpriseSubscription::query()
            ->whereNotNull('pending_plan_id')
            ->whereDate('period_ends_on', '<', now()->toDateString())
            ->get()
            ->each(function (EnterpriseSubscription $subscription): void {
                $subscription->update([
                    'subscription_plan_id' => $subscription->pending_plan_id,
                    'pending_plan_id' => null,
                ]);
            });
    }

    public function sendUsageNotices(): int
    {
        $sent = 0;
        EnterpriseSubscription::query()->with(['plan', 'enterprise.members'])->whereNotNull('subscription_plan_id')->get()
            ->each(function (EnterpriseSubscription $subscription) use (&$sent): void {
                if ($subscription->hasComplimentaryAccess() || $subscription->plan?->operation_limit === null) {
                    return;
                }

                $limit = (int) $subscription->plan->operation_limit;
                $remaining = $limit - $this->operationsUsed($subscription);
                if ($remaining > (int) ceil($limit * 0.10)) {
                    return;
                }

                foreach ($subscription->enterprise->members as $member) {
                    if (! $member->isActive() || $member->role !== UserRole::SmeUser) {
                        continue;
                    }
                    $inserted = DB::table('subscription_notices')->insertOrIgnore([
                        'enterprise_subscription_id' => $subscription->id,
                        'user_id' => $member->id,
                        'notice_date' => now()->toDateString(),
                        'type' => 'remaining_10_percent',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    if ($inserted) {
                        $member->notify(new SubscriptionUsageNotification(max(0, $remaining), $limit));
                        $sent++;
                    }
                }
            });

        return $sent;
    }
}
