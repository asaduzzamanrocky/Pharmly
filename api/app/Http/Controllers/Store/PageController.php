<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\ContentPage;
use App\Services\ContentPages;
use App\Support\Lang;
use Illuminate\Http\JsonResponse;

/** Public content pages for the storefront: footer links, and one page with its title, description and cleaned text in the visitor's language. */
class PageController extends Controller
{
    public function __construct(private ContentPages $pages) {}

    /** GET /api/store/pages */
    public function index(): JsonResponse
    {
        $lang = Lang::normalize(app()->getLocale());

        return response()->json(ContentPage::query()->orderBy('id')->get()->map(fn ($p) => ['slug' => $p->slug, 'title' => $lang === 'bn' && trim($p->title_bn) !== '' ? $p->title_bn : $p->title_en, 'indexable' => $p->reviewed_at !== null])->all());
    }

    /** GET /api/store/pages/{slug} */
    public function show(string $slug): JsonResponse
    {
        $page = ContentPage::where('slug', $slug)->firstOrFail();

        return response()->json($this->pages->publicView($page, Lang::normalize(app()->getLocale())), 200, ['Cache-Control' => 'public, max-age=60']);
    }
}
