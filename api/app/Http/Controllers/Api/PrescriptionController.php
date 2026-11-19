<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Prescription;
use App\Services\Store\PrescriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Pharmacist side of uploaded prescriptions. Files are private; every view is logged. */
class PrescriptionController extends Controller
{
    public function __construct(private PrescriptionService $service)
    {
        $this->middleware('auth:sanctum');
    }

    private function present(Prescription $p): array
    {
        $p->loadMissing(['order:id,order_no,status', 'customer:id,name,phone', 'verifier:id,name']);

        return [
            'id' => $p->id,
            'status' => $p->status,
            'uploaded_at' => $p->created_at->toIso8601String(),
            'doctor_name' => $p->doctor_name,
            'issued_date' => $p->issued_date?->toDateString(),
            'mime' => $p->mime,
            'original_name' => $p->original_name,
            'reject_reason' => $p->reject_reason,
            'agent_reading' => $p->agent_reading,
            'verified_by' => $p->verifier?->name,
            'verified_at' => $p->verified_at?->toIso8601String(),
            'order' => $p->order ? ['id' => $p->order->id, 'order_no' => $p->order->order_no, 'status' => $p->order->status] : null,
            'customer' => ['id' => $p->customer->id, 'name' => $p->customer->name, 'phone' => $p->customer->phone],
        ];
    }

    /** GET /api/prescriptions?status=pending|verified|rejected */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Prescription::class);
        $data = $request->validate(['status' => ['nullable', 'in:pending,verified,rejected']]);

        $page = Prescription::query()->with(['order:id,order_no,status', 'customer:id,name,phone', 'verifier:id,name'])
            ->when($data['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->latest('id')->paginate(15)->withQueryString();
        $page->getCollection()->transform(fn (Prescription $p) => $this->present($p));

        return response()->json($page);
    }

    public function show(Prescription $prescription): JsonResponse
    {
        $this->authorize('view', $prescription);

        return response()->json($this->present($prescription));
    }

    /** GET /api/prescriptions/{id}/file - the image or PDF itself (logged). */
    public function file(Request $request, Prescription $prescription): StreamedResponse
    {
        $this->authorize('viewFile', $prescription);
        $this->service->log($prescription, $request->user(), 'view');

        return Storage::disk('local')->response($prescription->image_path, $prescription->original_name, [
            'Content-Type' => $prescription->mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function verify(Request $request, Prescription $prescription): JsonResponse
    {
        $this->authorize('verify', $prescription);

        return response()->json($this->present($this->service->verify($prescription, $request->user())));
    }

    public function reject(Request $request, Prescription $prescription): JsonResponse
    {
        $this->authorize('verify', $prescription);
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']]);

        return response()->json($this->present($this->service->reject($prescription, $request->user(), $data['reason'])));
    }
}
