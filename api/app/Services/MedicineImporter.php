<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\Category;
use App\Models\DrugClass;
use App\Models\Generic;
use App\Models\Medicine;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Loads the master medicine catalogue from a CSV file (streamed in chunks, never all in memory).
 *
 * A row is matched to an existing medicine by brand name + strength + dosage form + manufacturer
 * (case and extra spaces ignored), so running the same file again updates instead of duplicating.
 * Prices in the file are per smallest unit (one tablet / capsule / bottle), like everywhere else.
 */
class MedicineImporter
{
    /** Our field => the CSV column header it is read from. Override with a mapping file. */
    public const DEFAULT_MAP = [
        'name' => 'name',
        'generic' => 'generic',
        'drug_class' => 'drug_class',
        'strength' => 'strength',
        'dosage_form' => 'dosage_form',
        'manufacturer' => 'manufacturer',
        'category' => 'category',
        'unit' => 'unit',
        'barcode' => 'barcode',
        'dgda_reg_no' => 'dgda_reg_no',
        'mrp' => 'mrp',
        'selling_price' => 'selling_price',
        'tax_rate' => 'tax_rate',
        'units_per_strip' => 'units_per_strip',
        'strips_per_box' => 'strips_per_box',
        'requires_prescription' => 'requires_prescription',
        'is_controlled' => 'is_controlled',
        'reorder_level' => 'reorder_level',
    ];

    public const CHUNK = 500;

    /** @var array<string,int> name cache: "brand:square" => id */
    private array $ids = [];

    public function __construct(private BusinessSettings $settings) {}

    /**
     * @param  array<string,string>  $map  our field => CSV header
     * @return array{created:int,updated:int,skipped:int,unchanged:int,reasons:array<string,array{count:int,examples:array<int,int>}>}
     */
    public function import(string $path, array $map = [], bool $dryRun = false, string $defaultUnit = 'Tablet', ?callable $progress = null): array
    {
        $map = array_merge(self::DEFAULT_MAP, $map);
        $defaults = $this->settings->all();
        $result = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'unchanged' => 0, 'reasons' => []];

        $handle = fopen($path, 'r');
        if ($handle === false) {
            throw new \RuntimeException("Cannot open $path");
        }

        $header = fgetcsv($handle, 0, ',', '"', '');
        if (! $header) {
            throw new \RuntimeException('The file is empty.');
        }
        $header[0] = ltrim((string) $header[0], "\xEF\xBB\xBF");      // Excel's byte order mark
        $index = array_flip(array_map(fn ($h) => mb_strtolower(trim((string) $h)), $header));

        foreach (['name', 'strength', 'dosage_form'] as $required) {
            if (! isset($index[mb_strtolower($map[$required])])) {
                throw new \RuntimeException("The file has no column \"{$map[$required]}\" (needed for $required). Check the mapping file.");
            }
        }

        $chunk = [];
        $line = 1;
        $seenKeys = [];   // the same medicine twice in one file: the first row wins
        while (($cells = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            $line++;
            if ($cells === [null] || $cells === []) {
                continue;
            }
            $row = [];
            foreach ($map as $field => $column) {
                $i = $index[mb_strtolower($column)] ?? null;
                $row[$field] = $i !== null && isset($cells[$i]) ? trim((string) $cells[$i]) : '';
            }
            $chunk[] = [$line, $row];

            if (count($chunk) >= self::CHUNK) {
                $this->processChunk($chunk, $dryRun, $defaultUnit, $defaults, $result, $seenKeys);
                $chunk = [];
                $progress && $progress($line);
            }
        }
        $chunk && $this->processChunk($chunk, $dryRun, $defaultUnit, $defaults, $result, $seenKeys);
        fclose($handle);

        return $result;
    }

