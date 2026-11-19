<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ListsResources;
use App\Http\Controllers\Controller;
use App\Models\ControlledDrugRegister;
use App\Models\Customer;
use App\Models\Doctor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DoctorController extends Controller
{
    use ListsResources;

    public function __construct()
    {
        $this->middleware('auth:sanctum');
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Doctor::class);

        return $this->listResponse(Doctor::query(), $request, ['name', 'registration_no', 'phone', 'speciality']);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Doctor::class);

        $request->merge([
            'registration_no' => trim((string) $request->input('registration_no')),
            'phone' => Customer::normalizePhone($request->input('phone')),
        ]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'registration_no' => ['required', 'string', 'max:50', 'unique:doctors,registration_no'],
            'phone' => ['nullable', 'string', 'regex:/^\+?[0-9]{7,15}$/'],
            'speciality' => ['nullable', 'string', 'max:255'],
        ]);

        return response()->json(Doctor::create($data), 201);
    }

    public function show(Doctor $doctor): JsonResponse
    {
        $this->authorize('view', $doctor);

        return response()->json($doctor);
    }

    public function update(Request $request, Doctor $doctor): JsonResponse
    {
        $this->authorize('update', $doctor);

        if ($request->has('registration_no')) {
            $request->merge(['registration_no' => trim((string) $request->input('registration_no'))]);
        }
        if ($request->has('phone')) {
            $request->merge(['phone' => Customer::normalizePhone($request->input('phone'))]);
        }

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'registration_no' => ['sometimes', 'string', 'max:50', Rule::unique('doctors', 'registration_no')->ignore($doctor->id)],
            'phone' => ['nullable', 'string', 'regex:/^\+?[0-9]{7,15}$/'],
            'speciality' => ['nullable', 'string', 'max:255'],
        ]);

        $doctor->update($data);

        return response()->json($doctor->fresh());
    }

    public function destroy(Doctor $doctor): JsonResponse
    {
        $this->authorize('delete', $doctor);

        // The register points at the doctor and is never edited, so a doctor who appears in it stays.
        if (ControlledDrugRegister::where('doctor_id', $doctor->id)->exists()) {
            return response()->json([
                'message' => __('This doctor appears in the controlled drug register and cannot be deleted.'),
            ], 422);
        }

        $doctor->delete();

        return response()->json(['message' => __('Doctor deleted successfully.')]);
    }
}
