<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\AuditLogger;
use App\Services\BusinessSettings;
use App\Services\ShopIdentity;
use App\Support\BdPhone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Admin only, every change audited (who, old value, new value). */
class ShopIdentityController extends Controller
{
    /** social key => hosts that link may point at */
    private const SOCIAL = [
        'social_facebook' => ['facebook.com', 'fb.com', 'fb.me'],
        'social_instagram' => ['instagram.com'],
        'social_youtube' => ['youtube.com', 'youtu.be'],
        'social_tiktok' => ['tiktok.com'],
    ];

    /** Longest side in pixels after resizing. */
    private const LIMITS = ['logo' => [600, 300], 'favicon' => [128, 128]];

    public function __construct(private BusinessSettings $settings, private ShopIdentity $identity)
    {
        $this->middleware('auth:sanctum');
    }

    /** GET /api/settings/identity - the identity fields, hours and image addresses (Admin). */
    public function show(): JsonResponse
    {
        $this->authorize('update', Setting::class);

        return response()->json($this->payload());
    }

    /** PUT /api/settings/identity */
    public function update(Request $request): JsonResponse
    {
        $this->authorize('update', Setting::class);

        $httpsUrl = fn (array $hosts = []) => function (string $attr, mixed $value, \Closure $fail) use ($hosts) {
            $parts = parse_url((string) $value);
            $host = strtolower((string) ($parts['host'] ?? ''));
            if (($parts['scheme'] ?? '') !== 'https' || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
                $fail('Enter a full link that starts with https://');

                return;
            }
            if ($hosts && ! collect($hosts)->contains(fn ($h) => $host === $h || str_ends_with($host, '.'.$h))) {
                $fail('This link must point to '.implode(' or ', $hosts).'.');
            }
        };
        $phone = fn (bool $mobileOnly) => function (string $attr, mixed $value, \Closure $fail) use ($mobileOnly) {
            if (BdPhone::normalize((string) $value, $mobileOnly) === null) {
                $fail($mobileOnly ? 'Enter a Bangladesh mobile number, for example 01712345678.' : 'Enter a Bangladesh mobile number (01712345678) or a landline with its area code (02 9876543).');
            }
        };

        $rules = [
            'shop_name' => ['required', 'string', 'min:2', 'max:120'],
            'shop_name_bn' => ['nullable', 'string', 'max:120'],
            'shop_phone' => ['nullable', 'string', 'max:30', $phone(false)],
            'whatsapp' => ['nullable', 'string', 'max:30', $phone(true)],
            'shop_email' => ['nullable', 'email:rfc', 'max:120', 'regex:/@[^@\s]+\.[^@\s]+$/'],   // a dot in the domain: a@b is not an address a customer can write to
            'shop_address' => ['nullable', 'string', 'max:255'],
            'map_url' => ['nullable', 'string', 'max:500', $httpsUrl()],
            'licence_no' => ['nullable', 'string', 'max:60'],
            'bin' => ['nullable', 'string', 'max:20', 'regex:/^[0-9][0-9\-]{7,19}$/'],
            'opening_hours' => ['nullable', 'array'],
        ];
        foreach (self::SOCIAL as $key => $hosts) {
            $rules[$key] = ['nullable', 'string', 'max:300', $httpsUrl($hosts)];
        }
        $data = $request->validate($rules, ['bin.regex' => 'The BIN must be digits (and a dash), for example 000123456-0101.']);

        // opening hours: every day closed, 24h, or open and close times with close after open
        if (array_key_exists('opening_hours', $data)) {
            $errors = [];
            foreach (ShopIdentity::DAYS as $d) {
                $row = $data['opening_hours'][$d] ?? ['mode' => 'closed'];
                $mode = $row['mode'] ?? null;
                if (! in_array($mode, ['closed', '24h', 'hours'], true)) {
                    $errors["opening_hours.$d"] = 'Choose closed, 24 hours, or opening hours.';
                } elseif ($mode === 'hours') {
                    $ok = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) ($row['open'] ?? '')) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) ($row['close'] ?? ''));
                    if (! $ok) {
                        $errors["opening_hours.$d"] = 'Enter the opening and closing time as HH:MM.';
                    } elseif ($row['close'] <= $row['open']) {
                        $errors["opening_hours.$d"] = 'Closing time must be after opening time (for a night shop use 24 hours).';
                    }
                }
            }
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }
            $data['opening_hours'] = json_encode(ShopIdentity::cleanHours($data['opening_hours']), JSON_UNESCAPED_SLASHES);
        }

        // stored in the national form so the same number is never saved two ways
        foreach (['shop_phone' => false, 'whatsapp' => true] as $key => $mobileOnly) {
            if (array_key_exists($key, $data)) {
                $data[$key] = $data[$key] === null || $data[$key] === '' ? '' : BdPhone::normalize($data[$key], $mobileOnly);
            }
        }
        foreach ($data as $k => $v) {
            if ($v === null) {
                $data[$k] = '';
            }
        }

        $this->saveAudited($request, $data);

        return response()->json($this->payload());
    }

    /** POST /api/settings/identity/{kind} (kind: logo | favicon) - multipart `file`. */
    public function upload(Request $request, string $kind): JsonResponse
    {
        $this->authorize('update', Setting::class);
        abort_unless(isset(self::LIMITS[$kind]), 404);

        $request->validate(['file' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'mimetypes:image/png,image/jpeg,image/webp', 'max:2048']]);
        $bytes = $this->reencode($request->file('file'), ...self::LIMITS[$kind]);

        $old = $this->identity->imagePath($kind);
        $path = 'branding/'.$kind.'-'.Str::random(40).'.png';
        Storage::disk('local')->put($path, $bytes);
        try {
            $this->saveAudited($request, [$kind.'_path' => $path]);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }
        if ($old) {
            Storage::disk('local')->delete($old);
        }

        return response()->json($this->payload(), 201);
    }

    /** DELETE /api/settings/identity/{kind} */
    public function destroy(Request $request, string $kind): JsonResponse
    {
        $this->authorize('update', Setting::class);
        abort_unless(isset(self::LIMITS[$kind]), 404);

        $old = $this->identity->imagePath($kind);
        $this->saveAudited($request, [$kind.'_path' => '']);
        if ($old) {
            Storage::disk('local')->delete($old);
        }

        return response()->json($this->payload());
    }

    /**
     * The image is decoded and drawn again as a PNG no larger than the limit: that proves it is a picture (not a script with a picture name),
     * removes any metadata, and gives every logo the same safe format.
     */
    private function reencode(UploadedFile $file, int $maxW, int $maxH): string
    {
        $raw = (string) file_get_contents($file->getRealPath());
        $info = @getimagesizefromstring($raw);
        if (! $info || ! in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true) || $info[0] < 16 || $info[1] < 16 || $info[0] > 6000 || $info[1] > 6000) {
            throw ValidationException::withMessages(['file' => 'This is not a usable picture (PNG, JPEG or WebP, 16 to 6000 pixels).']);
        }
        $src = @imagecreatefromstring($raw);
        if (! $src) {
            throw ValidationException::withMessages(['file' => 'The picture could not be read.']);
        }
        $scale = min(1, $maxW / $info[0], $maxH / $info[1]);
        $w = max(1, (int) round($info[0] * $scale));
        $h = max(1, (int) round($info[1] * $scale));
        $dst = imagecreatetruecolor($w, $h);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $w, $h, $info[0], $info[1]);
        ob_start();
        imagepng($dst);
        $png = (string) ob_get_clean();
        imagedestroy($src);
        imagedestroy($dst);

        return $png;
    }

    /** @return array<string,mixed> */
    private function payload(): array
    {
        $s = $this->settings->all();

        return [
            'shop_name' => $s['shop_name'], 'shop_name_bn' => $s['shop_name_bn'], 'shop_phone' => $s['shop_phone'], 'whatsapp' => $s['whatsapp'],
            'shop_email' => $s['shop_email'], 'shop_address' => $s['shop_address'], 'map_url' => $s['map_url'], 'licence_no' => $s['licence_no'], 'bin' => $s['bin'],
            'social_facebook' => $s['social_facebook'], 'social_instagram' => $s['social_instagram'], 'social_youtube' => $s['social_youtube'], 'social_tiktok' => $s['social_tiktok'],
            'opening_hours' => $this->identity->hours(),
            'logo_url' => $this->identity->public()['logo_url'], 'favicon_url' => $this->identity->public()['favicon_url'],
            'missing' => $this->identity->missing(),
        ];
    }

    /** Saves and writes the audit entry together: if the entry cannot be written, nothing changes. @param array<string,mixed> $data */
    private function saveAudited(Request $request, array $data): void
    {
        DB::transaction(function () use ($data, $request) {
            $before = $this->settings->all();
            $after = $this->settings->update($data);
            $changes = AuditLogger::changes($before, array_intersect_key($after, $data));
            if ($changes) {
                $row = app(AuditLogger::class)->record('settings.changed', $request->user(), null, 'Shop identity changed: '.implode(', ', array_keys($changes)), ['changes' => $changes]);
                if ($row === null) {
                    throw new \RuntimeException('The audit log could not be written, so the shop identity was not changed.');
                }
            }
        });
    }
}
