<?php

namespace App\Dashboard;

use App\Ai\Models\AiEscalation;
use App\Enums\UserRole;
use App\Models\Enterprise;
use App\Models\EnterpriseComplianceRecord;
use App\Models\Referral;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Programme-level props for the Beacon dashboard (§38/§39).
 * Scope follows EnterprisePolicy::view: admins see every enterprise,
 * advisors only enterprises they are assigned to (advisor_assignments).
 * §38 indicator formulas remain empty until Beacon defines them.
 */
class BeaconDashboardData
{
    /**
     * @param  array{from?: string|null, to?: string|null, sector?: string|null, region?: string|null, gender?: string|null}  $filters
     * @return array<string, mixed>
     */
    public function build(User $user, array $filters = [], ?CarbonImmutable $today = null): array
    {
        $today ??= \App\Support\ProgrammeClock::today();
        $filters = $this->normalizeFilters($filters);
        $enterpriseIds = fn (): Builder => $this->enterpriseScope($user, $filters)->select('id');

        $referrals = Referral::query()->whereIn('enterprise_id', $enterpriseIds());
        if ($filters['from'] !== null) {
            $referrals->whereDate('updated_at', '>=', $filters['from']);
        }
        if ($filters['to'] !== null) {
            $referrals->whereDate('updated_at', '<=', $filters['to']);
        }

        $byStatus = (clone $referrals)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        $recentReferrals = (clone $referrals)->with(['enterprise:id,public_id,business_name', 'institution:id,name_ar'])
            ->orderByDesc('updated_at')->orderByDesc('id')->limit(5)->get()
            ->map(fn (Referral $r) => [
                'public_id' => $r->public_id,
                'status' => $r->status,
                'status_label' => $r->statusLabel(),
                'enterprise' => ['public_id' => $r->enterprise?->public_id, 'business_name' => $r->enterprise?->business_name],
                'institution' => $r->institution?->name_ar,
                'updated_at' => $r->updated_at?->toIso8601String(),
            ])->values()->all();

        $compliance = EnterpriseComplianceRecord::query()
            ->whereIn('enterprise_id', $enterpriseIds())
            ->whereNotNull('due_date')
            ->forCurrentVersion()->where('status', '!=', 'completed')
            ->where('due_date', '<', $today->toDateString());
        if ($filters['from'] !== null) {
            $compliance->whereDate('due_date', '>=', $filters['from']);
        }
        if ($filters['to'] !== null) {
            $compliance->whereDate('due_date', '<=', $filters['to']);
        }

        $loggedInClients = $this->loggedInClients($user, $filters);

        return [
            'scope' => $user->role === UserRole::BeaconAdmin ? 'all' : 'assigned',
            'kpis' => [
                'enterprises_count' => $this->enterpriseScope($user, $filters)->count(),
                // TODO: BUSINESS DECISION REQUIRED - definition of an "active" enterprise.
                'active_enterprises_count' => null,
                // TODO: BUSINESS DECISION REQUIRED - readiness score bands (none defined; see ReadinessScorer).
                'enterprises_by_readiness_band' => null,
                // TODO: BUSINESS DECISION REQUIRED - escalation status set (only "open" exists today).
                'open_escalations_count' => AiEscalation::query()
                    ->whereIn('enterprise_id', $enterpriseIds())
                    ->awaitingStaff()->count(),
                'overdue_compliance_count' => $compliance->count(),
                'beacon_requested_indicators' => $this->requestedIndicators($user, $filters, $loggedInClients->count()),
                'referrals_by_status' => collect(array_keys(Referral::STATUS_LABELS))
                    ->map(fn (string $s) => ['status' => $s, 'label' => Referral::STATUS_LABELS[$s], 'count' => (int) ($byStatus[$s] ?? 0)])
                    ->all(),
            ],
            'recent_referrals' => $recentReferrals,
            'logged_in_clients' => $loggedInClients->all(),
        ];
    }

