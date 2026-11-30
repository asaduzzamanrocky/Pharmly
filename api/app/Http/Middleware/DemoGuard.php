<?php

namespace App\Http\Middleware;

use App\Support\Demo;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Demo mode request guards (does nothing unless DEMO_MODE=true):
 *  - a phone number is accepted only in the fake demo range (App\Support\Demo::PHONE_PATTERN), so nobody types a real person's number;
 *  - prescription uploads are disabled (a prescription is real personal data);
 *  - the catalogue / image imports from files are disabled (the demo shows only the demo seeder's catalogue).
 */
class DemoGuard
{
    private const BLOCKED = [
        'api/store/orders/*/prescriptions' => 'Prescription upload is switched off in the demo (a prescription is real personal data).',
        'api/medicine-imports' => 'Importing a catalogue is switched off in the demo: it shows only the demo catalogue.',
        'api/medicine-imports/*' => 'Importing a catalogue is switched off in the demo: it shows only the demo catalogue.',
        'api/medicine-images/bulk/*' => 'Bulk photo import is switched off in the demo.',
        'api/medicine-images/zip/*' => 'Bulk photo import is switched off in the demo.',
        'api/medicine-images/fetch' => 'Fetching pictures is switched off in the demo (it calls an outside service).',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! Demo::enabled() || $request->isMethodSafe()) {
            return $next($request);
        }

        foreach (self::BLOCKED as $pattern => $message) {
            if ($request->is($pattern)) {
                return response()->json(['message' => $message, 'demo' => true], 403);
            }
        }
        foreach (array_keys($request->allFiles()) as $key) {
            if (stripos((string) $key, 'prescription') !== false) {
                return response()->json(['message' => self::BLOCKED['api/store/orders/*/prescriptions'], 'demo' => true], 403);
            }
        }

        $errors = [];
        $this->scan($request->all(), '', $errors);
        if ($errors) {
            return response()->json(['message' => 'Demo: please use a fake phone number such as 01700000123. Real phone numbers are not accepted.', 'errors' => $errors, 'demo' => true], 422);
        }

        return $next($request);
    }

    /** @param  array<string,list<string>>  $errors */
    private function scan(mixed $value, string $path, array &$errors): void
    {
        if (is_array($value)) {
            foreach ($value as $k => $v) {
                $this->scan($v, $path === '' ? (string) $k : $path.'.'.$k, $errors);
            }

            return;
        }
        $key = strtolower((string) preg_replace('/^.*\./', '', $path));
        if (! is_string($value) || ! preg_match('/(phone|mobile|whatsapp)$/', $key) || trim($value) === '') {
            return;
        }
        // Only things that look like a number are judged here; anything else is left to the normal validation.
        if (Demo::digits($value) !== null && ! Demo::isDemoPhone($value)) {
            $errors[$path] = ['Use a fake demo number such as 01700000123.'];
        }
    }
}
