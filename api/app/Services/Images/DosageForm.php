<?php

namespace App\Services\Images;

/**
 * The kind of a dosage form (the catalogue has many spellings). The same twelve kinds, rules and order as storefront/src/lib/placeholder.ts:
 * it decides which placeholder drawing a medicine gets and which generic illustration may be shown for it.
 */
class DosageForm
{
    public const KINDS = ['tablet', 'capsule', 'syrup', 'suspension', 'drops', 'injection', 'cream', 'ointment', 'gel', 'inhaler', 'sachet', 'other'];

    /** First match wins. */
    private const RULES = [
        'inhaler' => '/inhal|nebul|rotacap|aerosol|puffer/',
        'drops' => '/drop/',
        'injection' => '/inject|infus|vial|ampoule|ampule|\biv\b/',
        'sachet' => '/sachet/',
        'capsule' => '/capsule|softgel|soft gel|\bcap\b/',
        'tablet' => '/tablet|\btab\b|caplet|lozenge|chewable/',
        'suspension' => '/suspension/',
        'syrup' => '/syrup|solution|elixir|liquid|emulsion/',
        'ointment' => '/ointment/',
        'gel' => '/\bgel\b/',
        'cream' => '/cream|lotion|paste|balm/',
    ];

    public static function kind(?string $form): string
    {
        $f = mb_strtolower(trim((string) $form));
        if ($f === '') {
            return 'other';
        }
        foreach (self::RULES as $kind => $pattern) {
            if (preg_match($pattern, $f)) {
                return $kind;
            }
        }

        return 'other';
    }

    /** "500 MG" and "500mg" are the same strength. */
    public static function strength(?string $s): string
    {
        $s = str_replace(['µg', 'μg'], 'mcg', mb_strtolower((string) $s));

        return (string) preg_replace('/\s+/u', '', $s);
    }
}
