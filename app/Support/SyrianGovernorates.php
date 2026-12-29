<?php

namespace App\Support;

/**
 * Beacon decision: the programme covers all Syrian governorates.
 */
class SyrianGovernorates
{
    /**
     * @return array<string, string>
     */
    public static function arabic(): array
    {
        return [
            'damascus' => 'دمشق',
            'rural_damascus' => 'ريف دمشق',
            'aleppo' => 'حلب',
            'homs' => 'حمص',
            'hama' => 'حماة',
            'latakia' => 'اللاذقية',
            'tartus' => 'طرطوس',
            'idlib' => 'إدلب',
            'daraa' => 'درعا',
            'sweida' => 'السويداء',
            'quneitra' => 'القنيطرة',
            'deir_ez_zor' => 'دير الزور',
            'raqqa' => 'الرقة',
            'hasakah' => 'الحسكة',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function english(): array
    {
        return [
            'damascus' => 'Damascus',
            'rural_damascus' => 'Rural Damascus',
            'aleppo' => 'Aleppo',
            'homs' => 'Homs',
            'hama' => 'Hama',
            'latakia' => 'Latakia',
            'tartus' => 'Tartus',
            'idlib' => 'Idlib',
            'daraa' => 'Daraa',
            'sweida' => 'As-Suwayda',
            'quneitra' => 'Quneitra',
            'deir_ez_zor' => 'Deir ez-Zor',
            'raqqa' => 'Raqqa',
            'hasakah' => 'Al-Hasakah',
        ];
    }

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_keys(self::arabic());
    }

    public static function label(?string $code, ?string $locale = null): string
    {
        if ($code === null || $code === '') {
            return '';
        }

        $locale ??= app()->getLocale();
        $labels = $locale === 'en' ? self::english() : self::arabic();

        return $labels[$code] ?? $code;
    }
}
