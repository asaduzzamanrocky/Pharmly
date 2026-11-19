<?php

namespace App\Services;

use App\Models\ControlledGeneric;
use App\Models\DrugClass;
use App\Models\Generic;
use App\Models\Medicine;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Which medicines are controlled. ONE place for the rule, used by the storefront, requests, bulk "Sell online", online orders,
 * reminders and the catalogue import:
 *
 *   a medicine is controlled when its own flag `is_controlled` is on, OR its generic is on the Admin-managed controlled list.
 *
 * The list (table controlled_generics) is never pre-filled from memory. It starts with the generics of medicines that were
 * already marked controlled; everything else is added by an Admin by hand or by a CSV import. Until an Admin imports a list
 * marked as official, `officialLoaded()` is false and the screens show a warning.
 */
class ControlledList
{
    /**
     * Names and generic ids are read once per request (shared by every instance, so a row-by-row search reads them once).
     * Any change to the list flushes it (model events and flush()). A new request always starts fresh, so a long-lived process
     * (a test, a queue worker) never keeps an old list.
     */
    private static ?array $snapshot = null;

    private static ?int $snapshotRequest = null;

    public function __construct(private AuditLogger $audit) {}

    public static function flush(): void
    {
        self::$snapshot = null;
        self::$snapshotRequest = null;
    }

    /** @return array{keys:array<string,int>,ids:array<int,int>,official:bool} */
    private function snap(): array
    {
        $request = spl_object_id(request());
        if (self::$snapshot === null || self::$snapshotRequest !== $request) {
            self::$snapshot = [
                'keys' => ControlledGeneric::query()->pluck('id', 'name_key')->all(),
                'ids' => ControlledGeneric::query()->whereNotNull('generic_id')->pluck('generic_id')->all(),
                'official' => ControlledGeneric::query()->where('is_official', true)->exists(),
            ];
            self::$snapshotRequest = $request;
        }

        return self::$snapshot;
    }

