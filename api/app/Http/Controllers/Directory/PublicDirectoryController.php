<?php

namespace App\Http\Controllers\Directory;

use App\Http\Controllers\Controller;
use App\Services\ControlledList;
use App\Services\Directory\DirectorySettings;
use App\Services\Directory\MedicineDirectory;
use App\Support\Lang;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/public/directory/*: the read-only public Medicine directory (docs/api.md). Nothing here writes, orders or requests. While the directory is
 * switched off every route except /config answers 404, so the storefront can show "not available". Responses are cacheable for a minute.
 */
class PublicDirectoryController extends Controller
{
    public function __construct(private MedicineDirectory $directory, private DirectorySettings $settings, private ControlledList $controlled) {}

    private function lang(Request $r): string
    {
        return Lang::normalize($r->query('lang', app()->getLocale()));
    }

    private function ok(mixed $data): JsonResponse
    {
        return response()->json($data)->header('Cache-Control', 'public, max-age=60, stale-while-revalidate=300');
    }

    private function guard(): ?JsonResponse
    {
        return $this->settings->enabled() ? null : response()->json(['message' => 'The medicine directory is not available.'], 404);
    }

    /** GET /api/public/directory/config */
    public function config(Request $request): JsonResponse
    {
        $on = $this->settings->enabled();

        return $this->ok([
            'enabled' => $on,
            'indexable' => $on && $this->settings->verified(),
            // Whether the Request page may be offered for a medicine that is not in stock (the existing catalogue-review gate; the directory takes no request itself).
            'requests_allowed' => ! $this->controlled->gateActive(),
        ] + ($on ? $this->settings->forVisitor($this->lang($request)) : []));
    }

    /** GET /api/public/directory/home */
    public function home(): JsonResponse
    {
        return $this->guard() ?? $this->ok($this->directory->home());
    }

    /** GET /api/public/directory/medicines?letter=&q=&form=&generic_id=&brand_id=&page= */
    public function index(Request $request): JsonResponse
    {
        if ($off = $this->guard()) {
            return $off;
        }
        $data = $request->validate([
            'letter' => ['nullable', 'string', 'max:5', 'regex:/^([A-Za-z#]|other)?$/i'],
            'q' => ['nullable', 'string', 'max:80'],
            'form' => ['nullable', 'string', 'max:60'],
            'generic_id' => ['nullable', 'integer', 'min:1'],
            'brand_id' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:48'],
            'page' => ['nullable', 'integer', 'min:1', 'max:2000'],
        ]);

        return $this->ok($this->directory->list($data));
    }

    /** GET /api/public/directory/suggest?q= */
    public function suggest(Request $request): JsonResponse
    {
        if ($off = $this->guard()) {
            return $off;
        }
        $data = $request->validate(['q' => ['nullable', 'string', 'max:80']]);

        return $this->ok($this->directory->suggest($data['q'] ?? ''));
    }

    /** GET /api/public/directory/forms */
    public function forms(): JsonResponse
    {
        return $this->guard() ?? $this->ok($this->directory->forms());
    }

    /** GET /api/public/directory/lookup/{brands|generics}?q= */
    public function lookup(Request $request, string $type): JsonResponse
    {
        if ($off = $this->guard()) {
            return $off;
        }
        $data = $request->validate(['q' => ['nullable', 'string', 'max:60']]);

        return $this->ok($this->directory->lookup($type, $data['q'] ?? ''));
    }

    /** GET /api/public/directory/medicines/{id} - 404 for anything not visible (controlled, held by the gate, inactive, unknown). */
    public function medicine(Request $request, int $id): JsonResponse
    {
        if ($off = $this->guard()) {
            return $off;
        }
        $m = $this->directory->medicine($id, $this->lang($request));
        abort_unless($m, 404, 'Medicine not found.');

        return $this->ok($m);
    }

    /** GET /api/public/directory/generics/{id} */
    public function generic(Request $request, int $id): JsonResponse
    {
        if ($off = $this->guard()) {
            return $off;
        }
        $g = $this->directory->generic($id, $this->lang($request));
        abort_unless($g, 404, 'Generic not found.');

        return $this->ok($g);
    }

    /** GET /api/public/directory/sitemap - how many sitemap files exist (0 until the directory is on AND verified). */
    public function sitemap(): JsonResponse
    {
        return $this->ok($this->directory->sitemapInfo() + ['per_file' => MedicineDirectory::SITEMAP_CHUNK]);
    }

    /** GET /api/public/directory/sitemap/{n} */
    public function sitemapChunk(int $n): JsonResponse
    {
        $paths = $this->directory->sitemapChunk($n);
        abort_if($paths === [], 404);     // not verified yet, or a chunk number past the end

        return $this->ok(['paths' => $paths]);
    }
}
