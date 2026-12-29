<?php

namespace App\Support\TwoFactor;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

class TwoFactorService
{
    public function __construct(private readonly Google2FA $google2fa) {}

    public function enabled(): bool
    {
        return (bool) config('mfa.enabled');
    }

    public function appliesTo(?User $user): bool
    {
        return $user instanceof User
            && $this->enabled()
            && in_array($user->role?->value, (array) config('mfa.roles', []), true);
    }

    /** A password-verified login must pass the second factor before a session is granted. */
    public function challengeRequired(User $user): bool
    {
        return $this->appliesTo($user) && $user->hasApprovedTwoFactor();
    }

    /** Whether enrollment is eventually mandatory for this role (grace may still be open). */
    public function enrollmentEnforced(): bool
    {
        return $this->enabled() && config('mfa.enforce_after_days') !== null;
    }

    private function enforcementApplies(User $user): bool
    {
        return in_array($user->role?->value, (array) config('mfa.enforced_roles', ['beacon_admin', 'technical_admin']), true);
    }

    /** Deadline after which an unenrolled eligible admin must complete MFA setup. */
    public function enrollmentDeadline(User $user): ?CarbonInterface
    {
        if (! $this->appliesTo($user) || ! $this->enrollmentEnforced() || ! $this->enforcementApplies($user)) {
            return null;
        }

        $days = (int) config('mfa.enforce_after_days');
        $from = config('mfa.enforced_from')
            ? Carbon::parse((string) config('mfa.enforced_from'))->startOfDay()
            : ($user->created_at?->copy() ?? now());

        return $from->copy()->addDays(max(0, $days));
    }

    /**
     * Unenrolled eligible admin whose grace period has ended must stay on MFA setup
     * until enrollment is confirmed.
     */
    public function enrollmentRequired(User $user): bool
    {
        if (! $this->appliesTo($user) || $user->hasConfirmedTwoFactor()) {
            return false;
        }

        $deadline = $this->enrollmentDeadline($user);

        return $deadline !== null && $deadline->isPast();
    }

    /** Self-disable is blocked while enrollment remains mandatory for the role. */
    public function mayDisable(User $user): bool
    {
        return $this->appliesTo($user)
            && $user->hasConfirmedTwoFactor()
            && ! ($this->enrollmentEnforced() && $this->enforcementApplies($user));
    }

    public function generateSecret(): string
    {
        return $this->google2fa->generateSecretKey(32);
    }

    public function qrCodeSvg(User $user, string $secret): string
    {
        $url = $this->google2fa->getQRCodeUrl((string) config('mfa.issuer'), $user->email, $secret);

        $writer = new Writer(new ImageRenderer(new RendererStyle(192, 1), new SvgImageBackEnd));

        return $writer->writeString($url);
    }

    /** Verifies a TOTP code and rejects reuse of an already accepted time step. */
    public function verifyCode(User $user, string $code): bool
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';
        if (! preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        return DB::transaction(function () use ($user, $code): bool {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            $secret = $locked->two_factor_secret;
            if ($secret === null) {
                return false;
            }
            $timestep = $this->google2fa->verifyKeyNewer(
                $secret, $code, $locked->two_factor_last_timestep ?? 0,
                (int) config('mfa.window', 1),
            );
            if ($timestep === false) {
                return false;
            }
            if ($timestep === true) {
                $timestep = $this->google2fa->getTimestamp();
            }
            $locked->forceFill(['two_factor_last_timestep' => (int) $timestep])->save();
            $user->refresh();

            return true;
        });
    }

    /**
     * Generates new plain recovery codes and stores only their hashes.
     *
     * @return list<string> plain codes, shown to the user once
     */
    public function regenerateRecoveryCodes(User $user): array
    {
        $plain = [];

        for ($i = 0; $i < (int) config('mfa.recovery_codes', 8); $i++) {
            $plain[] = Str::upper(Str::random(5).'-'.Str::random(5));
        }

        $user->forceFill([
            'two_factor_recovery_codes' => array_map(fn (string $c) => Hash::make($c), $plain),
        ])->save();

        return $plain;
    }

    /** Consumes a recovery code; each code works exactly once. */
    public function useRecoveryCode(User $user, string $code): bool
    {
        $code = Str::upper(trim($code));

        return DB::transaction(function () use ($user, $code): bool {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            $hashes = $locked->two_factor_recovery_codes ?? [];
            foreach ($hashes as $index => $hash) {
                if (Hash::check($code, $hash)) {
                    unset($hashes[$index]);
                    $locked->forceFill(['two_factor_recovery_codes' => array_values($hashes)])->save();
                    $user->refresh();

                    return true;
                }
            }

            return false;
        });
    }

    public function remainingRecoveryCodes(User $user): int
    {
        return count($user->two_factor_recovery_codes ?? []);
    }

    public function disable(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_timestep' => null,
            'two_factor_approved_at' => null,
            'two_factor_approved_by' => null,
        ])->save();
    }
}
