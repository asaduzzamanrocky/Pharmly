<?php

namespace App\Services;

use App\Models\Medicine;
use App\Models\MedicineImage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Photos of medicines. A picture is checked by its CONTENT (never its name), decoded and drawn again as several JPEG widths (this removes any
 * hidden data and any camera metadata), and kept on the private disk under random names. Visitors get it through a public address that holds
 * only the random token and the width.
 */
class MedicineImages
{
    /** Widths that are made (never larger than the original). The storefront picks one with srcset. */
    public const WIDTHS = [160, 320, 640];

    public const MAX_KB = 5120;

    public const MIN_SIDE = 100;

    public const MAX_SIDE = 8000;

    public const DIR = 'medicine-images';

    public const TMP = 'medicine-images/tmp';

    public function __construct(private AuditLogger $audit) {}

    /**
     * Checks a picture and makes its variants in memory. $sizes / $minSide: the storefront banners use wider variants (see StorefrontImages).
     *
     * @return array{variants:array<int,string>,width:int,height:int}
     */
    public function process(string $bytes, ?array $sizes = null, int $minSide = self::MIN_SIDE): array
    {
        $sizes ??= self::WIDTHS;
        $info = @getimagesizefromstring($bytes);
        if (! $info || ! in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) {
            throw ValidationException::withMessages(['file' => 'This is not a picture (PNG, JPEG or WebP).']);
        }
        [$w, $h] = $info;
        if ($w < $minSide || $h < $minSide || $w > self::MAX_SIDE || $h > self::MAX_SIDE) {
            throw ValidationException::withMessages(['file' => 'The picture must be between '.$minSide.' and '.self::MAX_SIDE.' pixels on each side.']);
        }
        $src = @imagecreatefromstring($bytes);
        if (! $src) {
            throw ValidationException::withMessages(['file' => 'The picture could not be read.']);
        }

        // widths no larger than the picture itself; always at least one
        $widths = array_values(array_filter($sizes, fn ($x) => $x <= $w)) ?: [$w];
        if ($w < max($sizes) && ! in_array($w, $widths, true) && $w > min($widths)) {
            $widths[] = $w;
        }
        sort($widths);

        $variants = [];
        foreach ($widths as $width) {
            $height = max(1, (int) round($h * $width / $w));
            $dst = imagecreatetruecolor($width, $height);
            imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));       // transparent parts become white: medicine photos are on white
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $width, $height, $w, $h);
            ob_start();
            imagejpeg($dst, null, 84);
            $variants[$width] = (string) ob_get_clean();
            imagedestroy($dst);
        }
        imagedestroy($src);
        $top = max($widths);

        return ['variants' => $variants, 'width' => $top, 'height' => max(1, (int) round($h * $top / $w))];
    }

    public function fileFor(string $token, int $width): string
    {
        return self::DIR.'/'.$token.'-'.$width.'.jpg';
    }

    /**
     * Saves (or replaces) the photo of a medicine.
     *
     * @param  array{variants:array<int,string>,width:int,height:int}  $processed
     */
    public function attach(Medicine $m, array $processed, ?User $by, ?string $altEn = null, ?string $altBn = null, string $via = 'upload', bool $audit = true): MedicineImage
    {
        $old = MedicineImage::where('medicine_id', $m->id)->first();
        $token = Str::lower(Str::random(32));
        $disk = Storage::disk('local');
        foreach ($processed['variants'] as $width => $bytes) {
            $disk->put($this->fileFor($token, $width), $bytes);
        }

        try {
            $row = DB::transaction(function () use ($m, $processed, $by, $altEn, $altBn, $token, $old, $via, $audit) {
                $row = MedicineImage::updateOrCreate(['medicine_id' => $m->id], [
                    'token' => $token, 'widths' => array_keys($processed['variants']), 'width' => $processed['width'], 'height' => $processed['height'],
                    'alt_en' => $altEn ?? ($old->alt_en ?? ''), 'alt_bn' => $altBn ?? ($old->alt_bn ?? ''), 'uploaded_by' => $by?->id,
                ]);
                $audit && $this->audit->record('medicine_image.'.($old ? 'replaced' : 'added'), $by, null, "Photo of medicine #{$m->id} ".($old ? 'replaced' : 'added')." ($via)", ['medicine_id' => $m->id]);

                return $row;
            });
        } catch (\Throwable $e) {
            foreach (array_keys($processed['variants']) as $width) {
                $disk->delete($this->fileFor($token, $width));
            }
            throw $e;
        }
        if ($old) {
            $this->deleteFiles($old);
        }

        return $row;
    }

    public function remove(Medicine $m, ?User $by): bool
    {
        $row = MedicineImage::where('medicine_id', $m->id)->first();
        if (! $row) {
            return false;
        }
        DB::transaction(function () use ($row, $m, $by) {
            $row->delete();
            $this->audit->record('medicine_image.removed', $by, null, "Photo of medicine #{$m->id} removed", ['medicine_id' => $m->id]);
        });
        $this->deleteFiles($row);

        return true;
    }

    private function deleteFiles(MedicineImage $row): void
    {
        foreach ((array) $row->widths as $width) {
            Storage::disk('local')->delete($this->fileFor($row->token, (int) $width));
        }
    }

    /** What the storefront needs to draw the photo: a srcset, the size of the largest variant, and alt text in the visitor's language. @return array<string,mixed>|null */
    public function publicData(Medicine $m, string $lang = 'en'): ?array
    {
        $row = $m->relationLoaded('image') ? $m->image : MedicineImage::where('medicine_id', $m->id)->first();
        if (! $row) {
            return null;
        }
        $widths = array_map('intval', (array) $row->widths);
        $url = fn (int $w) => '/api/store/medicine-images/'.$row->token.'/'.$w;
        $alt = $lang === 'bn' && trim($row->alt_bn) !== '' ? $row->alt_bn : (trim($row->alt_en) !== '' ? $row->alt_en : trim($m->name.' '.$m->strength));

        return [
            'src' => $url(max($widths)),
            'srcset' => implode(', ', array_map(fn ($w) => $url($w).' '.$w.'w', $widths)),
            'width' => (int) $row->width,
            'height' => (int) $row->height,
            'alt' => $alt,
        ];
    }

    /** @return array<string,mixed> for the admin */
    public function adminData(Medicine $m): ?array
    {
        $row = MedicineImage::where('medicine_id', $m->id)->first();
        if (! $row) {
            return null;
        }
        $w = (array) $row->widths;

        return ['url' => '/api/store/medicine-images/'.$row->token.'/'.($w[min(1, count($w) - 1)] ?? $w[0]), 'width' => $row->width, 'height' => $row->height, 'alt_en' => $row->alt_en, 'alt_bn' => $row->alt_bn, 'widths' => $w];
    }

    // ---------------------------------------------------------------- upload checks shared by the single and the bulk upload

    /** The rules every uploaded picture passes before it is looked at. */
    public static function fileRules(): array
    {
        return ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'mimetypes:image/png,image/jpeg,image/webp', 'max:'.self::MAX_KB];
    }

    public function bytes(UploadedFile $file): string
    {
        return (string) file_get_contents($file->getRealPath());
    }
}