    /** Lower case, letters and digits only, single spaces: "Diazepam  (Valium)" and "diazepam valium" are the same key. */
    public static function key(?string $name): string
    {
        return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower((string) $name)));
    }

    // ---- the rule -------------------------------------------------------------------------------------------------------------

    /** @return array<string,int> name_key => entry id */
    public function keys(): array
    {
        return $this->snap()['keys'];
    }

    /** Is this generic name on the controlled list (exact, ignoring case and punctuation)? */
    public function hasGeneric(?string $name): bool
    {
        $k = self::key($name);

        return $k !== '' && isset($this->keys()[$k]);
    }

    /** Ids of catalogue generics that are on the list (linked by id). */
    public function genericIds(): array
    {
        return $this->snap()['ids'];
    }

    /** Names to compare with LOWER(TRIM(generic_name)) in SQL: the normalised key and the name as written, both lower case. */
    private function sqlNames(): array
    {
        $out = [];
        foreach (ControlledGeneric::query()->get(['name', 'name_key']) as $e) {
            $out[$e->name_key] = true;
            $out[mb_strtolower(trim($e->name))] = true;
        }

        return array_keys($out);
    }

    public function isControlledMedicine(Medicine $m): bool
    {
        if ($m->is_controlled) {
            return true;
        }
        $m->loadMissing('generic:id,name');
        $keys = $this->keys();
        if ($m->generic_id && in_array($m->generic_id, $this->genericIds(), true)) {
            return true;
        }

        return ($m->generic?->name && isset($keys[self::key($m->generic->name)])) || ($m->generic_name && isset($keys[self::key($m->generic_name)]));
    }

    /**
     * Keep only medicines that are NOT controlled (flag off and generic not on the list). Works on a query of `medicines`
     * (also when the table is joined or aliased: pass the column prefix).
     */
    public function whereNotControlled(Builder $q, string $table = 'medicines'): Builder
    {
        $q->where("$table.is_controlled", false);
        $ids = $this->genericIds();
        $names = $this->sqlNames();

        if ($ids) {
            $q->where(fn ($w) => $w->whereNull("$table.generic_id")->orWhereNotIn("$table.generic_id", $ids));
        }
        if ($names) {
            // Same normalisation as key() for the typed generic name: lower case; punctuation is compared as stored.
            $q->where(fn ($w) => $w->whereNull("$table.generic_name")->orWhereNotIn(DB::raw("LOWER(TRIM($table.generic_name))"), $names));
        }

        return $q;
    }

    /** The opposite: medicines that ARE controlled (flag on, or generic on the list). */
    public function whereControlled(Builder $q, string $table = 'medicines'): Builder
    {
        $ids = $this->genericIds();
        $names = $this->sqlNames();

        return $q->where(function ($w) use ($table, $ids, $names) {
            $w->where("$table.is_controlled", true);
            if ($ids) {
                $w->orWhereIn("$table.generic_id", $ids);
            }
            if ($names) {
                $w->orWhereIn(DB::raw("LOWER(TRIM($table.generic_name))"), $names);
            }
        });
    }

    /**
     * Does a typed name look like a controlled medicine? Matched against generic names (the list and the generics of controlled
     * medicines) and brand names (medicines that are controlled), ignoring case, punctuation and small spelling mistakes.
     *
     * @return array{type:string,name:string}|null
     */
    public function matchText(string $text): ?array
    {
        $typed = self::key($text);
        if ($typed === '') {
            return null;
        }

        $candidates = [];
        foreach (ControlledGeneric::query()->pluck('name') as $n) {
            $candidates[self::key($n)] = ['type' => 'generic', 'name' => $n];
        }
        $flagged = Medicine::query()->where('is_controlled', true)->with('generic:id,name')->get(['id', 'name', 'generic_id', 'generic_name']);
        foreach ($flagged as $m) {
            $candidates[self::key($m->name)] ??= ['type' => 'brand', 'name' => $m->name];
            foreach ([$m->generic?->name, $m->generic_name] as $g) {
                if ($g) {
                    $candidates[self::key($g)] ??= ['type' => 'generic', 'name' => $g];
                }
            }
        }
        // Every brand of a listed generic is controlled too.
        $listed = ControlledGeneric::query()->get(['generic_id', 'name_key']);
        $brandQuery = Medicine::query()->where(function ($w) use ($listed) {
            $ids = $listed->pluck('generic_id')->filter()->all();
            $names = $listed->pluck('name_key')->all();
            $w->whereRaw('1 = 0');
            if ($ids) {
                $w->orWhereIn('generic_id', $ids);
            }
            if ($names) {
                $w->orWhereIn(DB::raw('LOWER(TRIM(generic_name))'), $names);
            }
        });
        foreach ($brandQuery->pluck('name') as $n) {
            $candidates[self::key($n)] ??= ['type' => 'brand', 'name' => $n];
        }
        unset($candidates['']);

        $tokens = array_values(array_filter(explode(' ', $typed), fn ($t) => mb_strlen($t) >= 4));
        foreach ($candidates as $key => $info) {
            if (self::similar($typed, $key) || (str_contains($key, ' ') && str_contains(" $typed ", " $key "))) {
                return $info;
            }
            if (! str_contains($key, ' ')) {
                foreach ($tokens as $t) {
                    if (self::similar($t, $key)) {
                        return $info;
                    }
                }
            }
        }

        return null;
    }

    /** Equal, or a spelling slip apart (1 letter for names up to 8 letters, 2 above; short names must match exactly). */
    private static function similar(string $a, string $b): bool
    {
        if ($a === $b) {
            return true;
        }
        $len = max(strlen($a), strlen($b));
        if ($len < 5 || ! mb_check_encoding($a, 'ASCII') || ! mb_check_encoding($b, 'ASCII') || abs(strlen($a) - strlen($b)) > 2 || $len > 60) {
            return false;
        }

        return levenshtein($a, $b) <= ($len <= 8 ? 1 : 2);
    }

    // ---- status and the official-source warning -------------------------------------------------------------------------------

    public function officialLoaded(): bool
    {
        return $this->snap()['official'];
    }

    // ---- the catalogue-review gate ---------------------------------------------------------------------------------------------

    /**
     * While no OFFICIAL controlled list is loaded, medicines made by a catalogue import (`imported_unreviewed`) are held back from the
     * ONLINE store: not listed, not orderable, not requestable, not in refills or chat. The POS is not affected. The gate lifts by itself
     * when an Admin imports a list marked official.
     */
    public function gateActive(): bool
    {
        return ! $this->officialLoaded();
    }

    /** How many imported medicines the gate is holding back (0 when the gate is off). */
    public function heldCount(): int
    {
        return $this->gateActive() ? Medicine::query()->where('imported_unreviewed', true)->count() : 0;
    }

    /** @return array{active:bool,held:int,message:?string} */
    public function reviewStatus(): array
    {
        $held = $this->heldCount();

        return [
            'active' => $held > 0,
            'held' => $held,
            'message' => $held > 0 ? "Catalogue under review: $held imported medicines are hidden from the online store until an official controlled list is imported." : null,
        ];
    }

    /** Not controlled AND not held by the gate: what the online store may show. */
    public function whereVisibleOnline(Builder $q, string $table = 'medicines'): Builder
    {
        $this->whereNotControlled($q, $table);
        if ($this->gateActive()) {
            $q->where("$table.imported_unreviewed", false);
        }

        return $q;
    }

    /** Controlled, or held by the gate: it must not be sold, ordered or requested online. */
    public function isBlockedOnline(Medicine $m): bool
    {
        return $this->isControlledMedicine($m) || ($this->gateActive() && (bool) $m->imported_unreviewed);
    }

    /** @return array{official_loaded:bool,entries:int,official_entries:int,warning:string|null} */
    public function status(): array
    {
        $official = ControlledGeneric::query()->where('is_official', true)->count();

        return [
            'official_loaded' => $official > 0,
            'entries' => ControlledGeneric::query()->count(),
            'official_entries' => $official,
            'warning' => $official > 0 ? null : 'Controlled list not loaded from an official source',
        ];
    }

    // ---- changes (always audited) ----------------------------------------------------------------------------------------------

    /**
     * Add one generic by hand. A name already on the list is refused (422).
     *
     * @throws ValidationException
     */
    public function add(string $name, ?int $drugClassId, string $source, bool $official, ?User $by): ControlledGeneric
    {
        $name = trim($name);
        $key = self::key($name);
        if ($key === '') {
            throw ValidationException::withMessages(['name' => __('Type a generic name.')]);
        }
        if (ControlledGeneric::query()->where('name_key', $key)->exists()) {
            throw ValidationException::withMessages(['name' => __('This generic is already on the list.')]);
        }

        self::flush();

        return DB::transaction(function () use ($name, $key, $drugClassId, $source, $official, $by) {
            $entry = ControlledGeneric::create($this->attributes($name, $key, $drugClassId, $source, $official, $by));
            $this->mustAudit('controlled_list.added', $by, "Controlled list: added {$entry->name}", ['name' => $entry->name, 'source' => $source, 'official' => $official]);

            return $entry;
        });
    }

    public function remove(ControlledGeneric $entry, ?User $by): void
    {
        self::flush();
        DB::transaction(function () use ($entry, $by) {
            $info = ['name' => $entry->name, 'source' => $entry->source, 'official' => $entry->is_official];
            $entry->delete();
            $this->mustAudit('controlled_list.removed', $by, "Controlled list: removed {$info['name']}", $info);
        });
    }

    /** When a medicine is marked controlled its generic joins the list (so the other brands of it are caught too). Never fails the save. */
    public function ensureFromMedicine(Medicine $m): void
    {
        try {
            self::flush();
            if (! $m->is_controlled) {
                return;
            }
            $name = $m->generic_id ? Generic::query()->whereKey($m->generic_id)->value('name') : $m->generic_name;
            $key = self::key($name);
            if ($key === '' || ControlledGeneric::query()->where('name_key', $key)->exists()) {
                return;
            }
            $entry = ControlledGeneric::create($this->attributes((string) $name, $key, null, 'Generic of a medicine marked controlled', false, null));
            $this->audit->record('controlled_list.auto_added', null, null, "Controlled list: {$entry->name} added because a medicine was marked controlled", ['name' => $entry->name, 'medicine_id' => $m->id], 'system');
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** @return array<string,mixed> */
    private function attributes(string $name, string $key, ?int $drugClassId, string $source, bool $official, ?User $by): array
    {
        $generic = Generic::query()->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($name)])->first();

        return [
            'name' => mb_substr($name, 0, 255), 'name_key' => mb_substr($key, 0, 190), 'generic_id' => $generic?->id,
            'drug_class_id' => $drugClassId ?? $generic?->drug_class_id, 'source' => mb_substr($source, 0, 255),
            'is_official' => $official, 'added_by' => $by?->id,
        ];
    }

    private function mustAudit(string $action, ?User $by, string $text, array $meta): void
    {
        if (! $this->audit->record($action, $by, null, $text, $meta)) {
            throw new \RuntimeException('The audit entry could not be written, so nothing was changed.');
        }
    }

    // ---- CSV import with preview ---------------------------------------------------------------------------------------------

    /**
     * Read a CSV file: a header row with a column named name / generic / generic_name (and optionally drug_class), or one column of names.
     *
     * @return array{rows:list<array{line:int,name:string,drug_class:?string}>,errors:list<array{line:int,reason:string}>}
     */
    public function parseCsv(string $path): array
    {
        $fh = fopen($path, 'r');
        $rows = [];
        $errors = [];
        $line = 0;
        $map = null;

        while (($cols = fgetcsv($fh, 0, ',', '"', '')) !== false) {
            $line++;
            if ($line === 1) {
                $cols[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) ($cols[0] ?? ''));
            }
            if ($cols === [null] || count(array_filter($cols, fn ($c) => trim((string) $c) !== '')) === 0) {
                continue;
            }
            if ($map === null) {
                $head = array_map(fn ($c) => self::key($c), $cols);
                $name = collect(['name', 'generic', 'generic name', 'generic_name', 'generic name'])->map(fn ($n) => self::key($n))->first(fn ($n) => in_array($n, $head, true));
                if ($name !== null) {
                    $classCol = array_search('drug class', $head, true);
                    $classCol = $classCol === false ? array_search('class', $head, true) : $classCol;
                    $map = ['name' => array_search($name, $head, true), 'class' => $classCol === false ? null : $classCol];

                    continue;
                }
                $map = ['name' => 0, 'class' => null];   // no header: the first column holds the names
            }
            if ($line > 5001) {
                $errors[] = ['line' => $line, 'reason' => 'More than 5,000 rows: the rest was not read.'];
                break;
            }
            $name = trim((string) ($cols[$map['name']] ?? ''));
            if ($name === '' || mb_strlen($name) > 255 || self::key($name) === '') {
                $errors[] = ['line' => $line, 'reason' => $name === '' ? 'Empty name.' : 'The name is too long or has no letters.'];

                continue;
            }
            $rows[] = ['line' => $line, 'name' => $name, 'drug_class' => $map['class'] !== null ? (trim((string) ($cols[$map['class']] ?? '')) ?: null) : null];
        }
        fclose($fh);

        return ['rows' => $rows, 'errors' => $errors];
    }

    /**
     * Preview (nothing written) or apply a CSV import in one transaction. An import marked official needs a source label.
     *
     * @return array<string,mixed>
     */
    public function import(string $path, string $sourceLabel, bool $official, bool $preview, ?User $by): array
    {
        $sourceLabel = trim($sourceLabel);
        if ($official && mb_strlen($sourceLabel) < 3) {
            throw ValidationException::withMessages(['source_label' => __('Say where the official list comes from (for example the name and year of the DGDA list).')]);
        }
        if (! $official && $sourceLabel === '') {
            $sourceLabel = 'CSV import (not marked official)';
        }

        $parsed = $this->parseCsv($path);
        $existing = ControlledGeneric::query()->get(['id', 'name_key', 'is_official'])->keyBy('name_key');
        $classes = DrugClass::query()->get(['id', 'name'])->keyBy(fn ($c) => self::key($c->name));
        $seen = [];
        $new = [];
        $present = [];
        $dupes = 0;
        $unknownClass = 0;

        foreach ($parsed['rows'] as $r) {
            $key = self::key($r['name']);
            if (isset($seen[$key])) {
                $dupes++;

                continue;
            }
            $seen[$key] = true;
            $classId = null;
            if ($r['drug_class'] !== null) {
                $classId = $classes[self::key($r['drug_class'])]->id ?? null;
                $unknownClass += $classId ? 0 : 1;
            }
            if ($existing->has($key)) {
                $present[] = ['key' => $key, 'id' => $existing[$key]->id, 'was_official' => $existing[$key]->is_official];

                continue;
            }
            $new[] = ['name' => $r['name'], 'key' => $key, 'class_id' => $classId];
        }

        $upgrade = $official ? array_values(array_filter($present, fn ($p) => ! $p['was_official'])) : [];
        $summary = [
            'rows_read' => count($parsed['rows']) + count($parsed['errors']),
            'new' => count($new),
            'already_on_list' => count($present),
            'will_be_marked_official' => count($upgrade),
            'duplicates_in_file' => $dupes,
            'unknown_drug_class' => $unknownClass,
            'errors' => array_slice($parsed['errors'], 0, 20),
            'error_count' => count($parsed['errors']),
            'examples' => array_map(fn ($n) => $n['name'], array_slice($new, 0, 10)),
            'official' => $official,
            'source_label' => $sourceLabel,
            'applied' => false,
        ];
        if ($preview) {
            return $summary;
        }

        self::flush();
        DB::transaction(function () use ($new, $upgrade, $official, $sourceLabel, $by, $summary) {
            foreach ($new as $n) {
                ControlledGeneric::create($this->attributes($n['name'], $n['key'], $n['class_id'], $sourceLabel, $official, $by));
            }
            if ($upgrade) {
                ControlledGeneric::query()->whereIn('id', array_column($upgrade, 'id'))->update(['is_official' => true, 'source' => $sourceLabel, 'updated_at' => now()]);
            }
            $this->mustAudit('controlled_list.imported', $by, 'Controlled list: CSV import'.($official ? ' (official source)' : '').": {$summary['new']} added", [
                'source' => $sourceLabel, 'official' => $official, 'rows_read' => $summary['rows_read'], 'added' => $summary['new'],
                'marked_official' => $summary['will_be_marked_official'], 'already_on_list' => $summary['already_on_list'], 'errors' => $summary['error_count'],
            ]);
        });

        return ['applied' => true] + $summary;
    }
}
