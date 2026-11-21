<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Medicine;
use App\Models\StorefrontImage;
use App\Services\MedicineImages;
use App\Services\Store\StoreCatalogue;
use App\Services\Storefront\BrandImages;
use App\Services\Storefront\StorefrontContent;
use App\Services\Storefront\StorefrontImages;
use App\Services\Storefront\StorefrontRenderer;
use App\Services\Storefront\StorefrontRevalidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Staff side of the editable storefront. Admin and Manager edit sections, menus and pictures and publish; only an Admin changes the theme, the
 * search and sharing defaults, and may publish with warnings. Cashier, Pharmacist and Delivery cannot use any of it.
 */
class StorefrontController extends Controller
{
    public function __construct(private StorefrontContent $content, private StorefrontImages $images, private StorefrontRenderer $renderer)
    {
        $this->middleware('auth:sanctum');
    }

    private function allow(Request $request): void
    {
        abort_unless($request->user()->hasAnyRole(['Admin', 'Manager']), 403, __('You do not have permission to do that.'));
    }

    /** GET /api/storefront/draft - the draft with warnings, and whether it differs from what is live. */
    public function draft(Request $request): JsonResponse
    {
        $this->allow($request);

        return response()->json($this->content->adminView($this->content->draft()) + ['has_changes' => $this->content->hasChanges(), 'live_is_sample' => $this->content->isSample()]);
    }

    /** PUT /api/storefront/draft {sections?, menus?, theme?, seo?} */
    public function save(Request $request): JsonResponse
    {
        $this->allow($request);
        $data = $request->validate(['sections' => ['sometimes', 'array'], 'menus' => ['sometimes', 'array'], 'theme' => ['sometimes', 'array'], 'seo' => ['sometimes', 'array']]);

        return response()->json($this->content->saveDraft($data, $request->user()));
    }

    /** POST /api/storefront/publish {confirm_warnings?, note?} */
    public function publish(Request $request): JsonResponse
    {
        $this->allow($request);
        $data = $request->validate(['confirm_warnings' => ['sometimes', 'boolean'], 'note' => ['sometimes', 'nullable', 'string', 'max:200']]);
        $res = $this->content->publish($request->user(), (bool) ($data['confirm_warnings'] ?? false), $data['note'] ?? null);

        if ($res['published'] === null) {
            return response()->json(['message' => 'There are warnings to look at before publishing. An Admin can publish anyway.', 'warnings' => $res['warnings']], 422);
        }

        app(StorefrontRevalidator::class)->ping();

        return response()->json($res);
    }

    /** GET /api/storefront/versions - the live version and the earlier ones. */
    public function versions(Request $request): JsonResponse
    {
        $this->allow($request);

        return response()->json($this->content->versions());
    }

    /** POST /api/storefront/versions/{id}/restore - copies that version into the draft; the live storefront does not change until it is published. */
    public function restore(Request $request, int $id): JsonResponse
    {
        $this->allow($request);

        return response()->json($this->content->restore($id, $request->user()));
    }

    /** POST /api/storefront/draft/discard - start again from the live version. */
    public function discard(Request $request): JsonResponse
    {
        $this->allow($request);

        return response()->json($this->content->discardDraft($request->user()));
    }

    /** POST /api/storefront/preview - a link that shows the storefront with the draft, valid for 30 minutes, for whoever has it. Returns the token. */
    public function preview(Request $request): JsonResponse
    {
        $this->allow($request);
        $draft = $this->content->draft();
        $token = Str::lower(Str::random(40));
        Cache::put('storefront-preview:'.$token, $draft->id, now()->addMinutes(30));

        return response()->json(['token' => $token, 'expires_in_minutes' => 30, 'url' => rtrim((string) config('store.storefront_url'), '/').'/preview?token='.$token]);
    }

    /** POST /api/storefront/images - multipart file + alt_en (required) + alt_bn. */
    public function uploadImage(Request $request): JsonResponse
    {
        $this->allow($request);
        $request->validate(['file' => MedicineImages::fileRules(), 'alt_en' => ['required', 'string', 'max:200'], 'alt_bn' => ['nullable', 'string', 'max:200']]);

        return response()->json($this->images->adminData($this->images->store($request->file('file'), (string) $request->input('alt_en'), (string) $request->input('alt_bn', ''), $request->user())), 201);
    }

    /** PUT /api/storefront/images/{token} - change the alt text. */
    public function imageAlt(Request $request, string $token): JsonResponse
    {
        $this->allow($request);
        $data = $request->validate(['alt_en' => ['required', 'string', 'max:200'], 'alt_bn' => ['nullable', 'string', 'max:200']]);
        $img = StorefrontImage::where('token', $token)->firstOrFail();

        return response()->json($this->images->adminData($this->images->updateAlt($img, $data['alt_en'], $data['alt_bn'] ?? '', $request->user())));
    }

    /** GET /api/storefront/brand-images - the owner's brand picture library and animations, for the image picker in the editor. */
    public function brandImages(Request $request): JsonResponse
    {
        $this->allow($request);
        $b = app(BrandImages::class);

        return response()->json(['images' => $b->library(), 'animations' => $b->animations()]);
    }

    /** GET /api/storefront/images/{token} - alt text and size, for the editor. */
    public function image(Request $request, string $token): JsonResponse
    {
        $this->allow($request);

        return response()->json($this->images->adminData(StorefrontImage::where('token', $token)->firstOrFail()));
    }

    /**
     * GET /api/storefront/medicines?q= - the medicines a section may show (the safety rule): for the picker in the editor.
     * With ids=1,2,3 it names those medicines instead and says which of them are no longer allowed (they are taken out at publish).
     */
    public function medicines(Request $request): JsonResponse
    {
        $this->allow($request);
        $catalogue = app(StoreCatalogue::class);
        $row = fn ($m, bool $allowed) => ['id' => $m->id, 'name' => $m->name, 'strength' => $m->strength, 'generic_name' => $m->generic?->name, 'dosage_form' => $m->dosage_form, 'allowed' => $allowed];

        if ($request->filled('ids')) {
            $ids = array_slice(array_values(array_filter(array_map('intval', explode(',', (string) $request->query('ids'))))), 0, 24);
            $allowed = $catalogue->sectionAllowedIds($ids);

            return response()->json(Medicine::with('generic:id,name')->whereIn('id', $ids)->get()->map(fn ($m) => $row($m, in_array($m->id, $allowed, true)))->all());
        }
        $page = $catalogue->paginate(['search' => trim((string) $request->query('q', ''))], 12);

        return response()->json(collect($page->items())->map(fn ($p) => ['id' => $p['id'], 'name' => $p['name'], 'strength' => $p['strength'], 'generic_name' => $p['generic_name'], 'dosage_form' => $p['dosage_form'], 'allowed' => true])->all());
    }
}
