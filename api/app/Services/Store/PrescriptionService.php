<?php

namespace App\Services\Store;

use App\Agents\AgentTriggers;
use App\Models\Order;
use App\Models\Prescription;
use App\Models\PrescriptionAccessLog;
use App\Models\StoreAccount;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Prescription files are kept on the private disk (never public) and every staff view is logged. */
class PrescriptionService
{
    public const MAX_PER_ORDER = 5;

    public function store(Order $order, StoreAccount $account, UploadedFile $file, ?string $doctor, ?string $issued): Prescription
    {
        if (! $order->requires_prescription || ! in_array($order->status, [Order::ON_HOLD, Order::PENDING], true)) {
            throw ValidationException::withMessages(['file' => __('A prescription cannot be added to this order.')]);
        }
        if ($order->prescriptions()->count() >= self::MAX_PER_ORDER) {
            throw ValidationException::withMessages(['file' => 'You can upload at most '.self::MAX_PER_ORDER.' files per order.']);
        }

        $path = Storage::disk('local')->putFile('prescriptions', $file);

        $rx = Prescription::create([
            'store_account_id' => $account->id,
            'order_id' => $order->id,
            'image_path' => $path,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 200),
            'mime' => (string) $file->getMimeType(),
            'doctor_name' => $doctor,
            'issued_date' => $issued,
        ]);

        AgentTriggers::prescriptionUploaded($rx);

        return $rx;
    }

    /** The pharmacist has checked it. A prescription order waiting on hold can now be confirmed. */
    public function verify(Prescription $p, User $pharmacist): Prescription
    {
        return DB::transaction(function () use ($p, $pharmacist) {
            $p = Prescription::whereKey($p->id)->lockForUpdate()->firstOrFail();
            $this->requirePending($p);

            $p->update(['status' => 'verified', 'verified_by' => $pharmacist->id, 'verified_at' => now(), 'reject_reason' => null]);
            $this->log($p, $pharmacist, 'verify');

            $order = Order::whereKey($p->order_id)->lockForUpdate()->first();
            if ($order && $order->status === Order::ON_HOLD) {
                $order->update(['status' => Order::PENDING]);
                AgentTriggers::orderPending($order);     // verified: the assistant may now suggest confirming it
            }

            return $p;
        });
    }

    public function reject(Prescription $p, User $pharmacist, string $reason): Prescription
    {
        return DB::transaction(function () use ($p, $pharmacist, $reason) {
            $p = Prescription::whereKey($p->id)->lockForUpdate()->firstOrFail();
            $this->requirePending($p);

            $p->update(['status' => 'rejected', 'verified_by' => $pharmacist->id, 'verified_at' => now(), 'reject_reason' => $reason]);
            $this->log($p, $pharmacist, 'reject');

            return $p;
        });
    }

    public function log(Prescription $p, User $user, string $action): void
    {
        PrescriptionAccessLog::create([
            'prescription_id' => $p->id,
            'user_id' => $user->id,
            'action' => $action,
            'ip' => request()->ip(),
        ]);
    }

    private function requirePending(Prescription $p): void
    {
        if ($p->status !== 'pending') {
            throw ValidationException::withMessages(['prescription' => __('This prescription is already :status.', ['status' => $p->status])]);
        }
    }
}
