<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Services\ShopIdentity;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

/** GET /api/store/branding/{logo|favicon} - the shop's logo / favicon, public (they are on every page). Files live on the private disk; only these two are served. */
class BrandingController extends Controller
{
    public function show(string $kind, ShopIdentity $identity): Response
    {
        abort_unless(in_array($kind, ['logo', 'favicon'], true), 404);
        $path = $identity->imagePath($kind);
        abort_unless($path, 404);

        return response(Storage::disk('local')->get($path), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=86400',
            'ETag' => '"'.md5($path).'"',
        ]);
    }
}
