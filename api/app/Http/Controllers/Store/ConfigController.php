<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\StorefrontImage;
use App\Models\StorefrontVersion;
use App\Services\Storefront\StorefrontContent;
use App\Services\Storefront\StorefrontImages;
use App\Services\Storefront\StorefrontRenderer;
use App\Support\Lang;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/** Public: the published storefront config (or a draft, only with a short-lived preview token a staff member made), and the storefront pictures. */
class ConfigController extends Controller
{
    /** GET /api/store/config?preview=TOKEN - language from X-Language or the saved language. */
    public function show(Request $request, StorefrontContent $content, StorefrontRenderer $renderer): JsonResponse
    {
        $lang = Lang::normalize(app()->getLocale());
        $token = (string) $request->query('preview', '');
        if ($token !== '') {
            $id = Cache::get('storefront-preview:'.$token);
            $draft = $id ? StorefrontVersion::where('status', 'draft')->find($id) : null;
            abort_unless($draft, 404, 'This preview link has expired.');

            return response()->json($renderer->render($draft, $lang), 200, ['Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex']);
        }

        // Short public cache: medicine rows follow stock and the safety rule, so the config is never kept for long. Publishing also tells the storefront to refresh at once.
        return response()->json($renderer->render($content->published(), $lang), 200, ['Cache-Control' => 'public, max-age=10']);
    }

    /** GET /api/store/storefront-images/{token}/{width} */
    public function image(string $token, int $width, StorefrontImages $images): Response
    {
        $img = StorefrontImage::where('token', $token)->first();
        abort_unless($img && in_array($width, array_map('intval', (array) $img->widths), true), 404);
        $path = $images->path($token, $width);
        abort_unless(Storage::disk('local')->exists($path), 404);

        return response(Storage::disk('local')->get($path), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'public, max-age=31536000, immutable', 'X-Content-Type-Options' => 'nosniff']);
    }
}
