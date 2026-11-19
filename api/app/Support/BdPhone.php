<?php

namespace App\Support;

/** Bangladesh phone numbers: what is accepted, how it is stored (national form) and the links built from it. */
final class BdPhone
{
    /** Mobile: 01[3-9] and 8 more digits. Landline: 0, an area digit 2-9 and 6 to 9 more digits (for example 02 and an 8-digit Dhaka number). */
    private const MOBILE = '/^01[3-9]\d{8}$/';

    private const LANDLINE = '/^0[2-9]\d{6,9}$/';

    /** Spaces, dashes, dots and brackets removed; +880 / 880 become the leading 0. Returns null when it is not a Bangladesh number. */
    public static function normalize(?string $value, bool $mobileOnly = false): ?string
    {
        $clean = preg_replace('/[\s\-().]/', '', trim((string) $value)) ?? '';
        if (preg_match('/^\+?880(\d{9,10})$/', $clean, $m)) {
            $clean = '0'.$m[1];
        }
        if (preg_match(self::MOBILE, $clean)) {
            return $clean;
        }
        if (! $mobileOnly && preg_match(self::LANDLINE, $clean)) {
            return $clean;
        }

        return null;
    }

    /** +8801712345678 (for tel: links and wa.me). */
    public static function e164(string $national): string
    {
        return '+880'.substr($national, 1);
    }

    public static function telHref(?string $national): ?string
    {
        return $national ? 'tel:'.self::e164($national) : null;
    }

    /** https://wa.me/8801712345678 */
    public static function whatsappHref(?string $national): ?string
    {
        return $national ? 'https://wa.me/'.ltrim(self::e164($national), '+') : null;
    }
}
