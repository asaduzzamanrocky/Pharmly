<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ContentPage;
use App\Services\ContentPages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Staff side of the content pages. Admin and Manager edit; only an Admin marks a page as reviewed. */
class ContentPageController extends Controller
{
    public function __construct(private ContentPages $pages)
    {
        $this->middleware('auth:sanctum');
    }

    private function allow(Request $request, bool $adminOnly = false): void
    {
        abort_unless($request->user()->hasAnyRole($adminOnly ? ['Admin'] : ['Admin', 'Manager']), 403, __('You do not have permission to do that.'));
    }

    /** GET /api/content-pages */
    public function index(Request $request): JsonResponse
    {
        $this->allow($request);

        return response()->json(ContentPage::query()->with(['editor:id,name', 'reviewer:id,name'])->orderBy('id')->get()->map(fn ($p) => [
            'slug' => $p->slug, 'title_en' => $p->title_en, 'status' => $p->status(), 'edited_at' => $p->edited_at?->toIso8601String(), 'edited_by' => $p->editor?->name,
            'reviewed_at' => $p->reviewed_at?->toIso8601String(), 'reviewed_by' => $p->reviewer?->name,
        ])->all());
    }

    /** GET /api/content-pages/{slug} */
    public function show(Request $request, string $slug): JsonResponse
    {
        $this->allow($request);

        return response()->json($this->pages->adminView(ContentPage::where('slug', $slug)->with(['editor:id,name', 'reviewer:id,name'])->firstOrFail()));
    }

    /** PUT /api/content-pages/{slug} - English and Bangla title, description and text. The text is cleaned (paragraph, heading, bold, italic, list, link). */
    public function update(Request $request, string $slug): JsonResponse
    {
        $this->allow($request);
        $data = $request->validate([
            'title_en' => ['sometimes', 'required', 'string', 'max:160'],
            'title_bn' => ['sometimes', 'nullable', 'string', 'max:160'],
            'description_en' => ['sometimes', 'nullable', 'string', 'max:300'],
            'description_bn' => ['sometimes', 'nullable', 'string', 'max:300'],
            'body_en' => ['sometimes', 'required', 'string', 'max:40000'],
            'body_bn' => ['sometimes', 'nullable', 'string', 'max:40000'],
        ]);
        $page = ContentPage::where('slug', $slug)->firstOrFail();

        return response()->json($this->pages->adminView($this->pages->update($page, $data, $request->user())->load(['editor:id,name', 'reviewer:id,name'])));
    }

    /** POST /api/content-pages/{slug}/review - Admin only. */
    public function review(Request $request, string $slug): JsonResponse
    {
        $this->allow($request, adminOnly: true);
        $page = ContentPage::where('slug', $slug)->firstOrFail();

        return response()->json($this->pages->adminView($this->pages->review($page, $request->user())->load(['editor:id,name', 'reviewer:id,name'])));
    }
}