    /**
     * Enterprises whose SME member completed a successful login.
     *
     * @param  array{from: ?string, to: ?string, sector: ?string, region: ?string, gender: ?string}  $filters
     * @return \Illuminate\Support\Collection<int, array{public_id: string, business_name: string, last_login_at: string|null}>
     */
    private function loggedInClients(User $user, array $filters)
    {
        return $this->enterpriseScope($user, $filters)
            ->whereHas('members', function ($query): void {
                $query->where('role', UserRole::SmeUser->value)
                    ->whereNotNull('last_login_at');
            })
            ->with(['members' => function ($query): void {
                $query->where('role', UserRole::SmeUser->value)
                    ->whereNotNull('last_login_at')
                    ->orderByDesc('last_login_at');
            }])
            ->orderBy('business_name')
            ->get()
            ->map(function (Enterprise $enterprise) {
                $lastLogin = $enterprise->members->max('last_login_at');

                return [
                    'public_id' => $enterprise->public_id,
                    'business_name' => $enterprise->business_name,
                    'last_login_at' => $lastLogin?->toIso8601String(),
                ];
            })
            ->sortByDesc('last_login_at')
            ->values();
    }

    /**
     * Indicators named in Beacon's written decision.
     *
     * @param  array{from?: string|null, to?: string|null, sector?: string|null, region?: string|null, gender?: string|null}  $filters
     * @return list<array{key: string, label: string, count: int|null, basis: string}>
     */
    private function requestedIndicators(User $user, array $filters, int $loggedInCount): array
    {
        $scope = fn () => $this->enterpriseScope($user, $filters);
        $ids = fn () => $scope()->select('id');

        $bandCount = function (string $label, bool $excludeNot = false) use ($ids): int {
            return \App\Models\ReadinessAssessment::query()
                ->whereIn('enterprise_id', $ids())
                ->where('status', 'finalized')
                ->whereIn('id', function ($query) {
                    $query->selectRaw('max(id)')->from('readiness_assessments')->where('status', 'finalized')->groupBy('enterprise_id');
                })
                ->with('currentSnapshot')
                ->get()
                ->filter(function ($assessment) use ($label, $excludeNot) {
                    $band = $assessment->currentSnapshot?->band;
                    $name = is_array($band) ? (string) ($band['label_ar'] ?? $band['name'] ?? '') : (string) $band;
                    if ($excludeNot && str_contains($name, 'غير مؤهل')) {
                        return false;
                    }

                    return str_contains($name, $label);
                })
                ->count();
        };

        $nonRenewing = null;
        if (\Illuminate\Support\Facades\Schema::hasTable('enterprise_subscriptions')) {
            $nonRenewing = \App\Models\EnterpriseSubscription::query()
                ->whereIn('enterprise_id', $ids())
                ->where(function ($query) {
                    $query->where('status', 'expired')
                        ->orWhere(function ($cancelled) {
                            $cancelled->where('status', 'cancelled')->whereDate('access_until', '<', now()->toDateString());
                        })
                        ->orWhere(function ($free) {
                            $free->whereNull('subscription_plan_id')
                                ->where('status', 'free_year')
                                ->whereDate('free_until', '<', now()->toDateString());
                        });
                })
                ->count();
        }

        return [
            ['key' => 'logged_in', 'label' => 'العملاء الذين سجّلوا الدخول', 'count' => $loggedInCount, 'basis' => 'منشأة دخل أحد مستخدميها إلى حسابه بنجاح'],
            ['key' => 'active', 'label' => 'عدد العملاء الفعالين', 'count' => null, 'basis' => 'خيارات لتعريف العميل الفعال تختار منها بيكون: (1) منشأة سجّلت عملية مالية واحدة على الأقل خلال آخر 30 يوماً. (2) منشأة دخل مستخدمها إلى المنصة خلال آخر 30 يوماً. (3) منشأة مرحلة برنامجها «مسجل».'],
            ['key' => 'registered', 'label' => 'العملاء المسجلون', 'count' => $scope()->where('programme_stage', 'registered')->count(), 'basis' => 'مرحلة البرنامج: مسجل'],
            ['key' => 'pending_registration', 'label' => 'العملاء قيد التسجيل', 'count' => $scope()->where('programme_stage', 'pending_registration')->count(), 'basis' => 'مرحلة البرنامج: قيد التسجيل'],
            ['key' => 'eligible_registration', 'label' => 'المؤهلون للتسجيل', 'count' => $scope()->whereIn('programme_stage', ['baseline_eligible'])->count(), 'basis' => 'مؤهلة بعد Baseline'],
            ['key' => 'qualified', 'label' => 'المؤهلون للتمويل', 'count' => $bandCount('مؤهل', true), 'basis' => 'نتيجة الجاهزية: مؤهل'],
            ['key' => 'in_qualification', 'label' => 'قيد التأهيل', 'count' => $bandCount('قيد التأهيل'), 'basis' => 'نتيجة الجاهزية: قيد التأهيل'],
            ['key' => 'not_qualified', 'label' => 'غير مؤهل', 'count' => $bandCount('غير مؤهل'), 'basis' => 'نتيجة الجاهزية: غير مؤهل'],
            ['key' => 'in_financing', 'label' => 'قيد التمويل', 'count' => Referral::query()->whereIn('enterprise_id', $ids())->whereIn('status', ['shared', 'under_review', 'info_requested'])->count(), 'basis' => 'إحالات مشتركة أو قيد المراجعة أو بانتظار معلومات'],
            ['key' => 'non_renewing', 'label' => 'عدد العملاء غير المجددين', 'count' => $nonRenewing, 'basis' => 'اشتراك منتهٍ أو ملغى بعد انتهاء المدة، أو سنة مجانية انتهت دون اشتراك'],
        ];
    }

