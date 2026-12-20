<?php

namespace App\Support;

/**
 * Normalizes Indonesian phone numbers to the format courier aggregators
 * accept: digits starting with 0 or 62, never +62 (Komerce rejects the
 * plus form). Returns null when the input cannot be a valid number.
 */
class IndonesianPhoneNumber
{
    public static function normalize(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';

        if ($digits === '') {
            return null;
        }

        // 62... and 0... are both accepted by Komerce; keep the form the
        // merchant entered, minus formatting characters and the plus sign.
        if (preg_match('/^(?:0|62)\d{8,14}$/', $digits) !== 1) {
            return null;
        }

        return $digits;
    }

    public static function isValid(?string $phone): bool
    {
        return self::normalize($phone) !== null;
    }
}
