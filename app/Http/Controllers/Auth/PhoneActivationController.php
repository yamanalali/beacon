<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Audit\RecordAuditLog;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Enterprise;
use App\Models\User;
use App\Services\Subscriptions\SubscriptionService;
use App\Support\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PhoneActivationController extends Controller
{
    public const SESSION_ENTERPRISE = 'phone_activation_enterprise_id';

    /** form: the next account-page visit may render once. awaiting_submit: only the save request remains. */
    private const SESSION_STEP = 'phone_activation_step';

    public static function abandon(Request $request): void
    {
        $request->session()->forget([self::SESSION_ENTERPRISE, self::SESSION_STEP]);
    }

    public function create(Request $request): Response
    {
        self::abandon($request);

        return Inertia::render('Auth/ActivatePhone');
    }

    public function lookup(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:40'],
        ], [
            'phone.required' => 'أدخل رقم الهاتف.',
        ]);

        $enterprise = $this->matchEnterprise($data['phone']);

        if ($enterprise === null) {
            throw ValidationException::withMessages([
                'phone' => 'لم نجد منشأة بهذا الرقم. تواصل مع فريق بيكون.',
            ]);
        }

        if ($enterprise === false) {
            throw ValidationException::withMessages([
                'phone' => 'هذا الرقم مرتبط بأكثر من منشأة. تواصل مع فريق بيكون.',
            ]);
        }

        if ($enterprise->members()->exists()) {
            throw ValidationException::withMessages([
                'phone' => 'هذه المنشأة لديها حساب. سجّل الدخول بالبريد وكلمة المرور.',
            ]);
        }

        $request->session()->put(self::SESSION_ENTERPRISE, $enterprise->id);
        $request->session()->put(self::SESSION_STEP, 'form');

        return redirect()->route('activate.account');
    }

    public function account(Request $request): Response|RedirectResponse
    {
        $enterprise = $this->pendingEnterprise($request);

        if ($enterprise === null || $request->session()->get(self::SESSION_STEP) !== 'form') {
            self::abandon($request);

            return redirect()->route('activate');
        }

        $request->session()->put(self::SESSION_STEP, 'awaiting_submit');

        return Inertia::render('Auth/ActivateAccount', [
            'business_name' => $enterprise->business_name,
        ]);
    }

    public function store(Request $request, RecordAuditLog $audit, SubscriptionService $subscriptions): RedirectResponse
    {
        $enterprise = $this->pendingEnterprise($request);
        $step = $request->session()->get(self::SESSION_STEP);

        if ($enterprise === null || ! in_array($step, ['form', 'awaiting_submit'], true)) {
            self::abandon($request);

            return redirect()->route('activate');
        }

        // A failed save returns to this page once. Leaving after that asks for the phone again.
        $request->session()->put(self::SESSION_STEP, 'form');

        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);

        $data = $request->validate([
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(6)],
        ], [
            'email.required' => 'أدخل البريد الإلكتروني.',
            'email.email' => 'البريد الإلكتروني غير صالح.',
            'email.unique' => 'هذا البريد مستخدم. سجّل الدخول أو اختر بريداً آخر.',
            'password.required' => 'أدخل كلمة المرور.',
            'password.confirmed' => 'تأكيد كلمة المرور غير مطابق.',
            'password.min' => 'كلمة المرور يجب أن تكون 6 أحرف على الأقل.',
        ]);

        DB::transaction(function () use ($request, $enterprise, $data, $audit, $subscriptions): void {
            $locked = Enterprise::query()->lockForUpdate()->findOrFail($enterprise->id);

            if ($locked->isArchived() || $locked->members()->exists()) {
                throw ValidationException::withMessages([
                    'email' => 'هذه المنشأة لديها حساب. سجّل الدخول بالبريد وكلمة المرور.',
                ]);
            }

            $subscriptions->assertCanAddUser($locked);

            $user = new User([
                'name' => $locked->owner_name ?: $locked->contact_name ?: $locked->business_name,
                'email' => $data['email'],
                'password' => $data['password'],
            ]);
            $user->forceFill([
                'role' => UserRole::SmeUser,
                'is_active' => true,
                'email_verified_at' => now(),
            ])->save();

            $locked->members()->attach($user->id);
            $subscriptions->forEnterprise($locked);
            $audit->record($user, 'user.phone_activated', $locked, [
                'user_id' => $user->id,
                'enterprise_id' => $locked->id,
            ]);
        });

        self::abandon($request);

        return redirect()->route('login')->with('success', 'تم حفظ الحساب. سجّل الدخول بالبريد وكلمة المرور اللذين اخترتهما.');
    }

    /**
     * @return Enterprise|false|null false means ambiguous match
     */
    private function matchEnterprise(string $phone): Enterprise|false|null
    {
        $normalized = PhoneNumber::normalize($phone);

        if ($normalized === null) {
            return null;
        }

        $matches = Enterprise::query()
            ->notArchived()
            ->whereNotNull('contact_phone')
            ->where('contact_phone', '!=', '')
            ->get(['id', 'business_name', 'contact_phone', 'owner_name', 'contact_name', 'archived_at'])
            ->filter(fn (Enterprise $enterprise) => PhoneNumber::normalize($enterprise->contact_phone) === $normalized)
            ->values();

        if ($matches->count() > 1) {
            return false;
        }

        return $matches->first();
    }

    private function pendingEnterprise(Request $request): ?Enterprise
    {
        $id = $request->session()->get(self::SESSION_ENTERPRISE);

        if (! is_numeric($id)) {
            return null;
        }

        $enterprise = Enterprise::query()->notArchived()->find((int) $id);

        if ($enterprise === null || $enterprise->members()->exists()) {
            self::abandon($request);

            return null;
        }

        return $enterprise;
    }
}
