<?php

namespace App\Support;

final class SaudiPhone
{
    public static function normalize(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (str_starts_with($digits, '966') && strlen($digits) === 12) {
            return '+'.$digits;
        }

        if (str_starts_with($digits, '05') && strlen($digits) === 10) {
            return '+966'.substr($digits, 1);
        }

        if (str_starts_with($digits, '5') && strlen($digits) === 9) {
            return '+966'.$digits;
        }

        return trim($phone);
    }
}
