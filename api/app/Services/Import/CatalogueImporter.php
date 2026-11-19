<?php

namespace App\Services\Import;

use App\Models\Brand;
use App\Models\Category;
use App\Models\DrugClass;
use App\Models\Generic;
use App\Models\Medicine;
use App\Models\Unit;
use App\Services\BusinessSettings;
use App\Services\ControlledList;
use App\Services\MedicineImporter;
use Illuminate\Support\Facades\DB;

/**
 * The master catalogue import (CSV or XLSX) behind `medicine:import` and the Admin import screen.
 *
 * It creates the CATALOGUE ONLY: medicines, generics, manufacturers (brands), categories and units. It never creates a batch, stock or a
 * stock movement, never deletes a medicine, never switches a medicine on for online sale and never decides by itself that a medicine is
 * controlled. A dry run reads everything and reports, changing nothing. Applying runs in one transaction.
 *
 * Matching: DGDA registration number when the file has one, otherwise name + strength + dosage form + manufacturer (case, punctuation
 * of spacing ignored). Bad rows are listed in an errors file and skipped; they never stop the rest.
 */
class CatalogueImporter
{
    /** Our field => what it means. The Admin screen shows these next to the file's column names. */
    public const FIELDS = [
        'name' => 'Brand name (required)',
        'dosage_form' => 'Dosage form (required)',
        'strength' => 'Strength',
        'generic' => 'Generic name',
        'manufacturer' => 'Manufacturer (stored as the brand)',
        'category' => 'Category',
        'drug_class' => 'Drug class',
        'price_text' => 'Price and pack text (e.g. "Unit Price: ৳ 10.00,(30\'s pack: ৳ 300.00)")',
        'pack_text' => 'Extra pack text (read together with the price text)',
        'mrp' => 'MRP per smallest unit (a plain number)',
        'selling_price' => 'Selling price per smallest unit (a plain number)',
        'units_per_strip' => 'Units per strip (a plain number)',
        'strips_per_box' => 'Strips per box (a plain number)',
        'dgda_reg_no' => 'DGDA registration number',
        'barcode' => 'Barcode',
        'is_controlled' => 'Controlled? (yes / no)',
        'requires_prescription' => 'Needs a prescription? (yes / no)',
        'tax_rate' => 'VAT %',
        'unit' => 'Unit name',
        'import_ref' => "The file's own id for the row (kept for reference)",
    ];

    public const CHUNK = 500;

    /** A unit price at or above this (BDT) is treated as a probable typing error and not imported. */
    public const VERY_HIGH_PRICE = 50000;

    /** Header names we recognise, so the screen can suggest a mapping (it is always shown for confirmation). */
    private const SUGGEST = [
        'name' => ['brand name', 'name', 'medicine name', 'medicine', 'product', 'product name', 'brand'],
        'dosage_form' => ['dosage form', 'dosage_form', 'form', 'type of dosage'],
        'strength' => ['strength', 'potency'],
        'generic' => ['generic', 'generic name', 'generic_name'],
        'manufacturer' => ['manufacturer', 'company', 'company name', 'manufactured by'],
        'category' => ['category'],
        'drug_class' => ['drug class', 'drug_class', 'therapeutic class'],
        'price_text' => ['package container', 'price', 'price text'],
        'pack_text' => ['package size', 'pack size'],
        'mrp' => ['mrp'],
        'selling_price' => ['selling price', 'selling_price', 'sale price'],
        'units_per_strip' => ['units per strip', 'units_per_strip'],
        'strips_per_box' => ['strips per box', 'strips_per_box'],
        'dgda_reg_no' => ['dgda reg no', 'dgda_reg_no', 'dgda registration', 'registration no', 'reg no'],
        'barcode' => ['barcode'],
        'is_controlled' => ['controlled', 'is controlled', 'is_controlled', 'narcotic'],
        'requires_prescription' => ['requires prescription', 'requires_prescription', 'prescription'],
        'tax_rate' => ['tax rate', 'tax_rate', 'vat'],
        'unit' => ['unit'],
        'import_ref' => ['brand id', 'id', 'product id', 'code'],
    ];