    /**
     * @param  array{from?: string|null, to?: string|null, sector?: string|null, region?: string|null, gender?: string|null}  $filters
     * @return array{sectors: list<array{value: string, label: string}>, regions: list<array{value: string, label: string}>, genders: list<array{value: string, label: string}>}
     */
    public function filterOptions(User $user, array $filters = []): array
    {
        $base = $this->enterpriseScope($user, $this->normalizeFilters(array_diff_key($filters, array_flip(['sector', 'region', 'gender']))));

        $sectors = (clone $base)->whereNotNull('sector')->where('sector', '!=', '')
            ->distinct()->orderBy('sector')->pluck('sector')
            ->map(fn (string $s) => ['value' => $s, 'label' => $s])->values()->all();

        $locationLabels = \App\Support\SyrianGovernorates::arabic();
        $regions = (clone $base)->whereNotNull('location')->where('location', '!=', '')
            ->distinct()->orderBy('location')->pluck('location')
            ->map(fn (string $loc) => ['value' => $loc, 'label' => $locationLabels[$loc] ?? $loc])->values()->all();

        return [
            'sectors' => $sectors,
            'regions' => $regions,
            'genders' => [
                ['value' => 'female', 'label' => 'إناث فقط (حسب عدد الموظفات)'],
                ['value' => 'male', 'label' => 'ذكور فقط (حسب عدد الموظفين)'],
                ['value' => 'mixed', 'label' => 'مختلط'],
                ['value' => 'unknown', 'label' => 'غير محدد'],
            ],
        ];
    }

