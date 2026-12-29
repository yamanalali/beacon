<?php

namespace App\Http\Controllers\Administration;

use App\Actions\Audit\RecordAuditLog;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TwoFactorApprovalController extends Controller
{
    public function approve(Request $request, User $user, RecordAuditLog $audit): RedirectResponse
    {
        abort_if($user->two_factor_confirmed_at === null, 422);
        $user->forceFill([
            'two_factor_approved_at' => now(),
            'two_factor_approved_by' => $request->user()->id,
        ])->save();
        $audit->record($request->user(), 'mfa.approved', $user, []);

        return back()->with('success', 'وافق مدير بيكون على التحقق بخطوتين لهذا الحساب.');
    }
}
