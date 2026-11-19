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
        'import_type' => "The file's own type, e.g. allopathic / herbal (kept with the reference, never used as the category)",
    ];

    public const CHUNK = 500;

    /** A price at or above this (BDT) is treated as a typing error and not imported. */
    public const VERY_HIGH_PRICE = 1000000;

    /** Every price at or above this (BDT) is imported but listed in the review file. */
    public const REVIEW_PRICE = 50000;

    /** A single pack of this many units or more is listed for review as "may be a box of strips". */
    public const MAYBE_BOX_FROM = 50;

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
        'import_type' => ['type'],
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

    /** One identity for a medicine AND its pack: brand, strength, form, manufacturer and the container / pack text (case and spacing ignored). */
    public static function identityKey(string $name, string $strength, string $form, string $manufacturer, string $identity): string
    {
        $n = fn (string $x) => mb_strtolower(preg_replace('/\s+/u', ' ', trim($x)));

        return sha1($n($name).'|'.$n($strength).'|'.$n($form).'|'.$n($manufacturer).'|'.$n($identity));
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
        $review = ['pack_gap' => 0, 'price_warning' => 0, 'controlled_review' => 0, 'no_strength' => 0, 'split_row' => 0, 'high_price' => 0, 'maybe_box' => 0];
        $reviewExamples = ['pack_gap' => [], 'price_warning' => [], 'controlled_review' => [], 'split_row' => [], 'high_price' => [], 'maybe_box' => []];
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

            // Price and pack: plain numeric columns win; otherwise the price text is read (one row can become several medicines).
            $perStrip = $get($row, 'units_per_strip');
            $perBox = $get($row, 'strips_per_box');
            $mrpCol = $get($row, 'mrp');
            $sellCol = $get($row, 'selling_price');
            $variants = [];
            $split = false;

            if ($mrpCol !== '' || $sellCol !== '') {
                foreach ([$mrpCol, $sellCol] as $v) {
                    if ($v !== '' && (! is_numeric(str_replace(',', '', $v)) || (float) str_replace(',', '', $v) < 0)) {
                        $addError('price_invalid', 'The price is not a valid amount');

                        continue 2;
                    }
                }
                $mrp = $mrpCol !== '' ? (int) round((float) str_replace(',', '', $mrpCol) * 100) : null;
                $sell = $sellCol !== '' ? (int) round((float) str_replace(',', '', $sellCol) * 100) : null;
                $variants[] = ['label' => null, 'identity' => '', 'container' => null, 'price' => $sell ?? $mrp, 'mrp' => $mrp ?? $sell, 'units' => 1, 'strips' => 1, 'gap' => null, 'warnings' => [], 'single_pack' => null];
            } else {
                // The pack text usually repeats the packs that the price text already has: it is only added when the price text has none.
                $text = $get($row, 'price_text');
                if (! preg_match('/pack\s*:/i', $text)) {
                    $text = trim($text.' '.$get($row, 'pack_text'));
                }
                $parsed = PackParser::parse($text);
                if ($parsed['status'] !== 'ok') {
                    $addError(['zero' => 'zero_price', 'unclear' => 'price_unclear', 'no_price' => 'no_price'][$parsed['status']], $parsed['reason']);

                    continue;
                }
                $split = $parsed['split'];
                foreach ($parsed['variants'] as $v) {
                    $variants[] = ['label' => $v['label'], 'identity' => $v['identity'], 'container' => $v['container'], 'price' => $v['unit_price'], 'mrp' => $v['unit_price'],
                        'units' => $v['units_per_strip'], 'strips' => $v['strips_per_box'], 'gap' => $v['pack_gap'], 'warnings' => $v['warnings'],
                        'single_pack' => count($v['packs']) === 1 ? (int) array_key_first($v['packs']) : null];
                }
            }
            foreach ($variants as $v) {
                if ($v['price'] === null || $v['price'] <= 0) {
                    $addError('zero_price', 'The price is zero');

                    continue 2;
                }
                if ($v['price'] >= self::VERY_HIGH_PRICE * 100) {
                    $addError('very_high_price', 'The price is above '.number_format(self::VERY_HIGH_PRICE).': '.number_format($v['price'] / 100, 2).' (check it)');

                    continue 2;
                }
            }
            foreach (['units_per_strip' => $perStrip, 'strips_per_box' => $perBox] as $field => $given) {
                if ($given !== '' && (! ctype_digit($given) || (int) $given < 1 || (int) $given > 100000)) {
                    $addError('pack_invalid', ($field === 'units_per_strip' ? 'Units per strip' : 'Strips per box').' must be a whole number');

                    continue 2;
                }
            }
            foreach ($variants as &$v) {
                $perStrip !== '' && $v['units'] = (int) $perStrip;
                $perBox !== '' && $v['strips'] = (int) $perBox;
                if ($perStrip !== '' || $perBox !== '') {
                    $v['gap'] = null;
                    $v['single_pack'] = null;   // the file says the strip and box sizes itself
                }
            }
            unset($v);

            // The same medicine AND pack twice: identical price = duplicate; another price = conflict. Either way the first row wins.
            $dgda = $get($row, 'dgda_reg_no');
            $manufacturer = $get($row, 'manufacturer');
            $keys = [];
            foreach ($variants as $vi => $v) {
                $keys[$vi] = self::identityKey($name, $strength, $form, $manufacturer, $v['identity']);
                $prior = $seen[$keys[$vi]] ?? null;
                if ($prior) {
                    $same = $prior['price'] === $v['price'];
                    $addError($same ? 'duplicate_in_file' : 'same_pack_other_price',
                        $same ? "Same medicine, pack and price as line {$prior['line']} of this file" : "Same medicine and pack as line {$prior['line']} but another price: not imported, check which is right");

                    continue 2;
                }
            }
            if ($dgda !== '' && isset($dgdaSeen[mb_strtolower($dgda)])) {
                $addError('duplicate_in_file', 'Same DGDA registration number as line '.$dgdaSeen[mb_strtolower($dgda)]);

                continue;
            }
            foreach ($variants as $vi => $v) {
                $seen[$keys[$vi]] = ['line' => $line, 'price' => $v['price']];
            }
            if ($dgda !== '') {
                $dgdaSeen[mb_strtolower($dgda)] = $line;
            }

            $generic = $get($row, 'generic');
            $controlledFlag = self::bool($get($row, 'is_controlled'));
            $needsReview = $controlledFlag !== true && $generic !== '' && $this->controlled->hasGeneric($generic);
            $forms[$form] = ($forms[$form] ?? 0) + 1;

            $labels = ['pack_gap' => 'pack size not worked out', 'price_warning' => 'pack price check', 'controlled_review' => 'controlled: needs your review',
                'split_row' => 'row split into several medicines', 'high_price' => 'high price (50,000 BDT or more)',
                'maybe_box' => 'may be a box of strips'];
            $note = function (string $kind, string $detail) use (&$review, &$reviewExamples, $line, $name, $row, $revFh, &$rh, $writeCsv, $labels) {
                $review[$kind]++;
                if (count($reviewExamples[$kind]) < 10) {
                    $reviewExamples[$kind][] = ['line' => $line, 'name' => $name, 'why' => $detail];
                }
                $writeCsv($revFh, $rh, $row, ['line' => $line, 'kind' => $labels[$kind], 'detail' => $detail]);
            };
            if ($strength === '') {
                $review['no_strength']++;
            }
            if ($split) {
                $note('split_row', 'Split into '.count($variants).': '.implode('; ', array_map(fn ($v) => $name.' ('.$v['label'].') '.number_format($v['price'] / 100, 2), $variants)));
            }
            foreach ($variants as $v) {
                if ($v['gap']) {
                    $note('pack_gap', $v['gap']);
                }
                if ($v['warnings']) {
                    $note('price_warning', $v['warnings'][0]);
                }
                if ($v['single_pack'] !== null && $v['single_pack'] >= self::MAYBE_BOX_FROM && ! $v['gap']) {
                    $note('maybe_box', "One pack of {$v['single_pack']} units is read as ONE strip. It may be a box of strips: check units per strip and strips per box");
                }
                if ($v['price'] >= self::REVIEW_PRICE * 100) {
                    $note('high_price', number_format($v['price'] / 100, 2).' BDT per '.($v['container'] ?? 'unit'));
                }
            }
            if ($needsReview) {
                $note('controlled_review', "Generic \"$generic\" is on the controlled list");
            }

            foreach ($variants as $vi => $v) {
                $records[] = [
                    'line' => $line, 'key' => $keys[$vi], 'key4' => MedicineImporter::key($name, $strength, $form, $manufacturer), 'base_name' => $name,
                    'name' => $split ? $name.' ('.$v['label'].')' : $name, 'identity' => $v['identity'],
                    'form' => $form, 'strength' => $strength, 'generic' => $generic, 'manufacturer' => $manufacturer,
                    'category' => $get($row, 'category'), 'drug_class' => $get($row, 'drug_class'), 'price' => $v['price'], 'mrp' => $v['mrp'], 'units' => $v['units'], 'strips' => $v['strips'],
                    'dgda' => $dgda, 'barcode' => $get($row, 'barcode'), 'controlled' => $controlledFlag, 'rx' => self::bool($get($row, 'requires_prescription')),
                    'tax' => $get($row, 'tax_rate'), 'unit' => $get($row, 'unit') !== '' ? $get($row, 'unit') : self::unitName($v['container'], $form), 'ref' => $get($row, 'import_ref'),
                    'type' => $get($row, 'import_type'),
                    'pack_review' => $v['gap'] ? 'pack_gap' : ($v['single_pack'] !== null && $v['single_pack'] >= self::MAYBE_BOX_FROM ? 'maybe_box' : null),
                    'review' => $needsReview ? "Generic \"$generic\" is on the controlled list" : null,
                ];
            }
            if (isset($opts['progress']) && $rowsRead % 2000 === 0) {
                ($opts['progress'])($rowsRead);
            }
        }
        $errFh && fclose($errFh);
        $revFh && fclose($revFh);

        $plan = $this->plan($records, $defaults);
        $report = [
            'rows_read' => $rowsRead,
            'rows_ok' => $rowsRead - array_sum(array_column($errors, 'count')),
            'medicines' => count($records),               // one row can become several medicines (split rows)
            'would_create' => $plan['create'], 'would_update' => $plan['update'], 'unchanged' => $plan['unchanged'],
            'skipped' => array_sum(array_column($errors, 'count')),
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
                'medicines.units_per_strip', 'medicines.strips_per_box', 'medicines.generic_name', 'medicines.import_ref', 'medicines.import_key', 'medicines.not_in_latest_list', 'medicines.pack_review', 'medicines.pack_reviewed_at', 'brands.name as brand')
            ->get();
        $byImportKey = [];   // medicines an earlier import made: matched on the identity key (brand, strength, form, manufacturer AND pack)
        $byKey = [];         // medicines made by hand: matched on brand, strength, form and manufacturer
        $byDgda = [];
        foreach ($existing as $m) {
            if ($m->import_key) {
                $byImportKey[$m->import_key] = $m;
            } else {
                $byKey[MedicineImporter::key($m->name, $m->strength, $m->dosage_form, (string) $m->brand)] ??= $m;
            }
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
        $claimed = [];
        foreach ($records as $i => $r) {
            $m = ($r['dgda'] !== '' ? ($byDgda[mb_strtolower($r['dgda'])] ?? null) : null) ?? ($byImportKey[$r['key']] ?? null) ?? ($byKey[$r['key4']] ?? null);
            if ($m && isset($claimed[$m->id])) {
                $m = null;   // one existing medicine takes one row: another pack of the same brand is a new medicine
            }
            $m && $claimed[$m->id] = true;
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
                || (string) $m->generic_name !== $r['generic'] && $r['generic'] !== '' || (string) $m->import_ref !== $r['ref'] && $r['ref'] !== '' || $m->not_in_latest_list
                || ($m->pack_reviewed_at === null && (string) $m->pack_review !== (string) $r['pack_review']);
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
        // Only medicines an earlier import made can be "not in the latest list". Medicines made by hand (the demo ones) are never flagged.
        $notInList = $existing->filter(fn ($m) => $m->import_key && ! isset($matchedIds[$m->id]))->count();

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

        // Medicines an earlier import made are flagged "not in latest list" first; each one this file touches is cleared again below.
        DB::table('medicines')->whereNotNull('import_key')->update(['not_in_latest_list' => true]);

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
                        'import_key' => $r['key'], 'not_in_latest_list' => false, 'imported_unreviewed' => true,
                        'pack_review' => DB::raw($r['pack_review'] ? "CASE WHEN pack_reviewed_at IS NULL THEN '{$r['pack_review']}' ELSE pack_review END" : 'CASE WHEN pack_reviewed_at IS NULL THEN NULL ELSE pack_review END'),
                        'import_type' => $r['type'] !== '' ? $r['type'] : DB::raw('import_type'), 'updated_at' => $now,
                    ];
                    $before = (array) DB::table('medicines')->where('id', $id)->first(['selling_price', 'units_per_strip', 'strips_per_box', 'generic_name', 'import_ref', 'import_key', 'pack_review', 'pack_reviewed_at']);
                    DB::table('medicines')->where('id', $id)->update($set);
                    if ((string) $before['import_key'] !== $r['key'] || (int) round((float) $before['selling_price'] * 100) !== $r['price'] || (int) $before['units_per_strip'] !== $r['units']
                        || (int) $before['strips_per_box'] !== $r['strips'] || ($before['pack_reviewed_at'] === null && (string) $before['pack_review'] !== (string) $r['pack_review']) || ($r['generic'] !== '' && (string) $before['generic_name'] !== $r['generic'])) {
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
                    'is_active' => true, 'import_key' => $r['key'], 'import_ref' => $r['ref'] !== '' ? $r['ref'] : null, 'import_type' => $r['type'] !== '' ? $r['type'] : null,
                    'imported_unreviewed' => true,   // hidden from the online store until an official controlled list is loaded
                    'pack_review' => $r['pack_review'],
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

        // Medicines an earlier import made that this file did not touch stay flagged "not in latest list" (never deleted).
        $flagged = DB::table('medicines')->where('not_in_latest_list', true)->count();

        return ['created' => $created, 'updated' => $updated, 'flagged' => $flagged];
    }
}