    /**
     * CSV rows matching the on-screen programme KPIs (same calculation as build()).
     *
     * @param  array{from?: string|null, to?: string|null, sector?: string|null, region?: string|null, gender?: string|null}  $filters
     * @return array{0: list<string>, 1: list<list<string>>}
     */
    public function exportRows(User $user, array $filters = []): array
    {
        $programme = $this->build($user, $filters);
        $headers = ['المؤشر', 'القيمة'];
        $rows = [
            ['نطاق العرض', $programme['scope'] === 'all' ? 'كل المنشآت' : 'المنشآت المسندة'],
            ['عدد المنشآت', (string) $programme['kpis']['enterprises_count']],
            ['استفسارات مفتوحة', (string) $programme['kpis']['open_escalations_count']],
            ['مواعيد امتثال متأخرة', (string) $programme['kpis']['overdue_compliance_count']],
        ];
        foreach ($programme['kpis']['beacon_requested_indicators'] ?? [] as $indicator) {
            $rows[] = [$indicator['label'], $indicator['count'] === null ? '—' : (string) $indicator['count']];
        }
        foreach ($programme['kpis']['referrals_by_status'] as $status) {
            $rows[] = ['إحالات — '.$status['label'], (string) $status['count']];
        }
        $rows[] = [];
        $rows[] = ['العملاء الذين سجّلوا الدخول', ''];
        $rows[] = ['المنشأة', 'آخر دخول'];
        foreach ($programme['logged_in_clients'] ?? [] as $client) {
            $rows[] = [
                $client['business_name'],
                $client['last_login_at'] !== null ? substr($client['last_login_at'], 0, 10) : '',
            ];
        }
        $rows[] = [];
        $rows[] = ['آخر الإحالات', ''];
        $rows[] = ['المعرف', 'المنشأة', 'الجهة', 'الحالة', 'آخر تحديث'];
        foreach ($programme['recent_referrals'] as $referral) {
            $rows[] = [
                $referral['public_id'],
                $referral['enterprise']['business_name'] ?? '',
                $referral['institution'] ?? '',
                $referral['status_label'],
                $referral['updated_at'] !== null ? substr($referral['updated_at'], 0, 10) : '',
            ];
        }

        return [$headers, $rows];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{from: ?string, to: ?string, sector: ?string, region: ?string, gender: ?string}
     */
    public function normalizeFilters(array $filters): array
    {
        $gender = $filters['gender'] ?? null;
        if (! in_array($gender, ['female', 'male', 'mixed', 'unknown'], true)) {
            $gender = null;
        }

        return [
            'from' => filled($filters['from'] ?? null) ? (string) $filters['from'] : null,
            'to' => filled($filters['to'] ?? null) ? (string) $filters['to'] : null,
            'sector' => filled($filters['sector'] ?? null) ? (string) $filters['sector'] : null,
            'region' => filled($filters['region'] ?? null) ? (string) $filters['region'] : null,
            'gender' => $gender,
        ];
    }

    /**
     * @param  array{from: ?string, to: ?string, sector: ?string, region: ?string, gender: ?string}  $filters
     */
    private function enterpriseScope(User $user, array $filters): Builder
    {
        $query = $user->role === UserRole::BeaconAdmin
            ? Enterprise::query()
            : Enterprise::query()->whereHas('advisors', fn ($q) => $q->whereKey($user->id));

        if ($filters['sector'] !== null) {
            $query->where('sector', $filters['sector']);
        }
        if ($filters['region'] !== null) {
            $query->where('location', $filters['region']);
        }
        if ($filters['gender'] !== null) {
            $query->where(function (Builder $q) use ($filters): void {
                match ($filters['gender']) {
                    'female' => $q->where('female_employee_count', '>', 0)
                        ->where(fn (Builder $inner) => $inner->whereNull('male_employee_count')->orWhere('male_employee_count', 0)),
                    'male' => $q->where('male_employee_count', '>', 0)
                        ->where(fn (Builder $inner) => $inner->whereNull('female_employee_count')->orWhere('female_employee_count', 0)),
                    'mixed' => $q->where('female_employee_count', '>', 0)->where('male_employee_count', '>', 0),
                    'unknown' => $q->where(function (Builder $inner): void {
                        $inner->where(fn (Builder $x) => $x->whereNull('female_employee_count')->orWhere('female_employee_count', 0))
                            ->where(fn (Builder $x) => $x->whereNull('male_employee_count')->orWhere('male_employee_count', 0));
                    }),
                    default => null,
                };
            });
        }

        return $query;
    }
}
