<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\MedicineImage;
use App\Services\MedicineImages;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

/**
 * GET /api/store/medicine-images/{token}/{width}/{format?} - a picture of a medicine, public. The address holds only a random token, one of the
 * widths that were made and optionally webp or avif; only APPROVED pictures are served. The files are on the private disk and nothing else there
 * can be reached this way.
 */
class MedicineImageController extends Controller
{
    public function show(string $token, int $width, MedicineImages $images, string $format = 'jpg'): Response
    {
        abort_unless(preg_match('/^[a-z0-9]{32}$/', $token) === 1, 404);
        $row = MedicineImage::query()->approved()->where('token', $token)->first();
        abort_unless($row && in_array($width, array_map('intval', (array) $row->widths), true) && in_array($format, (array) ($row->formats ?: ['jpg']), true), 404);
        $path = $images->fileFor($token, $width, $format);
        abort_unless(Storage::disk('local')->exists($path), 404);

        // the token changes when the photo is replaced, so the address never needs to expire
        return response(Storage::disk('local')->get($path), 200, ['Content-Type' => MedicineImages::MIME[$format], 'Cache-Control' => 'public, max-age=31536000, immutable', 'X-Content-Type-Options' => 'nosniff']);
    }
}
