<?php

namespace App\Http\Controllers\Subscriptions;

use App\Actions\Audit\RecordAuditLog;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Enterprise;
use App\Models\EnterpriseSubscription;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Services\Subscriptions\SubscriptionService;
use App\Ai\Support\PaginatedProps;
use App\Support\BeaconSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SubscriptionController extends Controller
{
    public function __construct(private readonly SubscriptionService $subscriptions) {}

    public function show(Request $request, ?Enterprise $enterprise = null): Response
    {
        $enterprise ??= $this->ownEnterprise($request);
        abort_if($enterprise === null, 404);
        Gate::authorize('view', $enterprise);

        $subscription = $this->subscriptions->forEnterprise($enterprise)->load(['plan', 'pendingPlan', 'payments.plan']);
        $used = $this->subscriptions->operationsUsed($subscription);
        $limit = $subscription->plan?->operation_limit;

        return Inertia::render('Subscriptions/Show', [
            'enterprise' => ['public_id' => $enterprise->public_id, 'business_name' => $enterprise->business_name],
            'subscription' => [
                'status' => $subscription->status,
                'status_label' => $subscription->statusLabel(),
                'in_free_year' => $subscription->inFreeYear(),
                'is_lifetime' => $subscription->isLifetime(),
                'needs_plan' => ! $subscription->hasComplimentaryAccess() && $subscription->status !== 'active',
                'free_until' => $subscription->free_until?->toDateString(),
                'plan' => $subscription->plan?->name_ar,
                'plan_id' => $subscription->subscription_plan_id,
                'pending_plan' => $subscription->pendingPlan?->name_ar,
                'billing_cycle' => $subscription->billing_cycle,
                'payer' => $subscription->payer,
                'period_ends_on' => $subscription->period_ends_on?->toDateString(),
                'access_until' => $subscription->access_until?->toDateString(),
                'operations_used' => $used,
                'operation_limit' => $limit,
                'user_limit' => 1,
            ],
            'plans' => SubscriptionPlan::query()->where('active', true)->orderBy('sort_order')->get()->map(fn (SubscriptionPlan $plan) => [
                'id' => $plan->id,
                'name' => $plan->name_ar,
                'monthly_price' => $plan->monthly_price,
                'annual_price' => $plan->annualPrice(),
                'currency' => $plan->currency,
                'operation_limit' => $plan->operation_limit,
                'difference' => $this->subscriptions->priceDifference($subscription, $plan),
            ]),
            'payments' => $subscription->payments->sortByDesc('id')->values()->map(fn (SubscriptionPayment $payment) => [
                'id' => $payment->id,
                'amount' => $payment->amount,
                'currency' => $payment->currency,
                'method' => $payment->methodLabel(),
                'purpose' => $payment->purpose === 'upgrade' ? 'فرق سعر الترقية' : 'اشتراك',
                'status' => $payment->status,
                'status_label' => match ($payment->status) {
                    'confirmed' => 'مؤكد',
                    'rejected' => 'مرفوض',
                    default => 'بانتظار تأكيد الاستلام',
                },
                'plan' => $payment->plan?->name_ar,
                'reference' => $payment->reference,
            ]),
            'bank_account' => BeaconSettings::get('bank_account_details', ''),
            'can_manage' => $request->user()->role === UserRole::BeaconAdmin,
            'is_admin' => $request->user()->role === UserRole::BeaconAdmin,
        ]);
    }

    public function index(Request $request): Response
    {
        abort_unless($request->user()->role === UserRole::BeaconAdmin, 403);

        $subscriptions = EnterpriseSubscription::query()
            ->with(['enterprise:id,public_id,business_name', 'plan', 'payments'])
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (EnterpriseSubscription $subscription) => [
                'id' => $subscription->id,
                'enterprise' => $subscription->enterprise?->business_name,
                'enterprise_public_id' => $subscription->enterprise?->public_id,
                'status_label' => $subscription->statusLabel(),
                'plan' => $subscription->plan?->name_ar,
                'free_until' => $subscription->free_until?->toDateString(),
                'pending_payments' => $subscription->payments->where('status', 'pending')->count(),
            ]);

        return Inertia::render('Subscriptions/Index', [
            'subscriptions' => PaginatedProps::from($subscriptions),
            'bank_account' => BeaconSettings::get('bank_account_details', ''),
            'referral_summary_months' => BeaconSettings::referralSummaryMonths(),
            'pendingPayments' => SubscriptionPayment::query()->with(['subscription.enterprise', 'plan'])->where('status', 'pending')->latest()->get()->map(fn (SubscriptionPayment $payment) => [
                'id' => $payment->id,
                'enterprise' => $payment->subscription?->enterprise?->business_name,
                'plan' => $payment->plan?->name_ar,
                'amount' => $payment->amount,
                'currency' => $payment->currency,
                'method' => $payment->methodLabel(),
                'purpose' => $payment->purpose === 'upgrade' ? 'فرق سعر الترقية' : 'اشتراك',
                'reference' => $payment->reference,
            ]),
        ]);
    }

    public function pay(Request $request, Enterprise $enterprise, RecordAuditLog $audit): RedirectResponse
    {
        Gate::authorize('view', $enterprise);
        abort_unless(in_array($request->user()->role, [UserRole::SmeUser, UserRole::BeaconAdmin], true), 403);

        $data = $request->validate([
            'subscription_plan_id' => ['required', 'exists:subscription_plans,id'],
            'billing_cycle' => ['required', Rule::in(['monthly', 'annual'])],
            'method' => ['required', Rule::in(['offline', 'online'])],
            'payer' => ['required', Rule::in(['enterprise', 'beacon', 'mixed'])],
            'reference' => ['nullable', 'string', 'max:150'],
        ]);

        $subscription = $this->subscriptions->forEnterprise($enterprise);
        $payment = $this->subscriptions->submitPayment($subscription, $request->user(), $data);
        $audit->record($request->user(), 'subscription.payment_submitted', $payment, ['method' => $payment->method, 'amount' => $payment->amount]);

        return back()->with('success', 'تم تسجيل طلب الدفع. يُفعَّل الاشتراك بعد تأكيد بيكون لاستلام المبلغ.');
    }

    public function confirm(Request $request, SubscriptionPayment $payment, RecordAuditLog $audit): RedirectResponse
    {
        abort_unless($request->user()->role === UserRole::BeaconAdmin, 403);
        $this->subscriptions->confirmPayment($payment, $request->user());
        $audit->record($request->user(), 'subscription.payment_confirmed', $payment, []);

        return back()->with('success', 'تم تأكيد استلام الدفع وتفعيل الاشتراك.');
    }

    public function changePlan(Request $request, Enterprise $enterprise, RecordAuditLog $audit): RedirectResponse
    {
        Gate::authorize('view', $enterprise);
        abort_unless(in_array($request->user()->role, [UserRole::SmeUser, UserRole::BeaconAdmin], true), 403);
        $data = $request->validate([
            'subscription_plan_id' => ['required', 'exists:subscription_plans,id'],
            'timing' => ['required', Rule::in(['immediate', 'next_cycle'])],
        ]);
        $subscription = $this->subscriptions->forEnterprise($enterprise)->load('plan');
        $plan = SubscriptionPlan::query()->findOrFail($data['subscription_plan_id']);
        $difference = $this->subscriptions->priceDifference($subscription, $plan);
        $result = $this->subscriptions->changePlan($subscription, $plan, $data['timing'], $request->user());
        $audit->record($request->user(), 'subscription.plan_changed', $subscription, $data + ['difference' => $difference, 'result' => $result]);

        return back()->with('success', match ($result) {
            'upgrade_payment' => 'تم تسجيل طلب الترقية بفرق السعر '.$difference.' '.$plan->currency.'. تُطبَّق الترقية بعد تأكيد بيكون لاستلام فرق السعر.',
            'applied' => 'تم تغيير الباقة خلال السنة المجانية.',
            default => 'سيتم تغيير الباقة من دورة الفوترة التالية.',
        });
    }

    public function cancel(Request $request, Enterprise $enterprise, RecordAuditLog $audit): RedirectResponse
    {
        Gate::authorize('view', $enterprise);
        abort_unless(in_array($request->user()->role, [UserRole::SmeUser, UserRole::BeaconAdmin], true), 403);
        $subscription = $this->subscriptions->forEnterprise($enterprise);
        $this->subscriptions->cancel($subscription);
        $audit->record($request->user(), 'subscription.cancelled', $subscription, []);

        return back()->with('success', 'تم إلغاء الاشتراك. تبقى الخدمة متاحة حتى نهاية المدة، وتبقى بيانات المنشأة محفوظة.');
    }

    public function settings(Request $request): RedirectResponse
    {
        abort_unless($request->user()->role === UserRole::BeaconAdmin, 403);
        $data = $request->validate([
            'bank_account_details' => ['nullable', 'string', 'max:2000'],
            'referral_summary_months' => ['required', Rule::in([3, 6, 12, '3', '6', '12'])],
        ]);
        BeaconSettings::put('bank_account_details', $data['bank_account_details'] ?? '');
        BeaconSettings::put('referral_summary_months', (string) $data['referral_summary_months']);

        return back()->with('success', 'تم حفظ الإعدادات.');
    }

    private function ownEnterprise(Request $request): ?Enterprise
    {
        return \App\Navigation\PageAccess::ownEnterprise($request->user());
    }
}
