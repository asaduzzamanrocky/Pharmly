<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Prescription;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** A customer opens a prescription they uploaded themselves. Nobody else's: another customer gets 403. */
class PrescriptionFileController extends Controller
{
    public function __invoke(Request $request, Prescription $prescription): StreamedResponse
    {
        abort_unless($prescription->store_account_id !== null && (int) $prescription->store_account_id === (int) $request->user()->id, 403, 'This prescription is not yours.');

        return Storage::disk('local')->response($prescription->image_path, $prescription->original_name, [
            'Content-Type' => $prescription->mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
