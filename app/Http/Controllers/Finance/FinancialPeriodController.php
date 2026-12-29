<?php

namespace App\Http\Controllers\Finance;

use App\Actions\Audit\RecordAuditLog;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Enterprise;
use App\Models\FinancialPeriod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class FinancialPeriodController extends Controller
{
    public function store(Request $request, Enterprise $enterprise, RecordAuditLog $audit): RedirectResponse
    {
        Gate::authorize('update', $enterprise);
        abort_unless(in_array($request->user()->role, [UserRole::BeaconAdmin, UserRole::BeaconAdvisor, UserRole::SmeUser], true), 403);

        $data = $request->validate([
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
        ]);

        $period = FinancialPeriod::query()->updateOrCreate(
            [
                'enterprise_id' => $enterprise->id,
                'period_start' => $data['period_start'],
                'period_end' => $data['period_end'],
            ],
            ['closed_at' => now(), 'closed_by' => $request->user()->id],
        );
        $audit->record($request->user(), 'financial_period.closed', $period, $data);

        return back()->with('success', 'تم إغلاق الفترة. لا يمكن إضافة عمليات جديدة داخلها.');
    }

    public function reopen(Request $request, FinancialPeriod $period, RecordAuditLog $audit): RedirectResponse
    {
        Gate::authorize('update', $period->enterprise);
        abort_unless($request->user()->role === UserRole::BeaconAdmin, 403);
        $period->update(['closed_at' => null, 'closed_by' => null]);
        $audit->record($request->user(), 'financial_period.reopened', $period, []);

        return back()->with('success', 'تمت إعادة فتح الفترة.');
    }
}
