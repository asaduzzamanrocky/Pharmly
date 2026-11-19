<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ControlledGeneric;
use App\Services\ControlledList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The Admin-managed list of controlled generics. Admin only; every change is audited.
 * It is never pre-filled from memory: the owner loads it from an official source.
 */
class ControlledGenericController extends Controller
{
    public function __construct(private ControlledList $list)
    {
        $this->middleware('auth:sanctum');
    }

    private function admin(Request $request): void
    {
        abort_unless($request->user()->hasRole('Admin'), 403, 'Only an Admin manages the controlled list.');
    }

    private function present(ControlledGeneric $e): array
    {
        $e->loadMissing(['drugClass:id,name', 'addedBy:id,name']);

        return [
            'id' => $e->id,
            'name' => $e->name,
            'drug_class' => $e->drugClass ? ['id' => $e->drugClass->id, 'name' => $e->drugClass->name] : null,
            'in_catalogue' => $e->generic_id !== null,
            'source' => $e->source,
            'is_official' => $e->is_official,
            'added_by' => $e->addedBy?->name ?? 'system',
            'created_at' => $e->created_at?->toIso8601String(),
        ];
    }

    /** GET /api/controlled-generics?search= */
    public function index(Request $request): JsonResponse
    {
        $this->admin($request);
        $data = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);

        $q = ControlledGeneric::query()->with(['drugClass:id,name', 'addedBy:id,name'])
            ->when(trim($data['search'] ?? ''), fn ($q, $s) => $q->where('name', 'like', '%'.str_replace(['%', '_', '\\'], '', $s).'%'));
        $page = $q->orderBy('name')->paginate((int) ($data['per_page'] ?? 25))->withQueryString();
        $page->getCollection()->transform(fn (ControlledGeneric $e) => $this->present($e));

        return response()->json($page);
    }

    /** GET /api/controlled-generics/status - used by the warning banners. */
    public function status(Request $request): JsonResponse
    {
        $this->admin($request);

        return response()->json($this->list->status());
    }

    /** POST /api/controlled-generics {name, drug_class_id?, source?} - add one by hand (not an official source). */
    public function store(Request $request): JsonResponse
    {
        $this->admin($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'drug_class_id' => ['nullable', 'integer', 'exists:drug_classes,id'],
            'source' => ['nullable', 'string', 'max:255'],
        ]);

        $e = $this->list->add($data['name'], $data['drug_class_id'] ?? null, $data['source'] ?? 'Added by hand', false, $request->user());

        return response()->json($this->present($e), 201);
    }

    public function destroy(Request $request, ControlledGeneric $controlledGeneric): JsonResponse
    {
        $this->admin($request);
        $this->list->remove($controlledGeneric, $request->user());

        return response()->json(['removed' => true]);
    }

    /**
     * POST /api/controlled-generics/import (multipart) file (CSV), source_label, official (0/1), preview (0/1).
     * Preview changes nothing. Marking an import official needs a source label.
     */
    public function import(Request $request): JsonResponse
    {
        $this->admin($request);
        $data = $request->validate([
            'file' => ['required', 'file', 'max:2048', 'mimes:csv,txt'],
            'source_label' => ['nullable', 'string', 'max:200'],
            'official' => ['nullable', 'boolean'],
            'preview' => ['nullable', 'boolean'],
        ]);

        return response()->json($this->list->import(
            $request->file('file')->getRealPath(), (string) ($data['source_label'] ?? ''), $request->boolean('official'), $request->boolean('preview'), $request->user(),
        ));
    }
}
