<?php

namespace App\Enums;

/**
 * Programme journey stage for an SME.
 *
 * Beacon decision: قيد التسجيل - مسجل - ملغي.
 * Earlier stage codes remain readable so existing records keep their labels.
 */
enum EnterpriseProgrammeStage: string
{
    case PendingRegistration = 'pending_registration';
    case Registered = 'registered';
    case Cancelled = 'cancelled';

    case Onboarding = 'onboarding';
    case Baseline = 'baseline';
    case BaselineEligible = 'baseline_eligible';
    case BaselineIneligible = 'baseline_ineligible';
    case Records = 'records';
    case Compliance = 'compliance';
    case Readiness = 'readiness';
    case Referral = 'referral';
    case ActiveSupport = 'active_support';

    public function label(): string
    {
        return match ($this) {
            self::PendingRegistration => 'قيد التسجيل',
            self::Registered => 'مسجل',
            self::Cancelled => 'ملغي',
            self::Onboarding => 'التسجيل الأولي',
            self::Baseline => 'تقييم Baseline',
            self::BaselineEligible => 'مؤهلة بعد Baseline',
            self::BaselineIneligible => 'غير مؤهلة بعد Baseline',
            self::Records => 'بناء السجلات المالية',
            self::Compliance => 'الامتثال والوثائق',
            self::Readiness => 'الجاهزية للإحالة',
            self::Referral => 'الإحالة التمويلية',
            self::ActiveSupport => 'متابعة ودعم',
        };
    }

    public function hint(): string
    {
        return match ($this) {
            self::PendingRegistration => 'المنشأة قيد التسجيل',
            self::Registered => 'المنشأة مسجلة',
            self::Cancelled => 'تسجيل المنشأة ملغي',
            self::Onboarding => 'المنشأة دخلت البرنامج وملء الملف الأساسي',
            self::Baseline => 'استبيان Baseline قيد الاستكمال أو المراجعة',
            self::BaselineEligible => 'اجتازت فحوصات أهلية Baseline',
            self::BaselineIneligible => 'لم تستوفِ شروط الأهلية الحالية',
            self::Records => 'التركيز على المعاملات والسجلات المالية',
            self::Compliance => 'استكمال المتطلبات والوثائق النظامية',
            self::Readiness => 'التحضير لملف الإحالة والتمويل',
            self::Referral => 'إحالة فعّالة أو قيد المتابعة مع جهة تمويل',
            self::ActiveSupport => 'دعم استشاري مستمر بعد التقدم',
        };
    }

    public function isSelectable(): bool
    {
        return in_array($this, [self::PendingRegistration, self::Registered, self::Cancelled], true);
    }

    /**
     * @return list<self>
     */
    public static function selectable(): array
    {
        return array_values(array_filter(self::cases(), fn (self $stage) => $stage->isSelectable()));
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function tryFromMixed(?string $value): ?self
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $direct = self::tryFrom($value);
        if ($direct) {
            return $direct;
        }

        $normalized = trim(mb_strtolower($value));

        return match ($normalized) {
            'قيد التسجيل' => self::PendingRegistration,
            'مسجل' => self::Registered,
            'ملغي' => self::Cancelled,
            'التسجيل الأولي', 'تسجيل أولي' => self::Onboarding,
            'تقييم baseline', 'baseline' => self::Baseline,
            'بناء السجلات المالية', 'السجلات المالية' => self::Records,
            'الامتثال والوثائق', 'الامتثال' => self::Compliance,
            'الجاهزية للإحالة', 'الجاهزية' => self::Readiness,
            'الإحالة التمويلية', 'الإحالة' => self::Referral,
            'متابعة ودعم', 'متابعة' => self::ActiveSupport,
            default => null,
        };
    }
}
