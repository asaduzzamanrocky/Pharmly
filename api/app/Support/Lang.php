<?php

namespace App\Support;

use Illuminate\Support\Facades\App;

/**
 * The two languages of the system. Texts are written in English in the code and looked up with __('English text', [...]);
 * Bangla for them lives in lang/bn.json (English text as the key, :name placeholders). A text without a Bangla line stays English.
 * Numbers, medicine names, strengths and dosage are always passed as placeholders and never translated.
 */
final class Lang
{
    public const SUPPORTED = ['en', 'bn'];

    public static function normalize(?string $value): string
    {
        $v = strtolower(substr(trim((string) $value), 0, 2));

        return in_array($v, self::SUPPORTED, true) ? $v : 'en';
    }

    /** Runs $fn in the language of $holder (a User or StoreAccount with a `language` column); English when there is none. */
    public static function in(?object $holder, callable $fn): mixed
    {
        $before = App::getLocale();
        App::setLocale(self::normalize($holder?->language ?? null));
        try {
            return $fn();
        } finally {
            App::setLocale($before);
        }
    }
}
