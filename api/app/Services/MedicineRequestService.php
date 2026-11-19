<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\Generic;
use App\Models\Medicine;
use App\Models\MedicineRequest;
use App\Models\StoreAccount;
use App\Models\User;
use App\Services\Messaging\MessageProvider;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Medicine requests: a verified customer asks for a medicine the shop does not have.
 * A request never reserves stock and never takes payment. Controlled medicines cannot be requested at all.
 */
class MedicineRequestService
{
    public function __construct(private MessageProvider $messages, private AuditLogger $audit) {}

    private static function norm(?string $s): string
    {
        return mb_strtolower(preg_replace('/\s+/', ' ', trim((string) $s)));
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    /** Sellable stock (smallest units) of one medicine, from the batches. */
    public function stockOf(int $medicineId): int
    {
        return (int) Batch::query()->where('medicine_id', $medicineId)->sellable()->sum('qty_available');
    }

    /** True when the name (or generic) is a controlled medicine in the catalogue. */
    private function looksControlled(string $name): bool
    {
        $n = self::norm($name);
        if ($n === '') {
            return false;
        }

        $byName = Medicine::query()->where('is_controlled', true)->whereRaw('LOWER(name) = ?', [$n])->exists();
        $byGeneric = Generic::query()->whereRaw('LOWER(name) = ?', [$n])
            ->whereIn('id', Medicine::query()->where('is_controlled', true)->whereNotNull('generic_id')->select('generic_id'))->exists();

        return $byName || $byGeneric;
    }

    /**
     * @param  array{medicine_id?:?int,name?:?string,strength?:?string,dosage_form?:?string,quantity?:?int,note?:?string}  $data
     *
     * @throws ValidationException
     */
    public function create(StoreAccount $account, array $data, ?string $ip = null): MedicineRequest
    {
        $medicine = null;
        $free = null;

        if (! empty($data['medicine_id'])) {
            $medicine = Medicine::query()->where('is_active', true)->find($data['medicine_id']);
            if (! $medicine) {
                $this->refuse('medicine_id', 'This medicine is not in our catalogue.');
            }
        } else {
            $free = trim((string) ($data['name'] ?? ''));
            if ($free === '') {
                $this->refuse('name', 'Type the medicine name.');
            }
            // A typed name that is a catalogue medicine is linked to it (so demand adds up under one name).
            $medicine = Medicine::query()->where('is_active', true)->where('is_controlled', false)->whereRaw('LOWER(name) = ?', [self::norm($free)])->first();
        }

        if (($medicine && $medicine->is_controlled) || ($free !== null && ! $medicine && $this->looksControlled($free))) {
            $this->refuse('medicine_id', 'Available in store only, with prescription. It cannot be requested online.');
        }

        if ($medicine && $this->stockOf($medicine->id) > 0) {
            $this->refuse('medicine_id', 'This medicine is in stock. You can order it instead of requesting it.');
        }

        return DB::transaction(function () use ($account, $data, $ip, $medicine, $free) {
            // Same phone, same medicine, still open: one request is enough.
            $dup = MedicineRequest::query()->lockForUpdate()->open()->where('phone', $account->phone)
                ->when($medicine, fn ($q) => $q->where('medicine_id', $medicine->id),
                    fn ($q) => $q->whereNull('medicine_id')->whereRaw('LOWER(free_name) = ?', [self::norm($free)])
                        ->whereRaw("LOWER(COALESCE(strength, '')) = ?", [self::norm($data['strength'] ?? '')]))
                ->exists();
            if ($dup) {
                $this->refuse('medicine_id', 'You have already requested this medicine. We will contact you when it is available.');
            }

            return MedicineRequest::create([
                'medicine_id' => $medicine?->id,
                'free_name' => $medicine ? null : mb_substr($free, 0, 255),
                'strength' => $medicine ? null : (($data['strength'] ?? null) ?: null),
                'dosage_form' => $medicine ? null : (($data['dosage_form'] ?? null) ?: null),
                'quantity' => max(1, min(1000, (int) ($data['quantity'] ?? 1))),
                'store_account_id' => $account->id,
                'phone' => $account->phone,
                'customer_name' => $account->name,
                'note' => ($data['note'] ?? null) ?: null,
                'status' => MedicineRequest::NEW,
                'ip' => $ip,
            ]);
        });
    }

    /** Stock arrived: waiting requests for this medicine become "available". Called when a sellable batch appears. */
    public static function flagAvailable(int $medicineId): int
    {
        return MedicineRequest::query()->where('medicine_id', $medicineId)
            ->whereIn('status', [MedicineRequest::NEW, MedicineRequest::CONTACTED])
            ->update(['status' => MedicineRequest::AVAILABLE, 'available_at' => now(), 'updated_at' => now()]);
    }

    /**
     * Staff moves a request along. `available` is also set automatically when stock arrives; `fulfilled` and `cancelled` close it.
     *
     * @param  array{status?:string,assigned_to?:?int,staff_note?:?string}  $data
     */
    public function update(MedicineRequest $r, array $data, User $by): MedicineRequest
    {
        $old = $r->only(['status', 'assigned_to']);

        if (isset($data['status']) && $data['status'] !== $r->status) {
            $r->status = $data['status'];
            match ($data['status']) {
                MedicineRequest::CONTACTED => $r->contacted_at ??= now(),
                MedicineRequest::AVAILABLE => $r->available_at ??= now(),
                MedicineRequest::FULFILLED => $r->fulfilled_at = now(),
                default => null,
            };
        }
        if (array_key_exists('assigned_to', $data)) {
            $r->assigned_to = $data['assigned_to'];
        }
        if (array_key_exists('staff_note', $data)) {
            $r->staff_note = $data['staff_note'];
        }
        $r->save();

        $changes = $this->audit->changes($old, $r->only(['status', 'assigned_to']));
        if ($changes) {
            $this->audit->record('medicine_request.updated', $by, null, "Medicine request #{$r->id} updated", ['request_id' => $r->id, 'changes' => $changes]);
        }

        return $r->fresh(['medicine:id,name', 'assignee:id,name']);
    }

    /** The pharmacist sends "it is available" through MessageProvider (fake driver by default). Only for an available request. */
    public function notify(MedicineRequest $r, User $by): MedicineRequest
    {
        if ($r->status !== MedicineRequest::AVAILABLE) {
            throw ValidationException::withMessages(['status' => 'Only a request marked available can be messaged.']);
        }

        $shop = app(BusinessSettings::class)->all()['shop_name'] ?? 'the pharmacy';
        $this->messages->send($r->phone, "{$shop}: {$r->displayName()} is now available. Please visit us or order online.");
        $r->forceFill(['notified_at' => now()])->save();
        // No phone number or name in the audit text.
        $this->audit->record('medicine_request.notified', $by, null, "Availability message sent for medicine request #{$r->id}", ['request_id' => $r->id]);

        return $r->fresh(['medicine:id,name', 'assignee:id,name']);
    }

    /**
     * Most requested medicines that are still missing: open requests grouped by medicine (or free-text name).
     *
     * @return list<array{medicine_id:?int,name:string,requests:int,quantity:int,last_requested_at:?string}>
     */
    public function demand(int $limit = 10): array
    {
        $rows = MedicineRequest::query()->open()
            ->selectRaw("medicine_id, LOWER(COALESCE(free_name, '')) AS fname, MAX(free_name) AS free_name, COUNT(*) AS requests, SUM(quantity) AS quantity, MAX(created_at) AS last_at")
            ->groupBy('medicine_id', DB::raw("LOWER(COALESCE(free_name, ''))"))
            ->orderByDesc('requests')->orderByDesc('last_at')->limit($limit)->get();

        $names = Medicine::query()->whereIn('id', $rows->pluck('medicine_id')->filter())->pluck('name', 'id');

        return $rows->map(fn ($r) => [
            'medicine_id' => $r->medicine_id,
            'name' => $r->medicine_id ? ($names[$r->medicine_id] ?? '?') : (string) $r->free_name,
            'requests' => (int) $r->requests,
            'quantity' => (int) $r->quantity,
            'last_requested_at' => $r->last_at ? Carbon::parse($r->last_at, 'UTC')->toIso8601String() : null,
        ])->all();
    }
}
