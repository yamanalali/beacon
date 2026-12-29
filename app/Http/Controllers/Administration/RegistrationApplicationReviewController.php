<?php

namespace App\Http\Controllers\Administration;

use App\Actions\Audit\RecordAuditLog;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Enterprise;
use App\Models\RegistrationApplication;
use App\Models\User;
use App\Models\UserInvitation;
use App\Notifications\RegistrationApplicationDecisionNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RegistrationApplicationReviewController extends Controller
{
    public function index(): Response
    {
        $applications = RegistrationApplication::query()
            ->latest()
            ->paginate(20)
            ->through(fn (RegistrationApplication $application) => [
                'public_id' => $application->public_id,
                'name' => $application->name,
                'email' => $application->email,
                'phone' => $application->phone,
                'business_name' => $application->business_name,
                'city' => $application->city,
                'notes' => $application->notes,
                'status' => $application->status,
                'status_label' => self::statusLabel((string) $application->status),
                'review_note' => $application->review_note,
                'created_at' => $application->created_at?->toDateTimeString(),
            ]);

        return Inertia::render('Administration/RegistrationApplications', [
            'applications' => $applications,
        ]);
    }

    public function decide(Request $request, RegistrationApplication $application, RecordAuditLog $audit): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected', 'needs_completion'])],
            'review_note' => ['nullable', 'required_if:decision,needs_completion,rejected', 'string', 'max:2000'],
        ], [
            'review_note.required_if' => 'اكتب ملاحظة توضح للعميل سبب الرفض أو البيانات المطلوب استكمالها.',
        ]);

        abort_if(in_array($application->status, ['approved', 'rejected'], true) && $data['decision'] === 'approved', 409);

        if ($data['decision'] === 'approved') {
            if (User::query()->whereRaw('LOWER(email) = ?', [mb_strtolower($application->email)])->exists()) {
                throw ValidationException::withMessages([
                    'decision' => 'يوجد حساب مسجّل بهذا البريد. لا يمكن إنشاء منشأة جديدة ودعوة مكررة — راجع الحساب أو اطلب بريداً آخر.',
                ]);
            }
            app(\App\Services\Subscriptions\SubscriptionService::class)->assertFreeYearSlotAvailable();
        }

        $invitationUrl = null;
        $completionUrl = null;

        DB::transaction(function () use ($application, $data, $request, $audit, &$invitationUrl, &$completionUrl): void {
            $application = RegistrationApplication::query()->lockForUpdate()->findOrFail($application->id);
            $application->status = $data['decision'];
            $application->review_note = $data['review_note'] ?? null;
            $application->reviewed_by = $request->user()->id;
            $application->reviewed_at = now();

            if ($data['decision'] === 'approved') {
                $enterprise = Enterprise::query()->create([
                    'business_name' => $application->business_name,
                    'location' => $this->locationFromCity($application->city),
                    'contact_email' => $application->email,
                    'contact_phone' => $application->phone,
                    'contact_name' => $application->name,
                    'programme_stage' => 'pending_registration',
                    'created_by' => $request->user()->id,
                ]);

                $token = Str::random(64);
                $invitation = UserInvitation::query()->updateOrCreate(
                    ['email' => strtolower($application->email)],
                    [
                        'name' => $application->name,
                        'role' => UserRole::SmeUser->value,
                        'enterprise_id' => $enterprise->id,
                        'mfi_institution_id' => null,
                        'token_hash' => hash('sha256', $token),
                        'invited_by' => $request->user()->id,
                        'expires_at' => now()->addDays(7),
                        'accepted_at' => null,
                        'revoked_at' => null,
                    ],
                );
                $application->invitation_id = $invitation->id;
                $invitationUrl = route('invitations.accept', $token);

                \App\Models\EnterpriseSubscription::query()->firstOrCreate(
                    ['enterprise_id' => $enterprise->id],
                    [
                        'status' => 'free_year',
                        'billing_cycle' => 'monthly',
                        'payer' => 'mixed',
                        'starts_on' => now()->toDateString(),
                        'free_until' => now()->addYear()->toDateString(),
                    ],
                );
            }

            if ($data['decision'] === 'needs_completion') {
                $token = Str::random(64);
                $application->completion_token_hash = hash('sha256', $token);
                $completionUrl = route('register.complete', $token);
            }

            $application->save();

            $audit->record($request->user(), 'registration_application.'.$data['decision'], $application, [
                'email' => $application->email,
                'note' => $application->review_note,
            ]);
        });

        $message = match ($data['decision']) {
            'approved' => 'وافقت بيكون على طلب انضمامك. افتح الرابط لإنشاء حسابك واختيار كلمة المرور.',
            'rejected' => 'لم تتم الموافقة على طلب انضمامك.'.(filled($data['review_note'] ?? null) ? ' الملاحظة: '.$data['review_note'] : ''),
            default => 'طلبت بيكون استكمال بيانات طلب الانضمام.'.(filled($data['review_note'] ?? null) ? ' المطلوب: '.$data['review_note'] : ''),
        };

        Notification::route('mail', $application->email)->notify(new RegistrationApplicationDecisionNotification(
            self::statusLabel($data['decision']),
            $message,
            $invitationUrl ?? $completionUrl,
            $invitationUrl ? 'إنشاء الحساب' : ($completionUrl ? 'استكمال البيانات' : null),
        ));

        return back()
            ->with('success', 'تم حفظ القرار وإرسال إشعار إلى العميل.')
            ->with('invitation_link', $invitationUrl);
    }

    public function completionForm(string $token): Response
    {
        $application = $this->completionApplication($token);

        return Inertia::render('Auth/CompleteRegistration', [
            'token' => $token,
            'application' => [
                'name' => $application->name,
                'email' => $application->email,
                'phone' => $application->phone,
                'business_name' => $application->business_name,
                'city' => $application->city,
                'notes' => $application->notes,
                'review_note' => $application->review_note,
            ],
        ]);
    }

    public function complete(Request $request, string $token): RedirectResponse
    {
        $application = $this->completionApplication($token);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'business_name' => ['required', 'string', 'max:180'],
            'city' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $application->fill($data);
        $application->status = 'pending';
        $application->completion_token_hash = null;
        $application->save();

        User::query()
            ->where('role', UserRole::BeaconAdmin->value)
            ->where('is_active', true)
            ->get()
            ->each(fn (User $admin) => $admin->notify(new \App\Notifications\RegistrationApplicationUpdatedNotification($application->business_name)));

        return redirect()->route('register')->with('success', 'تم إرسال البيانات المستكملة إلى بيكون للمراجعة.');
    }

    private function completionApplication(string $token): RegistrationApplication
    {
        $application = RegistrationApplication::query()
            ->where('completion_token_hash', hash('sha256', $token))
            ->where('status', 'needs_completion')
            ->first();

        abort_if($application === null, 410);

        return $application;
    }

    private function locationFromCity(?string $city): ?string
    {
        $city = trim((string) $city);
        foreach (\App\Support\SyrianGovernorates::arabic() as $code => $label) {
            if ($city === $label || $city === $code) {
                return $code;
            }
        }

        return null;
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            'approved' => 'موافقة',
            'rejected' => 'رفض',
            'needs_completion' => 'استكمال بيانات',
            default => 'قيد المراجعة',
        };
    }
}
