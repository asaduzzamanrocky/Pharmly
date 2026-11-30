<?php

namespace App\Services\Images;

use App\Models\Generic;
use App\Models\Medicine;
use App\Services\ControlledList;
use App\Services\Directory\InterimScreen;
use Illuminate\Support\Collection;

/**
 * Decides what a found picture may be matched to, from the words in its title and description. It is strict on purpose: a wrong or doubtful
 * match is refused, never guessed.
 *
 *   high   = the generic, the strength and the dosage form are all named and a catalogue medicine has exactly that;
 *   medium = the generic is named and no other strength or form;
 *   refused = the generic is not named, another ingredient or a controlled name is named, or the picture names a strength or form that no
 *             medicine of the generic has.
 *
 * A picture is linked to one brand only when it is "high" AND names that brand AND only one medicine fits.
 */
class OpenImageMatcher
{
    /** Names that mean the same ingredient (both directions). */
    private const SYNONYMS = [
        'paracetamol' => ['acetaminophen'],
        'salbutamol' => ['albuterol'],
        'adrenaline' => ['epinephrine'],
        'noradrenaline' => ['norepinephrine'],
        'frusemide' => ['furosemide'],
        'furosemide' => ['frusemide'],
        'amoxycillin' => ['amoxicillin'],
        'amoxicillin' => ['amoxycillin'],
        'cephalexin' => ['cefalexin'],
        'cefalexin' => ['cephalexin'],
        'chlorpheniramine' => ['chlorphenamine'],
        'chlorphenamine' => ['chlorpheniramine'],
    ];

    /** @var list<string>|null every single-ingredient generic name of the catalogue, normalised */
    private ?array $names = null;

    public function __construct(private ControlledList $controlled, private InterimScreen $screen) {}

    public static function normalise(string $s): string
    {
        $s = str_replace(['µg', 'μg'], 'mcg', mb_strtolower($s));
        $s = (string) preg_replace('/(\d),(\d{3})\b/', '$1$2', $s);
        $s = (string) preg_replace('/(\d)\s*(mg|mcg|g|iu|ml)\b/u', '$1$2', $s);
        $s = (string) preg_replace('/\s*\/\s*/', '/', $s);
        $s = (string) preg_replace('/[^\p{L}\p{N}.\/%]+/u', ' ', $s);
        $s = (string) preg_replace('/(?<!\d)\.|\.(?!\d)/', ' ', $s);

        return trim((string) preg_replace('/\s+/u', ' ', $s));
    }

    private static function hasWords(string $haystack, string $needle): bool
    {
        return $needle !== '' && preg_match('/(?<![\p{L}\p{N}])'.preg_quote($needle, '/').'(?![\p{L}\p{N}])/u', $haystack) === 1;
    }

    /** @return list<string> */
    public function namesOf(Generic $g): array
    {
        $base = self::normalise($g->name);

        return array_values(array_unique(array_merge([$base], self::SYNONYMS[$base] ?? [])));
    }

    /** Strengths written in a text ("500mg", "120mg/5ml", "0.05%"). Plain volumes such as "100ml" are not strengths. @return list<string> */
    public static function strengthsIn(string $text): array
    {
        preg_match_all('/(?<![\p{L}\p{N}.])\d+(?:\.\d+)?(?:(?:mg|mcg|g|iu)(?:\/\d*(?:\.\d+)?(?:ml|g|dose|puff))?|\s?%)/u', $text, $m);

        return array_values(array_unique(array_map(fn ($x) => str_replace(' ', '', $x), $m[0])));
    }

    /** A bare number such as "650" in a title is usually a strength: it must be one a medicine of the generic has. Years and long ids are ignored. */
    private static function unknownNumber(string $text, Collection $medicines): ?string
    {
        preg_match_all('/(?<![\p{L}\p{N}.])(\d{2,4})(?![\p{L}\p{N}.%\/])/u', $text, $m);
        if (! $m[1]) {
            return null;
        }
        $known = $medicines->flatMap(function ($x) {
            preg_match_all('/\d+(?:\.\d+)?/', (string) $x->strength, $n);

            return $n[0];
        })->all();
        foreach ($m[1] as $n) {
            if (! ((int) $n >= 1900 && (int) $n <= 2100) && ! in_array($n, $known, true)) {
                return $n;
            }
        }

        return null;
    }

