<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\MedicineImage;
use App\Services\MedicineImages;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

/**
 * GET /api/store/medicine-images/{token}/{width} - a medicine photo, public. The address holds only a random token and one of the widths that
 * were made; the files are on the private disk and nothing else there can be reached this way.
 */
class MedicineImageController extends Controller
{
    public function show(string $token, int $width, MedicineImages $images): Response
    {
        abort_unless(preg_match('/^[a-z0-9]{32}$/', $token) === 1, 404);
        $row = MedicineImage::where('token', $token)->first();
        abort_unless($row && in_array($width, array_map('intval', (array) $row->widths), true), 404);
        $path = $images->fileFor($token, $width);
        abort_unless(Storage::disk('local')->exists($path), 404);

        // the token changes when the photo is replaced, so the address never needs to expire
        return response(Storage::disk('local')->get($path), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'public, max-age=31536000, immutable']);
    }
}
