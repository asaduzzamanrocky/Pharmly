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

    /** Medicines that must be asked about their pack size when they are received: marked by an import and not reviewed yet. */
    public static function needsConfirmation(Medicine $m): bool
    {
        return $m->pack_review !== null;
    }

    /**
     * THE audited way to change a medicine's strip / box size (used by the pack-size tool and by goods receipt): updates the two sizes,
     * writes one `medicine.pack_changed` entry with the old and new values, the stock in the smallest unit and how it reads before and
     * after. The stock quantity itself is never touched.
     *
     * @return array{id:int,name:string,old_units:int,old_strips:int,units:int,strips:int,has_movements:bool,stock:int,stock_before:string,stock_after:string}
     */
    public function changePack(Medicine $m, int $units, int $strips, ?User $by, string $via, ?int $stock = null, ?bool $hasMovements = null): array
    {
        $old = ['units' => (int) $m->units_per_strip, 'strips' => (int) $m->strips_per_box];
        $stock ??= (int) DB::table('batches')->where('medicine_id', $m->id)->sum('qty_available');
        $hasMovements ??= isset($this->movementIds([$m->id])[$m->id]);
        $row = [
            'id' => $m->id, 'name' => trim($m->name.' '.$m->strength), 'old_units' => $old['units'], 'old_strips' => $old['strips'], 'units' => $units, 'strips' => $strips,
            'has_movements' => $hasMovements, 'stock' => $stock,
            'stock_before' => self::display($stock, $old['units'], $old['strips']), 'stock_after' => self::display($stock, $units, $strips),
        ];

        Medicine::query()->whereKey($m->id)->update(['units_per_strip' => $units, 'strips_per_box' => $strips, 'updated_at' => now()]);
        $ok = $this->audit->record('medicine.pack_changed', $by, $m, "Pack size of {$row['name']} corrected: {$old['units']} x {$old['strips']} -> $units x $strips", [
            'changes' => ['units_per_strip' => ['old' => $old['units'], 'new' => $units], 'strips_per_box' => ['old' => $old['strips'], 'new' => $strips]],
            'had_stock_movements' => $hasMovements, 'stock_in_smallest_unit' => $stock, 'stock_display_before' => $row['stock_before'], 'stock_display_after' => $row['stock_after'], 'via' => $via,
        ]);
        if (! $ok) {
            throw new \RuntimeException('The audit entry could not be written, so nothing was changed.');
        }

        return $row;
    }

    /**
     * The safety net in the one place that adds stock: a medicine whose pack size was never checked must not get stock from a path that did not
     * ask. Every path that asks (goods receipt, Receive Stock, positive adjustments) clears the marker first, so it never trips here; a path that
     * forgot to ask (new code, a seeder) fails loudly instead of silently adding stock under a doubtful pack size.
     */
    public static function assertConfirmedBeforeStock(Medicine $m): void
    {
        $marker = Medicine::query()->whereKey($m->id)->value('pack_review');
        if ($marker !== null) {
            throw new \LogicException("Stock cannot be added to {$m->name} before its pack size is confirmed (marked \"$marker\"). Ask with PackReview::resolveAtReceipt() first.");
        }
    }

    /** The question asked at goods receipt: what the medicine is now, for the dialog. */
    public function questionFor(Medicine $m): array
    {
        $stock = (int) DB::table('batches')->where('medicine_id', $m->id)->sum('qty_available');
        $moved = isset($this->movementIds([$m->id])[$m->id]);

        return [
            'medicine_id' => $m->id, 'name' => trim($m->name.' '.$m->strength), 'dosage_form' => $m->dosage_form, 'review' => $m->pack_review,
            'review_label' => self::KINDS[$m->pack_review] ?? null,
            'units_per_strip' => (int) $m->units_per_strip, 'strips_per_box' => (int) $m->strips_per_box,
            'has_stock_movements' => $moved, 'stock_in_smallest_unit' => $stock, 'stock_display_now' => self::display($stock, (int) $m->units_per_strip, (int) $m->strips_per_box),
            'question' => 'How many tablets (units) in a strip? How many strips in a box?',
        ];
    }

    /**
     * Goods receipt, first time a marked medicine is received: the receiver must confirm or correct its pack sizes BEFORE the batch is saved.
     * No confirmation: 422 `pack_confirmation_required`. The same value as now is a confirmation (nothing changes, it is audited); another value
     * goes through changePack(), and for a medicine that already has stock movements it also needs `confirm_stock_change`. Then the marker is
     * cleared, so the next receipt is never asked again.
     *
     * @param  array{units_per_strip?:mixed,strips_per_box?:mixed,confirm_stock_change?:mixed}|null  $confirm
     */
    public function resolveAtReceipt(Medicine $m, ?array $confirm, ?User $by, string $field = '', string $via = 'goods receipt'): void
    {
        if (! self::needsConfirmation($m)) {
            return;
        }
        $key = $field === '' ? 'pack_confirm' : "$field.pack_confirm";
        if ($confirm === null || ! isset($confirm['units_per_strip'], $confirm['strips_per_box'])) {
            throw ValidationException::withMessages([$key => __('Confirm the pack size of :name first: how many units in a strip and how many strips in a box. It is marked ":pack_review" and has never been checked.', ['name' => $m->name, 'pack_review' => $m->pack_review])]);
        }
        $units = (int) $confirm['units_per_strip'];
        $strips = (int) $confirm['strips_per_box'];
        if ($units < 1 || $units > 100000 || $strips < 1 || $strips > 100000) {
            throw ValidationException::withMessages([$key => __('Units per strip and strips per box must be whole numbers from 1 to 100000.')]);
        }

        $changed = (int) $m->units_per_strip !== $units || (int) $m->strips_per_box !== $strips;
        if ($changed) {
            $q = $this->questionFor($m);
            if ($q['has_stock_movements'] && empty($confirm['confirm_stock_change'])) {
                throw ValidationException::withMessages([$key => "{$m->name} already has stock movements. Its stock ({$q['stock_in_smallest_unit']} in the smallest unit) stays the same but would read \"".self::display($q['stock_in_smallest_unit'], $units, $strips)."\" instead of \"{$q['stock_display_now']}\". Confirm that change."]);
            }
            $this->changePack($m, $units, $strips, $by, $via, $q['stock_in_smallest_unit'], $q['has_stock_movements']);
        } else {
            $this->audit->record('medicine.pack_confirmed', $by, $m, "Pack size of {$m->name} confirmed ($via): $units x $strips", ['units_per_strip' => $units, 'strips_per_box' => $strips, 'review' => $m->pack_review, 'via' => $via]);
        }

        Medicine::query()->whereKey($m->id)->update(['pack_review' => null, 'pack_reviewed_at' => now()]);
        $m->refresh();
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
                        throw ValidationException::withMessages(['file' => __('The first row must be a header with the columns id, units_per_strip and strips_per_box (missing: :need). Use the exported file.', ['need' => $need])]);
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
                    $this->changePack(Medicine::query()->findOrFail($c['id']), $c['units'], $c['strips'], $by, 'pack-size review', $c['stock'], $c['has_movements']);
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