    /** The dosage-form kinds a text names. @return list<string> */
    public static function formsIn(string $text): array
    {
        $words = [
            'tablet' => 'tablets?|caplets?', 'capsule' => 'capsules?|softgels?', 'syrup' => 'syrup', 'suspension' => 'suspension',
            'drops' => 'drops', 'injection' => 'injection|injectable|vials?|ampoules?|infusion', 'cream' => 'cream|lotion', 'ointment' => 'ointment',
            'gel' => 'gel', 'inhaler' => 'inhaler|rotacaps?', 'sachet' => 'sachets?',
        ];
        $found = [];
        foreach ($words as $kind => $pattern) {
            if (preg_match('/(?<![\p{L}])(?:'.$pattern.')(?![\p{L}])/u', $text)) {
                $found[] = $kind;
            }
        }

        return $found;
    }

    /** A reason to refuse because of another or a forbidden ingredient, or null. */
    private function conflict(string $text, Generic $g, array $own): ?string
    {
        $words = explode(' ', $text);
        foreach ($this->screen->terms() as $term) {
            if (in_array($term, $words, true) && ! self::hasWords(implode(' ', $own), $term)) {
                return "names a controlled or scheduled ingredient ($term)";
            }
        }
        foreach (array_keys($this->controlled->keys()) as $key) {
            if (self::hasWords($text, $key) && ! self::hasWords(implode(' ', $own), $key)) {
                return "names a medicine on the controlled list ($key)";
            }
        }
        $this->names ??= Generic::query()->where('name', 'not like', '%+%')->pluck('name')->map(fn ($n) => self::normalise((string) $n))
            ->filter(fn ($n) => mb_strlen($n) >= 5)->unique()->values()->all();
        foreach ($this->names as $other) {
            if (str_contains($text, $other) && self::hasWords($text, $other) && ! in_array($other, $own, true)
                && ! collect($own)->contains(fn ($mine) => self::hasWords($mine, $other) || self::hasWords($other, $mine))) {
                return "names another ingredient ($other)";
            }
        }

        return null;
    }

    /**
     * @param  Collection<int,Medicine>  $medicines  the active, non-controlled medicines of the generic
     * @return array{ok:bool,reason?:string,confidence?:string,medicine_id?:?int,form?:?string,strength?:?string,note?:string}
     */
    public function evaluate(string $raw, Generic $g, Collection $medicines): array
    {
        $text = self::normalise($raw);
        $own = $this->namesOf($g);
        $named = null;
        foreach ($own as $n) {
            if (self::hasWords($text, $n)) {
                $named = $n;
                break;
            }
        }
        if ($named === null) {
            return ['ok' => false, 'reason' => 'the generic is not named'];
        }
        if ($reason = $this->conflict($text, $g, $own)) {
            return ['ok' => false, 'reason' => $reason];
        }
        if (preg_match('/\b(combination|compound)\b|\+| and (?=\p{L}+ \d)/u', mb_strtolower($raw)) && ! str_contains($g->name, '+')) {
            return ['ok' => false, 'reason' => 'looks like a combination product'];
        }

        $strengths = self::strengthsIn($text);
        $forms = self::formsIn($text);
        if (count($strengths) > 1) {
            return ['ok' => false, 'reason' => 'names more than one strength'];
        }
        if (count($forms) > 1) {
            return ['ok' => false, 'reason' => 'names more than one dosage form'];
        }
        $strength = $strengths[0] ?? null;
        $form = $forms[0] ?? null;
        if ($strength === null && ($odd = self::unknownNumber($text, $medicines))) {
            return ['ok' => false, 'reason' => "names a number ($odd) that is no strength of this generic"];
        }

        $fits = $medicines->filter(fn ($m) => ($form === null || DosageForm::kind($m->dosage_form) === $form) && ($strength === null || DosageForm::strength($m->strength) === $strength));
        if ($form !== null && $strength !== null) {
            if ($fits->isEmpty()) {
                return ['ok' => false, 'reason' => "no medicine of this generic is a $strength $form"];
            }
            $brand = $fits->filter(function ($m) use ($text, $own) {
                $name = self::normalise((string) $m->name);

                return mb_strlen($name) >= 3 && ! in_array($name, $own, true) && self::hasWords($text, $name);
            })->values();
            $note = "names the generic, $strength and $form";

            return ['ok' => true, 'confidence' => 'high', 'medicine_id' => $brand->count() === 1 ? $brand[0]->id : null, 'form' => $form, 'strength' => $strength,
                'note' => $brand->count() === 1 ? "$note, and the brand {$brand[0]->name}" : "$note; no single brand named"];
        }
        if ($fits->isEmpty()) {
            return ['ok' => false, 'reason' => 'names a '.($form !== null ? "form ($form)" : "strength ($strength)").' that no medicine of this generic has'];
        }

        return ['ok' => true, 'confidence' => 'medium', 'medicine_id' => null, 'form' => $form, 'strength' => $strength, 'note' => 'names the generic only'.($form ? " (and the form $form)" : '').($strength ? " (and the strength $strength)" : '')];
    }
}
