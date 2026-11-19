<?php

namespace App\Support;

/** Removes personal details (phone numbers, e-mail addresses) from free text and from nested data. */
final class Privacy
{
    /** Keys whose text is personal free text (customer chat, patient details, notes): replaced as a whole. */
    public const PERSONAL_KEYS = ['prompt', 'result', 'message', 'text', 'body', 'note', 'notes', 'patient', 'patient_name', 'patient_phone', 'phone', 'sender', 'email', 'recipient', 'address'];

    /** Keys that are never touched: the record of what was changed, from what to what. */
    public const KEEP_KEYS = ['changes', 'before', 'after'];

    public static function mask(?string $text): ?string
    {
        if ($text === null || $text === '') {
            return $text;
        }
        $text = preg_replace('/[\w.+\-]+@[\w\-]+\.[\w.\-]+/u', '[email]', $text) ?? $text;
        // Bangladesh mobile numbers in any common writing (01712345678, +880 1712-345678, 8801712345678) and any other long digit run.
        $text = preg_replace('/(?<!\d)(?:\+?880|0)[\s\-]?1[3-9](?:[\s\-]?\d){8}(?!\d)/', '[phone]', $text) ?? $text;

        return preg_replace('/(?<!\d)\+?\d(?:[\s\-]?\d){8,14}(?!\d)/', '[phone]', $text) ?? $text;
    }

    /**
     * @param  mixed  $value  nested arrays / scalars from an audit row's meta
     * @return mixed same shape, with personal text removed
     */
    public static function scrub(mixed $value, ?string $key = null, ?array $personalKeys = null): mixed
    {
        $personalKeys ??= self::PERSONAL_KEYS;
        if ($key !== null && in_array($key, self::KEEP_KEYS, true)) {
            return $value;
        }
        if (is_array($value)) {
            $out = [];
            foreach ($value as $k => $v) {
                // A list under a personal key (e.g. the lines of `display`) is personal as a whole.
                $out[$k] = self::scrub($v, is_string($k) ? $k : (is_string($key) && in_array($key, $personalKeys, true) ? $key : null), $personalKeys);
            }

            return $out;
        }
        if (is_string($value)) {
            return $key !== null && in_array($key, $personalKeys, true) ? '[removed]' : self::mask($value);
        }

        return $value;
    }
}
