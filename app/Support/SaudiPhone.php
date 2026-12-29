<?php

namespace App\Support;

final class SaudiPhone
{
    private const ARABIC_DIGITS = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
    ];

    /** Returns +9665XXXXXXXX, or the input when it is not a Saudi mobile. */
    public static function normalize(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', strtr($phone, self::ARABIC_DIGITS)) ?? '';

        return preg_match('/^(?:(?:00)?966)?0?(5\d{8})$/', $digits, $match)
            ? '+966'.$match[1]
            : trim($phone);
    }

    public static function isMobile(string $normalized): bool
    {
        return preg_match('/^\+9665\d{8}$/', $normalized) === 1;
    }
}
