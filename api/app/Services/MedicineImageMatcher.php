<?php

namespace App\Services;

use App\Models\Medicine;
use App\Models\MedicineImage;
use App\Services\Images\DosageForm;

/**
 * Finds the medicine a picture belongs to from its FILE NAME: the name without its extension is a barcode (exact match), or the pattern
 * brand_strength_form ("napa_500mg_tablet"), or the medicine's name, optionally followed by the strength ("Napa 500 mg", "napa_500mg").
 * Only a single clear match counts: two medicines with the same barcode or name are "ambiguous" and a person must choose.
 */
class MedicineImageMatcher
{
    public static function normalise(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = (string) preg_replace('/[_\-.]+/u', ' ', $s);
        $s = (string) preg_replace('/(\d)\s*(mg|mcg|g|ml|iu)\b/u', '$1$2', $s);   // "500 mg" and "500mg" are the same
        $s = (string) preg_replace('/\s+/u', ' ', $s);

        return trim($s);
    }

    /** @return array{status:string,medicines:list<array{id:int,name:string,strength:?string,barcode:?string,has_image:bool}>,by:?string} */
    public function match(string $fileName): array
    {
        $base = trim((string) pathinfo($fileName, PATHINFO_FILENAME));
        if ($base === '') {
            return ['status' => 'not_found', 'medicines' => [], 'by' => null];
        }

        // 1. barcode, exact
        $byCode = Medicine::query()->whereRaw('LOWER(barcode) = ?', [mb_strtolower($base)])->limit(6)->get();
        if ($byCode->isNotEmpty()) {
            return $this->result($byCode->all(), 'barcode');
        }

        // 2. the pattern brand_strength_form ("napa_500mg_tablet")
        $parts = explode('_', $base);
        if (count($parts) === 3 && ($hits = $this->byBrandStrengthForm($parts[0], $parts[1], $parts[2]))) {
            return $this->result($hits, 'brand_strength_form');
        }

        // 3. name, or name + strength, after normalising both sides
        $norm = self::normalise($base);
        $first = explode(' ', $norm)[0] ?? '';
        if ($first === '' || mb_strlen($first) < 2) {
            return ['status' => 'not_found', 'medicines' => [], 'by' => null];
        }
        $hits = Medicine::query()->where('name', 'like', $first.'%')->limit(300)->get()->filter(function (Medicine $m) use ($norm) {
            $name = self::normalise($m->name);

            return $norm === $name || $norm === self::normalise(trim($m->name.' '.$m->strength));
        })->values()->all();

        return $hits ? $this->result($hits, 'name') : ['status' => 'not_found', 'medicines' => [], 'by' => null];
    }

    /** Medicines with exactly this brand name, strength and kind of dosage form. @return list<Medicine> */
    public function byBrandStrengthForm(string $brand, string $strength, string $form): array
    {
        $name = self::normalise(str_replace('-', ' ', $brand));
        $first = explode(' ', $name)[0] ?? '';
        if (mb_strlen($first) < 2) {
            return [];
        }
        $wantStrength = DosageForm::strength(str_replace(['-per-', '-'], ['/', ''], $strength));
        $wantKind = DosageForm::kind(str_replace('-', ' ', $form));

        return Medicine::query()->where('name', 'like', $first.'%')->limit(300)->get()
            ->filter(fn (Medicine $m) => self::normalise($m->name) === $name && DosageForm::strength($m->strength) === $wantStrength && DosageForm::kind($m->dosage_form) === $wantKind)
            ->values()->all();
    }

    /** The result for medicines a CSV row named. @param  list<Medicine>  $medicines */
    public function found(array $medicines, string $by): array
    {
        return $medicines ? $this->result($medicines, $by) : ['status' => 'not_found', 'medicines' => [], 'by' => null];
    }

    /** @param  list<Medicine>  $medicines */
    private function result(array $medicines, string $by): array
    {
        $ids = array_map(fn ($m) => $m->id, $medicines);
        $with = MedicineImage::query()->approved()->whereIn('medicine_id', $ids)->pluck('medicine_id')->all();

        return [
            'status' => count($medicines) === 1 ? 'matched' : 'ambiguous',
            'by' => $by,
            'medicines' => array_map(fn ($m) => ['id' => $m->id, 'name' => $m->name, 'strength' => $m->strength, 'barcode' => $m->barcode, 'has_image' => in_array($m->id, $with, true)], array_slice($medicines, 0, 6)),
        ];
    }
}
