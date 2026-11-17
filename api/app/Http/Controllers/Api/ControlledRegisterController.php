<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ControlledDrugRegister;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Read-only view of the controlled drug register. Entries are only ever added by a sale. */
class ControlledRegisterController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:sanctum');
    }

    /** GET /api/controlled-register?from=2026-11-01&to=2026-11-30&search=&page= (dates are Asia/Dhaka days) */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', ControlledDrugRegister::class);

        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $tz = config('app.shop_timezone');
        $query = ControlledDrugRegister::query()->with(['medicine.unit', 'batch', 'pharmacist', 'sale'])
            ->when($data['from'] ?? null, fn ($q, $from) => $q->where('dispensed_at', '>=', Carbon::parse($from, $tz)->startOfDay()->utc()))
            ->when($data['to'] ?? null, fn ($q, $to) => $q->where('dispensed_at', '<=', Carbon::parse($to, $tz)->endOfDay()->utc()));

        if ($search = trim($data['search'] ?? '')) {
            $like = '%'.str_replace(['%', '_', '\\'], '', $search).'%';
            $query->where(fn (Builder $q) => $q->where('patient_name', 'like', $like)
                ->orWhere('patient_phone', 'like', $like)
                ->orWhere('doctor_name', 'like', $like)
                ->orWhere('doctor_registration_no', 'like', $like)
                ->orWhereHas('medicine', fn ($m) => $m->where('name', 'like', $like))
                ->orWhereHas('sale', fn ($s) => $s->where('invoice_no', 'like', $like)));
        }

        $page = $query->orderByDesc('dispensed_at')->orderByDesc('id')->paginate((int) ($data['per_page'] ?? 15))->withQueryString();

        $page->getCollection()->transform(fn (ControlledDrugRegister $r) => [
            'id' => $r->id,
            'dispensed_at' => $r->dispensed_at->toIso8601String(),
            'invoice_no' => $r->sale?->invoice_no,
            'medicine' => [
                'id' => $r->medicine->id,
                'name' => $r->medicine->name,
                'strength' => $r->medicine->strength,
                'dosage_form' => $r->medicine->dosage_form,
                'generic_name' => $r->medicine->generic_name,
                'unit' => $r->medicine->unit ? ['name' => $r->medicine->unit->name] : null,
                'units_per_strip' => $r->medicine->units_per_strip,
                'strips_per_box' => $r->medicine->strips_per_box,
            ],
            'batch_no' => $r->batch->batch_no,
            'expiry_date' => $r->batch->expiry_date->toDateString(),
            'quantity' => $r->quantity,
            'patient_name' => $r->patient_name,
            'patient_phone' => $r->patient_phone,
            'doctor_name' => $r->doctor_name,
            'doctor_registration_no' => $r->doctor_registration_no,
            'pharmacist' => $r->pharmacist?->name,
        ]);

        return response()->json($page);
    }
}
