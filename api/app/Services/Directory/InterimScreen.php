<?php

namespace App\Services\Directory;

use App\Models\Generic;
use App\Models\Medicine;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * The interim conservative screen (resources/interim-screen.json): international schedule names that keep a medicine OUT of the public directory
 * while no official Bangladesh controlled list is loaded. It is NOT the official list (the file says so) and never allows ordering or requests.
 * Whole-word match on the generic name, so a combination that contains a screened name is hidden too. The match is resolved once to generic ids
 * (about 1,650 generics) and to the few medicines that have no generic link, and cached with the directory version.
 */
class InterimScreen
{
    /** @return array<string,mixed> */
    public function data(): array
    {
        static $data = null;
        if ($data === null) {
            $path = resource_path('interim-screen.json');
            $data = is_file($path) ? (json_decode((string) file_get_contents($path), true) ?: []) : [];
        }

        return $data;
    }

    /** @return list<string> */
    public function terms(): array
    {
        $d = $this->data();

        return array_values(array_unique(array_map('strtolower', array_merge($d['narcotics'] ?? [], $d['psychotropics'] ?? [], $d['precursors'] ?? []))));
    }

    /** For the Admin warning next to the switch. @return array<string,mixed> */
    public function info(): array
    {
        $d = $this->data();

        return ['title' => $d['title'] ?? '', 'source' => $d['source'] ?? '', 'compiled_on' => $d['compiled_on'] ?? '', 'note' => $d['note'] ?? '', 'terms' => count($this->terms())];
    }

    public function matches(?string $text): bool
    {
        if ($text === null || trim($text) === '') {
            return false;
        }
        $words = preg_split('/[^a-z]+/', strtolower(preg_replace('/[^\x20-\x7E]+/', ' ', $text)), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return (bool) array_intersect($words, $this->terms());
    }

    /** @return array{generic_ids:list<int>,medicine_ids:list<int>} */
    private function resolved(): array
    {
        return Cache::remember('directory:screen:'.MedicineDirectory::version(), 3600, function () {
            $genericIds = Generic::query()->get(['id', 'name'])->filter(fn (Generic $g) => $this->matches($g->name))->pluck('id')->map(fn ($i) => (int) $i)->values()->all();

            // Medicines with no generic link: matched on the typed generic name, or the brand name when that is empty too. These are few; the
            // query uses the (generic_id) index to find them.
            $medicineIds = Medicine::query()->whereNull('generic_id')->get(['id', 'name', 'generic_name'])
                ->filter(fn (Medicine $m) => $this->matches($m->generic_name ?: $m->name))->pluck('id')->map(fn ($i) => (int) $i)->values()->all();

            return ['generic_ids' => $genericIds, 'medicine_ids' => $medicineIds];
        });
    }

    /** Keep only medicines that do NOT match the screen. */
    public function whereNotScreened(Builder $q, string $table = 'medicines'): Builder
    {
        $r = $this->resolved();
        if ($r['generic_ids']) {
            $q->where(fn ($w) => $w->whereNull("$table.generic_id")->orWhereNotIn("$table.generic_id", $r['generic_ids']));
        }
        if ($r['medicine_ids']) {
            $q->whereNotIn("$table.id", $r['medicine_ids']);
        }

        return $q;
    }

    /** Medicines that DO match the screen. */
    public function whereScreened(Builder $q, string $table = 'medicines'): Builder
    {
        $r = $this->resolved();

        return $q->where(function ($w) use ($table, $r) {
            $w->whereRaw('1 = 0');
            if ($r['generic_ids']) {
                $w->orWhereIn("$table.generic_id", $r['generic_ids']);
            }
            if ($r['medicine_ids']) {
                $w->orWhereIn("$table.id", $r['medicine_ids']);
            }
        });
    }
}
