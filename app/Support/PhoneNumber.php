<?php

namespace App\Support;

final class PhoneNumber
{
    /**
     * Normalize Syrian-style phone numbers to a comparable digit string.
     * Returns null when the value does not contain enough digits.
     */
    public static function normalize(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        $map = [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ];

        $digits = preg_replace('/\D+/', '', strtr($phone, $map)) ?? '';

        if (str_starts_with($digits, '00963')) {
            $digits = substr($digits, 5);
        } elseif (str_starts_with($digits, '963')) {
            $digits = substr($digits, 3);
        }

        if (str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        return strlen($digits) >= 8 ? $digits : null;
    }
}
