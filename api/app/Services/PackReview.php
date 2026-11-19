<?php

namespace App\Services;

use App\Models\Medicine;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The pack-size review: imported medicines whose strip / box size may be wrong ("may be a box of strips", "pack sizes not worked out")
 * are exported to a CSV, corrected by a person, and imported back with a preview.
 *
 * Stock is always kept in the smallest unit, so changing units per strip / strips per box NEVER changes a quantity: it only changes how
 * the stock is written ("5 boxes, 4 strips, 0 tablets"). A medicine that already has stock movements is shown with a warning and its
 * stock display before and after, and the apply needs an explicit confirmation. Every changed medicine gets its own audit entry with
 * the old and new values.
 */
class PackReview
{
    public const KINDS = ['maybe_box' => 'May be a box of strips', 'pack_gap' => 'Pack sizes not worked out'];

    public const COLUMNS = ['id', 'name', 'strength', 'dosage_form', 'manufacturer', 'file_id', 'review', 'units_per_strip', 'strips_per_box', 'price_per_unit', 'price_per_strip_now', 'price_per_box_now', 'stock_in_smallest_unit', 'has_stock_movements'];

    public function __construct(private AuditLogger $audit) {}

    /** How the stock reads: "5 boxes, 4 strips, 0 units" (the same smallest-unit number, written with the pack sizes). */
    public static function display(int $qty, int $unitsPerStrip, int $stripsPerBox): string
    {
        $unitsPerStrip = max(1, $unitsPerStrip);
        $stripsPerBox = max(1, $stripsPerBox);
        $perBox = $unitsPerStrip * $stripsPerBox;
        $boxes = $stripsPerBox > 1 ? intdiv($qty, $perBox) : 0;
        $rest = $qty - $boxes * $perBox;
        $strips = $unitsPerStrip > 1 ? intdiv($rest, $unitsPerStrip) : 0;
        $units = $rest - $strips * $unitsPerStrip;

        $parts = [];
        $boxes && $parts[] = $boxes.' '.($boxes === 1 ? 'box' : 'boxes');
        $strips && $parts[] = $strips.' '.($strips === 1 ? 'strip' : 'strips');
        ($units || ! $parts) && $parts[] = $units.' '.($units === 1 ? 'unit' : 'units');

        return implode(', ', $parts);
    }

    /** @return array<string,int> kind => medicines still waiting for review */
    public function counts(): array
    {
        $rows = Medicine::query()->whereNotNull('pack_review')->selectRaw('pack_review, COUNT(*) AS n')->groupBy('pack_review')->pluck('n', 'pack_review');

        return collect(array_keys(self::KINDS))->mapWithKeys(fn ($k) => [$k => (int) ($rows[$k] ?? 0)])->all();
    }

    /** Medicines with stock movements (they have, or had, stock): their pack change needs a warning. */
    private function movementIds(array $ids): array
    {
        return DB::table('stock_movements')->whereIn('medicine_id', $ids)->distinct()->pluck('medicine_id')->flip()->all();
    }

    /** @return \Generator<int,array<int,string|int|null>> */
    public function exportRows(?string $kind = null): \Generator
    {
        yield self::COLUMNS;
        $q = Medicine::query()->leftJoin('brands', 'brands.id', '=', 'medicines.brand_id')->whereNotNull('medicines.pack_review')
            ->when($kind, fn ($q) => $q->where('medicines.pack_review', $kind))
            ->select('medicines.*', 'brands.name as manufacturer')->orderBy('medicines.pack_review')->orderBy('medicines.name');

        foreach ($q->cursor()->chunk(500) as $chunk) {
            $ids = $chunk->pluck('id')->all();
            $stock = DB::table('batches')->whereIn('medicine_id', $ids)->groupBy('medicine_id')->selectRaw('medicine_id, SUM(qty_available) AS q')->pluck('q', 'medicine_id');
            $moved = $this->movementIds($ids);
            foreach ($chunk as $m) {
                $unit = (float) $m->selling_price;
                yield [
                    $m->id, $m->name, $m->strength, $m->dosage_form, $m->manufacturer, $m->import_ref, $m->pack_review, $m->units_per_strip, $m->strips_per_box,
                    number_format($unit, 2, '.', ''), number_format($unit * $m->units_per_strip, 2, '.', ''), number_format($unit * $m->units_per_strip * $m->strips_per_box, 2, '.', ''),
                    (int) ($stock[$m->id] ?? 0), isset($moved[$m->id]) ? 'yes' : 'no',
                ];
            }
        }
    }