    /** @param array<int,array{0:int,1:array<string,string>}> $chunk */
    private function processChunk(array $chunk, bool $dryRun, string $defaultUnit, array $defaults, array &$result, array &$seenKeys): void
    {
        $work = function () use ($chunk, $dryRun, $defaultUnit, $defaults, &$result, &$seenKeys) {
            foreach ($chunk as [$line, $row]) {
                $error = $this->validate($row);
                if ($error) {
                    $this->skip($result, $error, $line);

                    continue;
                }

                $key = self::key($row['name'], $row['strength'], $row['dosage_form'], $row['manufacturer']);
                if (isset($seenKeys[$key])) {
                    $this->skip($result, "Same medicine as line {$seenKeys[$key]} of this file", $line);

                    continue;
                }
                $seenKeys[$key] = $line;

                $existing = Medicine::where('import_key', $key)->first();

                if ($row['barcode'] !== '') {
                    $other = Medicine::where('barcode', $row['barcode'])->value('id');
                    if ($other && $other !== $existing?->id) {
                        $this->skip($result, 'Barcode already belongs to another medicine', $line);

                        continue;
                    }
                }

                $mrp = $row['mrp'] === '' ? null : (float) $row['mrp'];
                $selling = $row['selling_price'] === '' ? $mrp : (float) $row['selling_price'];
                $values = [
                    'dosage_form' => $row['dosage_form'],
                    'strength' => $row['strength'],
                    'mrp' => $mrp ?? 0,
                    'selling_price' => $selling ?? 0,
                    'tax_rate' => $row['tax_rate'] !== '' ? (float) $row['tax_rate'] : (float) $defaults['vat_rate'],
                    'units_per_strip' => $row['units_per_strip'] !== '' ? max(1, (int) $row['units_per_strip']) : 1,
                    'strips_per_box' => $row['strips_per_box'] !== '' ? max(1, (int) $row['strips_per_box']) : 1,
                    'requires_prescription' => self::bool($row['requires_prescription']),
                    'is_controlled' => self::bool($row['is_controlled']),
                    'barcode' => $row['barcode'] !== '' ? $row['barcode'] : null,
                    'dgda_reg_no' => $row['dgda_reg_no'] !== '' ? $row['dgda_reg_no'] : null,
                ];
                // A controlled medicine always needs a prescription.
                if ($values['is_controlled']) {
                    $values['requires_prescription'] = true;
                }

                if ($dryRun) {
                    $existing ? $result['updated']++ : $result['created']++;

                    continue;
                }

                $values += [
                    'generic_name' => $row['generic'] !== '' ? $row['generic'] : null,
                    'generic_id' => $row['generic'] !== '' ? $this->generic($row['generic'], $row['drug_class']) : null,
                    'brand_id' => $row['manufacturer'] !== '' ? $this->named(Brand::class, 'brand', $row['manufacturer']) : null,
                    'category_id' => $row['category'] !== '' ? $this->named(Category::class, 'category', $row['category']) : null,
                    'unit_id' => $this->unit($row['unit'] !== '' ? $row['unit'] : $defaultUnit),
                ];

                if ($existing) {
                    $existing->fill($values);
                    if ($existing->isDirty()) {
                        $existing->save();
                        $result['updated']++;
                    } else {
                        $result['unchanged']++;
                    }

                    continue;
                }

                Medicine::create($values + [
                    'name' => $row['name'],
                    'import_key' => $key,
                    'reorder_level' => $row['reorder_level'] !== '' ? max(0, (int) $row['reorder_level']) : (int) $defaults['default_reorder_level'],
                    'is_online' => false,   // the owner decides what is sold online
                    'is_active' => true,
                ]);
                $result['created']++;
            }
        };

        $dryRun ? $work() : DB::transaction($work);
    }

    /** @return string|null why the row cannot be used */
    private function validate(array $row): ?string
    {
        foreach (['name' => 'name', 'strength' => 'strength', 'dosage_form' => 'dosage form'] as $field => $label) {
            if ($row[$field] === '') {
                return "Missing $label";
            }
        }
        foreach (['mrp', 'selling_price', 'tax_rate'] as $f) {
            if ($row[$f] !== '' && (! is_numeric($row[$f]) || (float) $row[$f] < 0)) {
                return "$f is not a valid amount";
            }
        }
        if ($row['tax_rate'] !== '' && (float) $row['tax_rate'] > 100) {
            return 'tax_rate is more than 100';
        }
        foreach (['units_per_strip', 'strips_per_box', 'reorder_level'] as $f) {
            if ($row[$f] !== '' && (! ctype_digit($row[$f]) || (int) $row[$f] > 1000000)) {
                return "$f must be a whole number";
            }
        }
        if (mb_strlen($row['name']) > 255 || mb_strlen($row['strength']) > 100 || mb_strlen($row['dosage_form']) > 100) {
            return 'A name, strength or dosage form is too long';
        }

        return null;
    }

    private function skip(array &$result, string $reason, int $line): void
    {
        $result['skipped']++;
        $r = &$result['reasons'][$reason];
        $r['count'] = ($r['count'] ?? 0) + 1;
        if (count($r['examples'] ?? []) < 5) {
            $r['examples'][] = $line;
        }
    }

    /** One normalised identity for a medicine: case, accents of spacing and repeated spaces do not matter. */
    public static function key(string $name, string $strength, string $form, string $manufacturer): string
    {
        $n = fn (string $s) => mb_strtolower(preg_replace('/\s+/u', ' ', trim($s)));

        return sha1($n($name).'|'.$n($strength).'|'.$n($form).'|'.$n($manufacturer));
    }

    private static function bool(string $v): bool
    {
        return in_array(mb_strtolower($v), ['1', 'y', 'yes', 'true', 't'], true);
    }

    /** @param class-string<Model> $model */
    private function named(string $model, string $prefix, string $name): int
    {
        $k = $prefix.':'.mb_strtolower($name);

        return $this->ids[$k] ??= $model::firstOrCreate(['name' => $name])->id;
    }

    private function generic(string $name, string $class): int
    {
        $k = 'generic:'.mb_strtolower($name);
        if (! isset($this->ids[$k])) {
            $generic = Generic::firstOrCreate(['name' => $name]);
            if ($class !== '' && ! $generic->drug_class_id) {
                $generic->update(['drug_class_id' => $this->named(DrugClass::class, 'class', $class)]);
            }
            $this->ids[$k] = $generic->id;
        }

        return $this->ids[$k];
    }

    private function unit(string $name): int
    {
        $k = 'unit:'.mb_strtolower($name);

        return $this->ids[$k] ??= Unit::firstOrCreate(['name' => $name], ['abbreviation' => mb_substr($name, 0, 10)])->id;
    }
}
