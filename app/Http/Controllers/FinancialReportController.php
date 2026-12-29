<?php

namespace App\Http\Controllers;

use App\Actions\Audit\RecordAuditLog;
use App\Models\Enterprise;
use App\Navigation\PageAccess;
use App\Services\FinancialReports\FinancialReportService;
use App\Services\FinancialReports\ReportExporter;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinancialReportController extends Controller
{
    public function entry(Request $request): RedirectResponse
    {
        // Same gate the sidebar uses (auth.can.*): only a user with an own enterprise has this page.
        Gate::authorize(PageAccess::REPORTS_ENTRY);

        return redirect()->route('enterprises.reports.show', PageAccess::ownEnterprise($request->user()));
    }

    public function show(Request $request, Enterprise $enterprise, FinancialReportService $service): Response
    {
        Gate::authorize('reports.view', $enterprise);
        [$key, $from, $to, $basis] = $this->params($request);

        return Inertia::render('FinancialReports/Show', [
            'enterprise' => ['public_id' => $enterprise->public_id, 'business_name' => $enterprise->business_name],
            'report' => $service->generate($key, $enterprise, $from, $to, $basis)->toArray(),
            'filters' => ['report' => $key, 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'basis' => $basis],
            'reports' => collect(FinancialReportService::reportLabels())->map(fn ($l, $v) => ['value' => $v, 'label' => $l])->values(),
            'bases' => collect(FinancialReportService::basisLabels())->map(fn ($l, $v) => ['value' => $v, 'label' => $l])->values(),
            'print' => $request->boolean('print'),
            'can_export' => $request->user()->can('reports.export', $enterprise),
            'can_close_period' => $request->user()->can('update', $enterprise)
                && in_array($request->user()->role, [\App\Enums\UserRole::BeaconAdmin, \App\Enums\UserRole::BeaconAdvisor, \App\Enums\UserRole::SmeUser], true),
            'can_reopen_period' => $request->user()->role === \App\Enums\UserRole::BeaconAdmin,
            'financial_periods' => \App\Models\FinancialPeriod::query()
                ->where('enterprise_id', $enterprise->id)
                ->whereNotNull('closed_at')
                ->orderByDesc('period_start')
                ->get()
                ->map(fn ($period) => [
                    'id' => $period->id,
                    'period_start' => $period->period_start?->toDateString(),
                    'period_end' => $period->period_end?->toDateString(),
                ]),
        ]);
    }

    public function export(Request $request, Enterprise $enterprise, string $format, FinancialReportService $service, ReportExporter $exporter, RecordAuditLog $audit): StreamedResponse
    {
        Gate::authorize('reports.export', $enterprise);
        abort_unless(in_array($format, ['csv', 'xlsx', 'pdf'], true), 404);
        [$key, $from, $to, $basis] = $this->params($request);

        $report = $service->generate($key, $enterprise, $from, $to, $basis);
        $audit->record($request->user(), 'report.exported', $enterprise, [
            'report' => $key, 'format' => $format, 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'basis' => $basis,
        ]);

        $filename = $key.'-'.$from->format('Ymd').'-'.$to->format('Ymd');

        return match ($format) {
            'csv' => $exporter->csv($report, $filename),
            'xlsx' => $exporter->xlsx($report, $filename),
            'pdf' => $exporter->pdf($report, $filename),
        };
    }

    /**
     * @return array{0: string, 1: CarbonImmutable, 2: CarbonImmutable, 3: string}
     */
    private function params(Request $request): array
    {
        $data = $request->validate([
            'report' => ['nullable', Rule::in(array_keys(FinancialReportService::REPORTS))],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'basis' => ['nullable', Rule::in(array_keys(FinancialReportService::BASES))],
        ]);

        // TODO: BUSINESS DECISION REQUIRED — default/allowed report periods. Default: current month.
        $today = \App\Support\ProgrammeClock::today();
        $from = isset($data['from']) ? CarbonImmutable::parse($data['from']) : $today->startOfMonth();
        $to = isset($data['to']) ? CarbonImmutable::parse($data['to']) : $today;

        return [$data['report'] ?? 'income_statement', $from->startOfDay(), $to->startOfDay(), $data['basis'] ?? 'accrual'];
    }
}
