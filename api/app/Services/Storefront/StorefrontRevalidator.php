<?php

namespace App\Services\Storefront;

use Illuminate\Support\Facades\Http;

/**
 * Tells the storefront (a separate Next.js app) that the published config changed, so it throws away its cached copy at once. Best effort: if the
 * secret is not set or the storefront does not answer, nothing breaks, the storefront refreshes by itself within 10 seconds anyway.
 */
class StorefrontRevalidator
{
    public function ping(): bool
    {
        $secret = (string) config('store.revalidate_secret');
        if ($secret === '') {
            return false;
        }
        try {
            return Http::timeout(3)->withHeaders(['x-revalidate-secret' => $secret])->post(rtrim((string) (config('store.revalidate_url') ?: config('store.storefront_url')), '/').'/revalidate')->successful();
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }
}
