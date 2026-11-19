<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ListsResources;
use App\Http\Controllers\Controller;
use App\Models\Brand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BrandController extends Controller
{
    use ListsResources;

    public function __construct()
    {
        $this->middleware('auth:sanctum');
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Brand::class);

        return $this->listResponse(Brand::query(), $request, ['name', 'country_of_origin']);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Brand::class);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'country_of_origin' => ['nullable', 'string', 'max:255'],
        ]);

        return response()->json(Brand::create($data), 201);
    }

    public function show(Brand $brand): JsonResponse
    {
        $this->authorize('view', $brand);

        return response()->json($brand);
    }

    public function update(Request $request, Brand $brand): JsonResponse
    {
        $this->authorize('update', $brand);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'country_of_origin' => ['nullable', 'string', 'max:255'],
        ]);

        $brand->update($data);

        return response()->json($brand->fresh());
    }

    public function destroy(Brand $brand): JsonResponse
    {
        $this->authorize('delete', $brand);

        $brand->delete();

        return response()->json(['message' => __('Brand deleted successfully.')]);
    }
}