    /**
     * Read the corrected CSV: only `id`, `units_per_strip` and `strips_per_box` are used (the other columns are for the reader).
     *
     * @return array{rows:list<array{line:int,id:int,units:int,strips:int}>,errors:list<array{line:int,reason:string}>}
     */
    public function parse(string $path): array
    {
        $fh = fopen($path, 'r');
        $head = null;
        $line = 0;
        $rows = [];
        $errors = [];
        $seen = [];
        while (($cols = fgetcsv($fh, 0, ',', '"', '')) !== false) {
            $line++;
            if ($line === 1) {
                $cols[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) ($cols[0] ?? ''));
            }
            if (count(array_filter($cols, fn ($c) => trim((string) $c) !== '')) === 0) {
                continue;
            }
            if ($head === null) {
                $head = array_map(fn ($c) => mb_strtolower(trim((string) $c)), $cols);
                foreach (['id', 'units_per_strip', 'strips_per_box'] as $need) {
                    if (! in_array($need, $head, true)) {
                        fclose($fh);
                        throw ValidationException::withMessages(['file' => "The first row must be a header with the columns id, units_per_strip and strips_per_box (missing: $need). Use the exported file."]);
                    }
                }

                continue;
            }
            if ($line > 50001) {
                $errors[] = ['line' => $line, 'reason' => 'More than 50,000 rows: the rest was not read.'];
                break;
            }
            $get = fn (string $c) => trim((string) ($cols[array_search($c, $head, true)] ?? ''));
            [$id, $u, $s] = [$get('id'), $get('units_per_strip'), $get('strips_per_box')];
            if (! ctype_digit($id) || (int) $id < 1) {
                $errors[] = ['line' => $line, 'reason' => 'The id is not a number'];

                continue;
            }
            foreach (['units_per_strip' => $u, 'strips_per_box' => $s] as $name => $v) {
                if (! ctype_digit($v) || (int) $v < 1 || (int) $v > 100000) {
                    $errors[] = ['line' => $line, 'reason' => "$name \"$v\" must be a whole number from 1 to 100000"];

                    continue 2;
                }
            }
            if (isset($seen[$id])) {
                $errors[] = ['line' => $line, 'reason' => "The id $id appears twice (first on line {$seen[$id]})"];

                continue;
            }
            $seen[$id] = $line;
            $rows[] = ['line' => $line, 'id' => (int) $id, 'units' => (int) $u, 'strips' => (int) $s];
        }
        fclose($fh);

