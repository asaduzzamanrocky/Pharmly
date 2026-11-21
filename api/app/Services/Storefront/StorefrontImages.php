<?php

namespace App\Services\Storefront;

use App\Models\StorefrontImage;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\MedicineImages;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pictures for banners, category tiles and the share image. Same checks as the medicine photos (content not file name, 5 MB, pixel limits, redrawn
 * so hidden data is gone), wider variants, random file names on the private disk, alt text in English required and Bangla asked for.
 */
class StorefrontImages
{
    public const WIDTHS = [480, 960, 1600];

    public const MIN_SIDE = 200;

    public const DIR = 'storefront-images';

    public function __construct(private MedicineImages $images, private AuditLogger $audit) {}

    public function store(UploadedFile $file, string $altEn, string $altBn, ?User $by): StorefrontImage
    {
        $altEn = $this->alt($altEn);
        if ($altEn === '') {
            throw ValidationException::withMessages(['alt_en' => 'Describe the picture in English (alt text).']);
        }
        $processed = $this->images->process($this->images->bytes($file), self::WIDTHS, self::MIN_SIDE);
        $token = Str::lower(Str::random(32));
        $disk = Storage::disk('local');
        foreach ($processed['variants'] as $width => $bytes) {
            $disk->put($this->path($token, $width), $bytes);
        }
        $row = StorefrontImage::create(['token' => $token, 'widths' => array_keys($processed['variants']), 'width' => $processed['width'], 'height' => $processed['height'], 'alt_en' => $altEn, 'alt_bn' => $this->alt($altBn), 'uploaded_by' => $by?->id]);
        $this->audit->record('storefront.image.added', $by, null, 'Storefront picture uploaded', ['image_id' => $row->id]);

        return $row;
    }

    public function updateAlt(StorefrontImage $img, string $altEn, string $altBn, ?User $by): StorefrontImage
    {
        $altEn = $this->alt($altEn);
        if ($altEn === '') {
            throw ValidationException::withMessages(['alt_en' => 'Describe the picture in English (alt text).']);
        }
        $img->update(['alt_en' => $altEn, 'alt_bn' => $this->alt($altBn)]);
        $this->audit->record('storefront.image.alt_changed', $by, null, 'Storefront picture alt text changed', ['image_id' => $img->id]);

        return $img;
    }

    public function path(string $token, int $width): string
    {
        return self::DIR.'/'.$token.'-'.$width.'.jpg';
    }

    /** @return array<string,mixed> for the admin */
    public function adminData(StorefrontImage $img): array
    {
        $w = array_map('intval', (array) $img->widths);

        return ['token' => $img->token, 'url' => '/api/store/storefront-images/'.$img->token.'/'.($w[min(1, count($w) - 1)] ?? $w[0]), 'width' => $img->width, 'height' => $img->height, 'alt_en' => $img->alt_en, 'alt_bn' => $img->alt_bn];
    }

    private function alt(string $v): string
    {
        return mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F]/u', '', strip_tags($v))), 0, 200);
    }
}
