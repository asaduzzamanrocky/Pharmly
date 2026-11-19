<?php

namespace App\Services;

use App\Models\Medicine;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Switch "sold online" on or off for many medicines at once (Admin only, one audit entry per action).
 *
 * Switching ON is limited to medicines that are active, NOT controlled and do NOT need a prescription. Controlled medicines
 * are refused in the code that writes (not only in the filter): the update statement itself excludes them and every id is
 * checked again before it is written. Switching OFF is always allowed (it only hides a medicine from the shop).
 */
class BulkOnlineSale
{
    public const REASONS = [
        'controlled' => 'Controlled medicine: never sold online',
        'under_review' => 'Imported medicine held back while the catalogue is under review (no official controlled list loaded yet)',
        'prescription' => 'Prescription-only medicine: needs a pharmacist, switch it on one by one if the owner allows it',
        'inactive' => 'Inactive medicine',
        'already_online' => 'Already sold online',
        'already_offline' => 'Already not sold online',
    ];

    public function __construct(private AuditLogger $audit, private ControlledList $controlled) {}

    /** @param  array{search?:?string,category_id?:?int,brand_id?:?int,generic_id?:?int}  $filter */
    public static function hasFilter(array $filter): bool
    {
        return trim((string) ($filter['search'] ?? '')) !== ''
            || ! empty($filter['category_id']) || ! empty($filter['brand_id']) || ! empty($filter['generic_id']);
    }

    private function matching(array $filter): Builder
    {
        $q = Medicine::query();
        if ($id = $filter['category_id'] ?? null) {
            $q->where('category_id', $id);
        }
        if ($id = $filter['brand_id'] ?? null) {
            $q->where('brand_id', $id);
        }
        if ($id = $filter['generic_id'] ?? null) {
            $q->where('generic_id', $id);
        }
        if (($search = trim((string) ($filter['search'] ?? ''))) !== '') {
            $like = '%'.str_replace(['%', '_', '\\'], '', $search).'%';
            $q->where(fn (Builder $w) => $w->where('name', 'like', $like)->orWhere('generic_name', 'like', $like)
                ->orWhere('barcode', 'like', $like)->orWhere('strength', 'like', $like));
        }

        return $q;
    }

    /** Medicines this action would change. */
    private function eligible(Builder $matching, string $action): Builder
    {
        $q = clone $matching;

        if ($action === 'on') {
            return $this->controlled->whereVisibleOnline($q->where('is_active', true))->where('requires_prescription', false)->where('is_online', false);
        }

        return $q->where('is_online', true);
    }

    /** @return array{matched:int,will_change:int,skipped:array<string,int>,reasons:array<string,string>} */
    public function preview(array $filter, string $action): array
    {
        $m = $this->matching($filter);
        $matched = (clone $m)->count();
        $change = $this->eligible($m, $action)->count();

        $skipped = [];
        if ($action === 'on') {
            // Each skipped medicine is counted once, under the first reason that applies.
            // Controlled = the flag on OR the generic on the controlled list (ControlledList).
            $skipped['controlled'] = $this->controlled->whereControlled(clone $m)->count();
            $gate = $this->controlled->gateActive();
            $skipped['under_review'] = $gate ? $this->controlled->whereNotControlled(clone $m)->where('imported_unreviewed', true)->count() : 0;
            $notControlled = fn () => $this->controlled->whereVisibleOnline(clone $m);
            $skipped['prescription'] = $notControlled()->where('requires_prescription', true)->count();
            $skipped['inactive'] = $notControlled()->where('requires_prescription', false)->where('is_active', false)->count();
            $skipped['already_online'] = $notControlled()->where('requires_prescription', false)->where('is_active', true)->where('is_online', true)->count();
        } else {
            $skipped['already_offline'] = (clone $m)->where('is_online', false)->count();
        }
        $skipped = array_filter($skipped);

        return [
            'matched' => $matched,
            'will_change' => $change,
            'skipped' => $skipped,
            'reasons' => array_intersect_key(self::REASONS, $skipped),
        ];
    }

    /**
     * @param  int|null  $expected  the count the admin saw in the preview; if it changed meanwhile nothing is written
     * @return array{matched:int,changed:int,skipped:array<string,int>,reasons:array<string,string>}
     *
     * @throws \RuntimeException when the count changed since the preview
     */
    public function apply(array $filter, string $action, User $user, ?int $expected = null): array
    {
        if (! self::hasFilter($filter)) {
            throw new \InvalidArgumentException('Choose a category, brand, generic or search text first.');
        }

        return DB::transaction(function () use ($filter, $action, $user, $expected) {
            $preview = $this->preview($filter, $action);
            if ($expected !== null && $expected !== $preview['will_change']) {
                throw new \RuntimeException('The number of medicines changed since the preview. Preview again.');
            }

            $ids = $this->eligible($this->matching($filter), $action)->pluck('id');
            $changed = 0;

            foreach ($ids->chunk(500) as $chunk) {
                $ids500 = $chunk->values()->all();

                if ($action === 'on') {
                    // The refusal is in the write itself: controlled, prescription and inactive rows can never match this UPDATE.
                    $changed += $this->controlled->whereVisibleOnline(Medicine::query()->whereIn('id', $ids500))
                        ->where('requires_prescription', false)->where('is_active', true)
                        ->update(['is_online' => true, 'updated_at' => now()]);
                    $this->refuseIfControlledOnline($ids500);
                } else {
                    $changed += Medicine::query()->whereIn('id', $ids500)->update(['is_online' => false, 'updated_at' => now()]);
                }
            }

            $entry = $this->audit->record(
                $action === 'on' ? 'medicines.bulk_online_on' : 'medicines.bulk_online_off',
                $user,
                null,
                ($action === 'on' ? 'Sell online switched ON' : 'Sell online switched OFF')." for $changed medicines",
                ['action' => $action, 'filter' => array_filter($filter, fn ($v) => $v !== null && $v !== ''), 'matched' => $preview['matched'], 'changed' => $changed, 'skipped' => $preview['skipped']],
            );
            if (! $entry) {
                throw new \RuntimeException('The audit entry could not be written, so nothing was changed.');
            }

            return ['matched' => $preview['matched'], 'changed' => $changed, 'skipped' => $preview['skipped'], 'reasons' => $preview['reasons']];
        });
    }

    /** Last line of defence: a controlled medicine that is online after the write rolls everything back. */
    protected function refuseIfControlledOnline(array $ids): void
    {
        if ($this->controlled->whereControlled(Medicine::query()->whereIn('id', $ids))->where('is_online', true)->exists()) {
            throw new \LogicException('A controlled medicine can never be sold online.');
        }
    }
}