    public function __construct(private BusinessSettings $settings, private ControlledList $controlled) {}

    /** @param list<string> $columns @return array<string,string> field => column the file probably holds it in */
    public function suggestMapping(array $columns): array
    {
        $lower = [];
        foreach ($columns as $c) {
            $lower[mb_strtolower(trim($c))] = $c;
        }
        $map = [];
        foreach (self::SUGGEST as $field => $names) {
            foreach ($names as $n) {
                if (isset($lower[$n])) {
                    $map[$field] = $lower[$n];

                    break;
                }
            }
        }

        return $map;
    }

    private static function norm(string $s): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($s)));
    }

    private static function bool(string $v): ?bool
    {
        $v = mb_strtolower(trim($v));
        if ($v === '') {
            return null;
        }

        return in_array($v, ['1', 'y', 'yes', 'true', 't', 'controlled', 'narcotic'], true);
    }

    /** Which unit a row is counted in, from the file's own words (the container noun, else the dosage form). */
    private static function unitName(?string $container, string $form): string
    {
        if ($container && preg_match('/\b(bottle|tube|vial|ampoule|drop|syringe|bag|sachet|jar|pen|cartridge|inhaler|dose|spray)s?\b/i', $container, $m)) {
            return ucfirst(strtolower($m[1]));
        }
        if ($container && preg_match('/metered\s+(dose|spray)/i', $container, $m)) {
            return ucfirst(strtolower($m[1]));
        }
        $f = mb_strtolower($form);
        foreach (['tablet', 'capsule', 'lozenge', 'suppository', 'sachet', 'patch'] as $w) {
            if (str_contains($f, $w)) {
                return ucfirst($w);
            }
        }

        return 'Unit';
    }

    /**
     * Read the file and work out what would happen. With $apply the same plan is written in one transaction.
     *
     * @param  array<string,string>  $map  our field => the file's column
     * @param  array{errors_file?:string,review_file?:string,sheet?:string,dry_run?:bool,progress?:callable}  $opts
     * @return array<string,mixed> the report
     */
    public function run(string $path, string $type, array $map, array $opts = []): array
    {
        $apply = ! ($opts['dry_run'] ?? true);
        $defaults = $this->settings->all();
        $columns = [];
        $get = function (array $row, string $field) use ($map): string {
            $col = $map[$field] ?? null;

            return $col === null || $col === '' ? '' : trim((string) ($row[$col] ?? ''));
        };

        foreach (['name', 'dosage_form'] as $need) {
            if (empty($map[$need])) {
                throw new \RuntimeException('Map the column for: '.self::FIELDS[$need].'.');
            }
        }
        if (empty($map['price_text']) && empty($map['mrp']) && empty($map['selling_price'])) {
            throw new \RuntimeException('Map a price: the price text column, or MRP / selling price.');
        }

        $errFh = isset($opts['errors_file']) ? fopen($opts['errors_file'], 'w') : null;
        $revFh = isset($opts['review_file']) ? fopen($opts['review_file'], 'w') : null;
        $errHeaderDone = false;
        $revHeaderDone = false;
        $fileColumns = [];

        $errors = [];          // reason => ['count' => n, 'lines' => [first lines]]
        $review = ['pack_gap' => 0, 'price_warning' => 0, 'controlled_review' => 0, 'no_strength' => 0, 'multi_unit' => 0];
        $reviewExamples = ['pack_gap' => [], 'price_warning' => [], 'controlled_review' => []];
        $records = [];
        $seen = [];            // key => line
        $dgdaSeen = [];
        $rowsRead = 0;
        $forms = [];

        $writeCsv = function ($fh, array &$headerDone, array $row, array $extra) use (&$fileColumns) {
            if (! $fh) {
                return;
            }
            if (! $headerDone) {
                fputcsv($fh, array_merge(array_keys($extra), $fileColumns), ',', '"', '');
                $headerDone = [true];
            }
            fputcsv($fh, array_merge(array_values($extra), array_map(fn ($c) => $row[$c] ?? '', $fileColumns)), ',', '"', '');
        };
        $eh = [];
        $rh = [];

        foreach (RowReader::rows($path, $type, $opts['sheet'] ?? null, $fileColumns) as [$line, $row]) {
            $rowsRead++;
            $addError = function (string $reason, string $why) use (&$errors, $line, $row, $errFh, &$eh, $writeCsv) {
                $e = &$errors[$reason];
                $e['count'] = ($e['count'] ?? 0) + 1;
                if (count($e['lines'] ?? []) < 8) {
                    $e['lines'][] = $line;
                }
                $writeCsv($errFh, $eh, $row, ['line' => $line, 'reason' => $why]);
            };

            $name = $get($row, 'name');
            $form = $get($row, 'dosage_form');
            $strength = $get($row, 'strength');
            if ($name === '') {
                $addError('missing_name', 'The brand name is empty');

                continue;
            }
            if ($form === '') {
                $addError('missing_form', 'The dosage form is empty');

                continue;
            }
            if (mb_strlen($name) > 255 || mb_strlen($form) > 100 || mb_strlen($strength) > 100) {
                $addError('too_long', 'A name, form or strength is too long');

                continue;
            }
            if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $name.$form.$strength) || ($strength !== '' && ! preg_match('/[\p{L}\p{N}]/u', $strength)) || ($form !== '' && ! preg_match('/\p{L}/u', $form))) {
                $addError('strange_value', 'The strength or dosage form looks wrong (no letters or digits, or hidden control characters)');

                continue;
            }

            // Price and pack: plain numeric columns win; otherwise the price text is read.
            $parsed = null;
            $price = null;
            $perStrip = $get($row, 'units_per_strip');
            $perBox = $get($row, 'strips_per_box');
            $mrpCol = $get($row, 'mrp');
            $sellCol = $get($row, 'selling_price');
            $units = 1;
            $strips = 1;
            $packGap = null;
            $warnings = [];
            $container = null;

            if ($mrpCol !== '' || $sellCol !== '') {
                foreach ([$mrpCol, $sellCol] as $v) {
                    if ($v !== '' && (! is_numeric(str_replace(',', '', $v)) || (float) str_replace(',', '', $v) < 0)) {
                        $addError('price_invalid', 'The price is not a valid amount');

                        continue 2;
                    }
                }
                $mrp = $mrpCol !== '' ? (int) round((float) str_replace(',', '', $mrpCol) * 100) : null;
                $sell = $sellCol !== '' ? (int) round((float) str_replace(',', '', $sellCol) * 100) : null;
                $price = $sell ?? $mrp;
                $mrpPaisa = $mrp ?? $price;
            } else {
                $parsed = PackParser::parse(trim($get($row, 'price_text').' '.$get($row, 'pack_text')));
                if ($parsed['status'] !== 'ok') {
                    $reason = ['zero' => 'zero_price', 'unclear' => 'price_unclear', 'no_price' => 'no_price'][$parsed['status']];
                    $addError($reason, $parsed['reason']);

                    continue;
                }
                $price = $parsed['unit_price'];
                $mrpPaisa = $price;
                $units = $parsed['units_per_strip'];
                $strips = $parsed['strips_per_box'];
                $packGap = $parsed['pack_gap'];
                $warnings = $parsed['warnings'];
                $container = $parsed['container'];
            }
            if ($price === null || $price <= 0) {
                $addError('zero_price', 'The price is zero');

                continue;
            }
            if ($price >= self::VERY_HIGH_PRICE * 100) {
                $addError('very_high_price', 'The price is very high ('.number_format($price / 100, 2).'): check it');

                continue;
            }
            if ($perStrip !== '') {
                if (! ctype_digit($perStrip) || (int) $perStrip < 1 || (int) $perStrip > 100000) {
                    $addError('pack_invalid', 'Units per strip must be a whole number');

                    continue;
                }
                $units = (int) $perStrip;
            }
            if ($perBox !== '') {
                if (! ctype_digit($perBox) || (int) $perBox < 1 || (int) $perBox > 100000) {
                    $addError('pack_invalid', 'Strips per box must be a whole number');

                    continue;
                }
                $strips = (int) $perBox;
            }

            // The same medicine twice in the file: the first row wins, the rest are listed.
            $dgda = $get($row, 'dgda_reg_no');
            $manufacturer = $get($row, 'manufacturer');
            $key = MedicineImporter::key($name, $strength, $form, $manufacturer);
            $dupLine = $seen[$key] ?? ($dgda !== '' ? ($dgdaSeen[mb_strtolower($dgda)] ?? null) : null);
            if ($dupLine !== null) {
                $addError('duplicate_in_file', "Same medicine as line $dupLine of this file");

                continue;
            }
            $seen[$key] = $line;
            if ($dgda !== '') {
                $dgdaSeen[mb_strtolower($dgda)] = $line;
            }

            $generic = $get($row, 'generic');
            $controlledFlag = self::bool($get($row, 'is_controlled'));
            $needsReview = $controlledFlag !== true && $generic !== '' && $this->controlled->hasGeneric($generic);
            $forms[$form] = ($forms[$form] ?? 0) + 1;

            if ($strength === '') {
                $review['no_strength']++;
            }
            if ($packGap) {
                $review['pack_gap']++;
                count($reviewExamples['pack_gap']) < 10 && $reviewExamples['pack_gap'][] = ['line' => $line, 'name' => $name, 'why' => $packGap];
                $writeCsv($revFh, $rh, $row, ['line' => $line, 'kind' => 'pack size not worked out', 'detail' => $packGap]);
            }
            foreach ($warnings as $w) {
                $review['price_warning']++;
                count($reviewExamples['price_warning']) < 10 && $reviewExamples['price_warning'][] = ['line' => $line, 'name' => $name, 'why' => $w];
                $writeCsv($revFh, $rh, $row, ['line' => $line, 'kind' => 'pack price check', 'detail' => $w]);

                break;
            }
            if ($needsReview) {
                $review['controlled_review']++;
                count($reviewExamples['controlled_review']) < 20 && $reviewExamples['controlled_review'][] = ['line' => $line, 'name' => $name, 'why' => "Generic \"$generic\" is on the controlled list"];
                $writeCsv($revFh, $rh, $row, ['line' => $line, 'kind' => 'controlled: needs your review', 'detail' => "Generic \"$generic\" is on the controlled list"]);
            }

            $records[] = [
                'line' => $line, 'key' => $key, 'name' => $name, 'form' => $form, 'strength' => $strength, 'generic' => $generic, 'manufacturer' => $manufacturer,
                'category' => $get($row, 'category'), 'drug_class' => $get($row, 'drug_class'), 'price' => $price, 'mrp' => $mrpPaisa ?? $price, 'units' => $units, 'strips' => $strips,
                'dgda' => $dgda, 'barcode' => $get($row, 'barcode'), 'controlled' => $controlledFlag, 'rx' => self::bool($get($row, 'requires_prescription')),
                'tax' => $get($row, 'tax_rate'), 'unit' => $get($row, 'unit') !== '' ? $get($row, 'unit') : self::unitName($container, $form), 'ref' => $get($row, 'import_ref'),
                'review' => $needsReview ? "Generic \"$generic\" is on the controlled list" : null,
            ];
            if (isset($opts['progress']) && $rowsRead % 2000 === 0) {
                ($opts['progress'])($rowsRead);
            }
        }
        $errFh && fclose($errFh);
        $revFh && fclose($revFh);

        $plan = $this->plan($records, $defaults);
        $report = [
            'rows_read' => $rowsRead,
            'rows_ok' => count($records),
            'would_create' => $plan['create'], 'would_update' => $plan['update'], 'unchanged' => $plan['unchanged'],
            'skipped' => $rowsRead - count($records),
            'errors' => $errors,
            'new_generics' => $plan['new_generics'], 'new_manufacturers' => $plan['new_brands'], 'new_categories' => $plan['new_categories'], 'new_units' => $plan['new_units'],
            'dosage_forms' => count($forms),
            'review' => $review, 'review_examples' => $reviewExamples,
            'price_changes_with_stock' => $plan['price_changes_with_stock'],
            'would_flag_not_in_latest_list' => $plan['not_in_list'],
            'creates_stock' => false,
            'mapping' => $map,
            'applied' => false,
        ];

        if (! $apply) {
            return $report;
        }

        $result = DB::transaction(fn () => $this->write($records, $plan, $defaults));

        return array_merge($report, ['applied' => true, 'created' => $result['created'], 'updated' => $result['updated'], 'flagged_not_in_latest_list' => $result['flagged']]);
    }

    /**
     * Compare the valid rows with the database (read only).
     *
     * @param  list<array<string,mixed>>  $records
     * @return array<string,mixed>
     */
    private function plan(array $records, array $defaults): array
    {
        $existing = DB::table('medicines')->leftJoin('brands', 'brands.id', '=', 'medicines.brand_id')
            ->select('medicines.id', 'medicines.name', 'medicines.strength', 'medicines.dosage_form', 'medicines.dgda_reg_no', 'medicines.selling_price', 'medicines.mrp',
                'medicines.units_per_strip', 'medicines.strips_per_box', 'medicines.generic_name', 'medicines.import_ref', 'medicines.not_in_latest_list', 'brands.name as brand')
            ->get();
        $byKey = [];
        $byDgda = [];
        foreach ($existing as $m) {
            $byKey[MedicineImporter::key($m->name, $m->strength, $m->dosage_form, (string) $m->brand)] = $m;
            if ($m->dgda_reg_no) {
                $byDgda[mb_strtolower($m->dgda_reg_no)] = $m;
            }
        }
        $withStock = DB::table('batches')->where('qty_available', '>', 0)->distinct()->pluck('medicine_id')->flip()->all();

        $genericNames = DB::table('generics')->pluck('id', DB::raw('LOWER(name)'))->all();
        $brandNames = DB::table('brands')->pluck('id', DB::raw('LOWER(name)'))->all();
        $categoryNames = DB::table('categories')->pluck('id', DB::raw('LOWER(name)'))->all();
        $unitNames = DB::table('units')->pluck('id', DB::raw('LOWER(name)'))->all();

        $create = $update = $unchanged = $priceChanges = 0;
        $newGenerics = $newBrands = $newCategories = $newUnits = [];
        $matches = [];
        foreach ($records as $i => $r) {
            $m = ($r['dgda'] !== '' ? ($byDgda[mb_strtolower($r['dgda'])] ?? null) : null) ?? ($byKey[$r['key']] ?? null);
            if ($r['generic'] !== '' && ! isset($genericNames[mb_strtolower($r['generic'])])) {
                $newGenerics[mb_strtolower($r['generic'])] = $r['generic'];
            }
            if ($r['manufacturer'] !== '' && ! isset($brandNames[mb_strtolower($r['manufacturer'])])) {
                $newBrands[mb_strtolower($r['manufacturer'])] = $r['manufacturer'];
            }
            if ($r['category'] !== '' && ! isset($categoryNames[mb_strtolower($r['category'])])) {
                $newCategories[mb_strtolower($r['category'])] = $r['category'];
            }
            if (! isset($unitNames[mb_strtolower($r['unit'])])) {
                $newUnits[mb_strtolower($r['unit'])] = $r['unit'];
            }
            if (! $m) {
                $create++;

                continue;
            }
            $matches[$i] = $m->id;
            $changed = (int) round((float) $m->selling_price * 100) !== $r['price'] || (int) $m->units_per_strip !== $r['units'] || (int) $m->strips_per_box !== $r['strips']
                || (string) $m->generic_name !== $r['generic'] && $r['generic'] !== '' || (string) $m->import_ref !== $r['ref'] && $r['ref'] !== '' || $m->not_in_latest_list;
            if ($changed) {
                $update++;
                if ((int) round((float) $m->selling_price * 100) !== $r['price'] && isset($withStock[$m->id])) {
                    $priceChanges++;
                }
            } else {
                $unchanged++;
            }
        }
        $matchedIds = array_flip($matches);
        $notInList = $existing->filter(fn ($m) => ! isset($matchedIds[$m->id]))->count();

        return [
            'create' => $create, 'update' => $update, 'unchanged' => $unchanged, 'matches' => $matches,
            'new_generics' => count($newGenerics), 'new_brands' => count($newBrands), 'new_categories' => count($newCategories), 'new_units' => count($newUnits),
            'price_changes_with_stock' => $priceChanges, 'not_in_list' => $notInList,
        ];
    }

    /**
     * @param  list<array<string,mixed>>  $records
     * @return array{created:int,updated:int,flagged:int}
     */
    private function write(array $records, array $plan, array $defaults): array
    {
        $now = now();
        $ids = ['generic' => [], 'brand' => [], 'category' => [], 'unit' => []];
        foreach (['generic' => 'generics', 'brand' => 'brands', 'category' => 'categories', 'unit' => 'units'] as $k => $table) {
            $ids[$k] = DB::table($table)->pluck('id', DB::raw('LOWER(name)'))->all();
        }
        $named = function (string $kind, string $model, string $name, array $extra = []) use (&$ids) {
            $k = mb_strtolower($name);

            return $ids[$kind][$k] ??= $model::create(['name' => $name] + $extra)->id;
        };
        $classIds = DB::table('drug_classes')->pluck('id', DB::raw('LOWER(name)'))->all();

        $created = $updated = 0;
        $touched = [];
        $reviewIds = [];
        $controlledToList = [];
        $defaultVat = (float) $defaults['vat_rate'];
        $defaultReorder = (int) $defaults['default_reorder_level'];

        foreach (array_chunk($records, self::CHUNK, true) as $chunk) {
            $inserts = [];
            $insertMeta = [];
            foreach ($chunk as $i => $r) {
                $genericId = $r['generic'] !== '' ? $named('generic', Generic::class, $r['generic']) : null;
                if ($genericId && $r['drug_class'] !== '') {
                    $classId = $classIds[mb_strtolower($r['drug_class'])] ??= DrugClass::create(['name' => $r['drug_class']])->id;
                    DB::table('generics')->where('id', $genericId)->whereNull('drug_class_id')->update(['drug_class_id' => $classId]);
                }
                $brandId = $r['manufacturer'] !== '' ? $named('brand', Brand::class, $r['manufacturer']) : null;
                $categoryId = $r['category'] !== '' ? $named('category', Category::class, $r['category']) : null;
                $unitId = $named('unit', Unit::class, $r['unit'], ['abbreviation' => mb_substr($r['unit'], 0, 10)]);
                $price = number_format($r['price'] / 100, 2, '.', '');
                $mrp = number_format($r['mrp'] / 100, 2, '.', '');

                if (isset($plan['matches'][$i])) {
                    $id = $plan['matches'][$i];
                    $touched[$id] = true;
                    $set = [
                        'generic_name' => $r['generic'] !== '' ? $r['generic'] : DB::raw('generic_name'), 'generic_id' => $genericId ?? DB::raw('generic_id'),
                        'brand_id' => $brandId ?? DB::raw('brand_id'), 'category_id' => $categoryId ?? DB::raw('category_id'),
                        'mrp' => $mrp, 'selling_price' => $price, 'units_per_strip' => $r['units'], 'strips_per_box' => $r['strips'],
                        'import_ref' => $r['ref'] !== '' ? $r['ref'] : DB::raw('import_ref'), 'dgda_reg_no' => $r['dgda'] !== '' ? $r['dgda'] : DB::raw('dgda_reg_no'),
                        'import_key' => $r['key'], 'not_in_latest_list' => false, 'updated_at' => $now,
                    ];
                    $before = (array) DB::table('medicines')->where('id', $id)->first(['selling_price', 'units_per_strip', 'strips_per_box', 'generic_name', 'import_ref', 'not_in_latest_list', 'import_key']);
                    DB::table('medicines')->where('id', $id)->update($set);
                    if ((string) $before['import_key'] !== $r['key'] || (int) round((float) $before['selling_price'] * 100) !== $r['price'] || (int) $before['units_per_strip'] !== $r['units']
                        || (int) $before['strips_per_box'] !== $r['strips'] || ($r['generic'] !== '' && (string) $before['generic_name'] !== $r['generic']) || $before['not_in_latest_list']) {
                        $updated++;
                    }
                    if ($r['controlled'] === true) {
                        DB::table('medicines')->where('id', $id)->update(['is_controlled' => true, 'requires_prescription' => true]);
                    } elseif ($r['rx'] !== null) {
                        DB::table('medicines')->where('id', $id)->update(['requires_prescription' => $r['rx']]);
                    }
                    if ($r['review']) {
                        $reviewIds[$id] = $r['review'];
                    }

                    continue;
                }

                $isControlled = $r['controlled'] === true;
                $inserts[] = [
                    'name' => $r['name'], 'generic_name' => $r['generic'] !== '' ? $r['generic'] : null, 'generic_id' => $genericId, 'brand_id' => $brandId, 'category_id' => $categoryId,
                    'dosage_form' => $r['form'], 'strength' => $r['strength'], 'unit_id' => $unitId,
                    'barcode' => $r['barcode'] !== '' ? $r['barcode'] : null, 'dgda_reg_no' => $r['dgda'] !== '' ? $r['dgda'] : null,
                    'requires_prescription' => $isControlled ? true : (bool) ($r['rx'] ?? false), 'is_controlled' => $isControlled,
                    'mrp' => $mrp, 'selling_price' => $price, 'tax_rate' => $r['tax'] !== '' && is_numeric($r['tax']) ? (float) $r['tax'] : $defaultVat,
                    'units_per_strip' => $r['units'], 'strips_per_box' => $r['strips'], 'reorder_level' => $defaultReorder,
                    'is_online' => false,      // the owner decides what is sold online
                    'is_active' => true, 'import_key' => $r['key'], 'import_ref' => $r['ref'] !== '' ? $r['ref'] : null,
                    'controlled_review' => $r['review'] !== null, 'controlled_review_reason' => $r['review'],
                    'created_at' => $now, 'updated_at' => $now,
                ];
                $insertMeta[] = $r;
            }
            if ($inserts) {
                DB::table('medicines')->insert($inserts);
                $created += count($inserts);
                foreach ($insertMeta as $m) {
                    if ($m['controlled'] === true && $m['generic'] !== '') {
                        $controlledToList[$m['generic']] = true;
                    }
                }
            }
        }

        foreach ($reviewIds as $id => $reason) {
            DB::table('medicines')->where('id', $id)->update(['controlled_review' => true, 'controlled_review_reason' => $reason]);
        }
        foreach (array_keys($controlledToList) as $g) {
            // A medicine the FILE says is controlled brings its generic onto the list (same as marking one controlled by hand).
            $this->controlled->ensureFromMedicine(new Medicine(['generic_name' => $g, 'is_controlled' => true]));
        }

        // Medicines that are not in this file are flagged, never deleted.
        $matchedIds = array_keys($touched);
        DB::table('medicines')->update(['not_in_latest_list' => true]);
        $seenNew = DB::table('medicines')->whereIn('import_key', array_column($records, 'key'))->pluck('id')->all();
        foreach (array_chunk(array_unique(array_merge($matchedIds, $seenNew)), 1000) as $part) {
            DB::table('medicines')->whereIn('id', $part)->update(['not_in_latest_list' => false]);
        }
        $flagged = DB::table('medicines')->where('not_in_latest_list', true)->count();

        return ['created' => $created, 'updated' => $updated, 'flagged' => $flagged];
    }
}