        return ['rows' => $rows, 'errors' => $errors];
    }

    /**
     * Preview (nothing written) or apply, in one transaction. A file with any bad row is not applied.
     *
     * @return array<string,mixed>
     */
    public function import(string $path, bool $preview, bool $confirmStock, ?User $by): array
    {
        $parsed = $this->parse($path);
        $ids = array_column($parsed['rows'], 'id');
        $meds = Medicine::query()->whereIn('id', $ids)->get()->keyBy('id');
        $stock = DB::table('batches')->whereIn('medicine_id', $ids ?: [0])->groupBy('medicine_id')->selectRaw('medicine_id, SUM(qty_available) AS q')->pluck('q', 'medicine_id');
        $moved = $this->movementIds($ids ?: [0]);

        $errors = $parsed['errors'];
        $changes = [];
        $confirmed = 0;
        $warnings = [];
        foreach ($parsed['rows'] as $r) {
            $m = $meds[$r['id']] ?? null;
            if (! $m) {
                $errors[] = ['line' => $r['line'], 'reason' => "No medicine has the id {$r['id']}"];

                continue;
            }
            $same = (int) $m->units_per_strip === $r['units'] && (int) $m->strips_per_box === $r['strips'];
            if ($same) {
                $confirmed++;
                $changes[] = $r + ['same' => true, 'name' => $m->name, 'has_movements' => isset($moved[$m->id])];

                continue;
            }
            $qty = (int) ($stock[$m->id] ?? 0);
            $hasMovements = isset($moved[$m->id]);
            $row = $r + [
                'same' => false, 'name' => trim($m->name.' '.$m->strength), 'old_units' => (int) $m->units_per_strip, 'old_strips' => (int) $m->strips_per_box,
                'has_movements' => $hasMovements, 'stock' => $qty,
                'stock_before' => self::display($qty, (int) $m->units_per_strip, (int) $m->strips_per_box), 'stock_after' => self::display($qty, $r['units'], $r['strips']),
            ];
            $changes[] = $row;
            if ($hasMovements) {
                $warnings[] = ['line' => $r['line'], 'id' => $m->id, 'name' => $row['name'], 'stock_in_smallest_unit' => $qty, 'stock_before' => $row['stock_before'], 'stock_after' => $row['stock_after'],
                    'warning' => 'This medicine already has stock movements. The stock quantity stays the same ('.$qty.' in the smallest unit); only how it is written changes.'];
            }
        }

        $summary = [
            'rows_read' => count($parsed['rows']) + count($parsed['errors']),
            'will_change' => count(array_filter($changes, fn ($c) => ! $c['same'])),
            'confirmed_unchanged' => $confirmed,
            'with_stock_movements' => count($warnings),
            'stock_warnings' => array_slice($warnings, 0, 100),
            'error_count' => count($errors), 'errors' => array_slice($errors, 0, 50),
            'examples' => array_map(fn ($c) => ['name' => $c['name'], 'from' => "{$c['old_units']} x {$c['old_strips']}", 'to' => "{$c['units']} x {$c['strips']}"], array_slice(array_values(array_filter($changes, fn ($c) => ! $c['same'])), 0, 10)),
            'applied' => false,
        ];
        if ($preview) {
            return $summary;
        }
        if ($errors) {
            throw ValidationException::withMessages(['file' => 'The file has '.count($errors).' bad rows. Nothing was changed. Fix them and upload again.']);
        }
        if ($warnings && ! $confirmStock) {
            throw ValidationException::withMessages(['confirm_stock_changes' => count($warnings).' medicines already have stock movements. Read the warnings in the preview and confirm that their stock display will change (the quantities do not).']);
        }

        DB::transaction(function () use ($changes, $by, $summary) {
            $now = now();
            foreach ($changes as $c) {
                if (! $c['same']) {
                    Medicine::query()->whereKey($c['id'])->update(['units_per_strip' => $c['units'], 'strips_per_box' => $c['strips'], 'updated_at' => $now]);
                    $ok = $this->audit->record('medicine.pack_changed', $by, Medicine::query()->find($c['id']), "Pack size of {$c['name']} corrected: {$c['old_units']} x {$c['old_strips']} -> {$c['units']} x {$c['strips']}", [
                        'changes' => ['units_per_strip' => ['old' => $c['old_units'], 'new' => $c['units']], 'strips_per_box' => ['old' => $c['old_strips'], 'new' => $c['strips']]],
                        'had_stock_movements' => $c['has_movements'], 'stock_in_smallest_unit' => $c['stock'], 'stock_display_before' => $c['stock_before'], 'stock_display_after' => $c['stock_after'], 'via' => 'pack-size review',
                    ]);
                    if (! $ok) {
                        throw new \RuntimeException('The audit entry could not be written, so nothing was changed.');
                    }
                }
            }
            // Every medicine in the file is now reviewed (changed or confirmed as right): it leaves the review list and is never flagged again.
            foreach (array_chunk(array_column($changes, 'id'), 1000) as $part) {
                Medicine::query()->whereIn('id', $part)->update(['pack_review' => null, 'pack_reviewed_at' => $now]);
            }
            $this->audit->record('medicine.pack_review_applied', $by, null, "Pack-size review applied: {$summary['will_change']} changed, {$summary['confirmed_unchanged']} confirmed", [
                'changed' => $summary['will_change'], 'confirmed' => $summary['confirmed_unchanged'], 'with_stock_movements' => $summary['with_stock_movements'],
            ]);
        });

        return ['applied' => true] + $summary;
    }
}
