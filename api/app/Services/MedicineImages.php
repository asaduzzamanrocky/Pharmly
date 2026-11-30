<?php

namespace App\Services;

use App\Models\Generic;
use App\Models\Medicine;
use App\Models\MedicineImage;
use App\Models\User;
use App\Services\Images\DosageForm;
use App\Services\Images\LicencePolicy;
use App\Services\Images\PerceptualHash;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pictures of medicines. A picture is checked by its CONTENT (never its name), decoded and drawn again at several widths as JPEG, WebP and
 * AVIF (this removes any hidden data and camera metadata). The file as received is kept privately. Visitors get only APPROVED pictures,
 * through an address that holds just a random token, a width and a format.
 *
 * Staff uploads (one medicine chosen by a person) are approved at once. Fetched and ZIP-imported pictures arrive PENDING and are shown only
 * after an Admin or a Pharmacist approves the match.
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

    public const MIME = ['jpg' => 'image/jpeg', 'webp' => 'image/webp', 'avif' => 'image/avif'];

    private const EXT = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'];

    public function __construct(private AuditLogger $audit) {}

    /**
     * Checks a picture and makes its variants in memory. $sizes / $minSide: the storefront banners use wider variants (see StorefrontImages).
     * $modern also makes WebP and AVIF copies (for medicine pictures).
     *
     * @return array{variants:array<int,string>,width:int,height:int,modern:array<string,array<int,string>>}
     */
    public function process(string $bytes, ?array $sizes = null, int $minSide = self::MIN_SIDE, bool $modern = false): array
    {
        $sizes ??= self::WIDTHS;
        $info = @getimagesizefromstring($bytes);
        if (! $info || ! isset(self::EXT[$info[2]])) {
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
        $extra = [];
        foreach ($widths as $width) {
            $height = max(1, (int) round($h * $width / $w));
            $dst = imagecreatetruecolor($width, $height);
            imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));       // transparent parts become white: medicine photos are on white
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $width, $height, $w, $h);
            ob_start();
            imagejpeg($dst, null, 84);
            $variants[$width] = (string) ob_get_clean();
            if ($modern && function_exists('imagewebp')) {
                ob_start();
                imagewebp($dst, null, 80);
                $extra['webp'][$width] = (string) ob_get_clean();
            }
            if ($modern && function_exists('imageavif')) {
                ob_start();
                $ok = @imageavif($dst, null, 55, 8);
                $avif = (string) ob_get_clean();
                if ($ok && $avif !== '') {
                    $extra['avif'][$width] = $avif;
                }
            }
            imagedestroy($dst);
        }
        imagedestroy($src);
        $top = max($widths);

        // a format is only offered when every width of it was made
        $extra = array_filter($extra, fn ($set) => count($set) === count($variants));

        return ['variants' => $variants, 'width' => $top, 'height' => max(1, (int) round($h * $top / $w)), 'modern' => $extra];
    }

    public function fileFor(string $token, int $width, string $format = 'jpg'): string
    {
        return self::DIR.'/'.$token.'-'.$width.'.'.$format;
    }

    /**
     * Writes the public variants (and the private original) under a new random token.
     *
     * @return array<string,mixed> the columns that describe the files
     */
    private function write(array $processed, ?string $original): array
    {
        $token = Str::lower(Str::random(32));
        $disk = Storage::disk('local');
        foreach ($processed['variants'] as $width => $bytes) {
            $disk->put($this->fileFor($token, $width), $bytes);
        }
        $formats = ['jpg'];
        foreach ($processed['modern'] ?? [] as $format => $set) {
            foreach ($set as $width => $bytes) {
                $disk->put($this->fileFor($token, $width, $format), $bytes);
            }
            $formats[] = $format;
        }
        $originalPath = null;
        $hash = PerceptualHash::of($processed['variants'][max(array_keys($processed['variants']))]);
        if ($original !== null) {
            $info = @getimagesizefromstring($original);
            $originalPath = self::DIR.'/originals/'.$token.'.'.(self::EXT[$info[2] ?? 0] ?? 'bin');
            $disk->put($originalPath, $original);
        }

        return [
            'token' => $token, 'widths' => array_keys($processed['variants']), 'width' => $processed['width'], 'height' => $processed['height'],
            'formats' => $formats, 'original_path' => $originalPath, 'perceptual_hash' => $hash,
        ];
    }

    private function discard(array $columns): void
    {
        $this->deleteFiles(new MedicineImage($columns));
    }

    /**
     * Saves (or replaces) the photo a staff member chose for one medicine. It is approved at once (a person picked the medicine).
     *
     * @param  array{variants:array<int,string>,width:int,height:int}  $processed
     */
    public function attach(Medicine $m, array $processed, ?User $by, ?string $altEn = null, ?string $altBn = null, string $via = 'upload', bool $audit = true, array $provenance = [], ?string $original = null): MedicineImage
    {
        $old = $this->approvedFor($m);
        $files = $this->write($processed, $original);

        try {
            $row = DB::transaction(function () use ($m, $by, $altEn, $altBn, $files, $old, $via, $audit, $provenance) {
                $row = MedicineImage::create($files + $provenance + [
                    'medicine_id' => $m->id, 'status' => MedicineImage::APPROVED, 'source' => 'own_photo', 'retrieved_at' => now(),
                    'alt_en' => $altEn ?? ($old->alt_en ?? ''), 'alt_bn' => $altBn ?? ($old->alt_bn ?? ''), 'uploaded_by' => $by?->id,
                    'approved_by' => $by?->id, 'approved_at' => now(),
                ]);
                $old?->delete();
                $audit && $this->audit->record('medicine_image.'.($old ? 'replaced' : 'added'), $by, null, "Photo of medicine #{$m->id} ".($old ? 'replaced' : 'added')." ($via)", ['medicine_id' => $m->id, 'source' => $row->source]);

                return $row;
            });
        } catch (\Throwable $e) {
            $this->discard($files);
            throw $e;
        }
        if ($old) {
            $this->deleteFiles($old);
        }

        return $row;
    }

    /**
     * Saves a PENDING picture (fetched or imported). It is not public until someone approves it.
     *
     * @param  array<string,mixed>  $attributes  medicine_id or generic_id, source and provenance
     */
    public function addCandidate(array $attributes, array $processed, ?string $original = null): MedicineImage
    {
        $files = $this->write($processed, $original);
        try {
            return MedicineImage::create($files + $attributes + ['status' => MedicineImage::PENDING, 'alt_en' => '', 'alt_bn' => '', 'retrieved_at' => now()]);
        } catch (\Throwable $e) {
            $this->discard($files);
            throw $e;
        }
    }

    /**
     * Confirms the match: the picture becomes public. A generic illustration also needs the kind of dosage form it may illustrate. A picture
     * approved before for the same target is set aside (rejected, "replaced"), and remembered so that undoing a batch can bring it back.
     */
    public function approve(MedicineImage $image, User $by, ?string $form = null, ?string $strength = null, bool $audit = true): MedicineImage
    {
        if (! app(LicencePolicy::class)->stillAllowed($image->licence_code)) {
            throw ValidationException::withMessages(['image' => "Its licence ({$image->licence_code}) is not on the allowlist now. Switch it on, or reject the picture."]);
        }
        if (LicencePolicy::needsAttribution($image->licence_code) && trim((string) $image->attribution_text) === '') {
            throw ValidationException::withMessages(['image' => 'This licence needs an attribution line and none is stored. Reject the picture.']);
        }
        if (! $image->medicine_id) {
            if (! $image->generic_id) {
                throw ValidationException::withMessages(['image' => 'Match the picture to a medicine or a generic first.']);
            }
            $form = $form ?: $image->match_form;
            if (! in_array($form, DosageForm::KINDS, true) || $form === 'other') {
                throw ValidationException::withMessages(['form' => 'Say which dosage form this illustration shows (tablet, capsule, syrup ...).']);
            }
        }

        return DB::transaction(function () use ($image, $by, $form, $strength, $audit) {
            $row = MedicineImage::whereKey($image->id)->lockForUpdate()->firstOrFail();
            if (! $row->medicine_id) {
                $row->match_form = $form;
                $row->match_strength = $strength !== null ? (DosageForm::strength($strength) ?: null) : $row->match_strength;
            }
            $current = MedicineImage::query()->approved()->whereKeyNot($row->id)->lockForUpdate()
                ->when($row->medicine_id, fn ($q) => $q->where('medicine_id', $row->medicine_id), fn ($q) => $q->whereNull('medicine_id')->where('generic_id', $row->generic_id)->where('match_form', $row->match_form)->where(fn ($w) => $row->match_strength ? $w->where('match_strength', $row->match_strength) : $w->whereNull('match_strength')))
                ->first();
            if ($current) {
                $current->forceFill(['status' => MedicineImage::REJECTED, 'review_note' => "replaced by #{$row->id}"])->save();
                $row->replaced_image_id = $current->id;
            }
            $row->forceFill(['status' => MedicineImage::APPROVED, 'approved_by' => $by->id, 'approved_at' => now(), 'review_note' => null])->save();
            $audit && $this->audit->record('medicine_image.approved', $by, null, "Picture #{$row->id} approved for ".($row->medicine_id ? "medicine #{$row->medicine_id}" : "generic #{$row->generic_id} ({$row->match_form})"), [
                'image_id' => $row->id, 'medicine_id' => $row->medicine_id, 'generic_id' => $row->generic_id, 'source' => $row->source, 'licence' => $row->licence_name, 'replaced_image_id' => $current?->id,
            ]);

            return $row;
        });
    }

    public function reject(MedicineImage $image, User $by, ?string $note = null): MedicineImage
    {
        return DB::transaction(function () use ($image, $by, $note) {
            $image->forceFill(['status' => MedicineImage::REJECTED, 'approved_by' => null, 'approved_at' => null, 'review_note' => $note ? mb_substr(trim($note), 0, 500) : null])->save();
            $this->audit->record('medicine_image.rejected', $by, null, "Picture #{$image->id} rejected", ['image_id' => $image->id, 'medicine_id' => $image->medicine_id, 'generic_id' => $image->generic_id, 'source' => $image->source, 'note' => $image->review_note]);

            return $image;
        });
    }

    /** Moves a picture to another medicine, or to a generic as an illustration. It becomes pending again: the new match must be approved. */
    public function rematch(MedicineImage $image, ?Medicine $medicine, ?Generic $generic, User $by, ?string $form = null, ?string $strength = null): MedicineImage
    {
        if (($medicine === null) === ($generic === null)) {
            throw ValidationException::withMessages(['medicine_id' => 'Choose either a medicine or a generic.']);
        }
        if ($medicine && $image->source === 'dailymed') {
            throw ValidationException::withMessages(['medicine_id' => 'DailyMed pictures show US products: they can only be generic illustrations, never the photo of a brand.']);
        }

        return DB::transaction(function () use ($image, $medicine, $generic, $by, $form, $strength) {
            $before = ['medicine_id' => $image->medicine_id, 'generic_id' => $image->generic_id];
            $image->forceFill([
                'medicine_id' => $medicine?->id, 'generic_id' => $medicine ? null : $generic->id,
                'match_form' => $medicine ? null : ($form ?: ($image->match_form ?: null)),
                'match_strength' => $medicine ? null : ($strength !== null ? (DosageForm::strength($strength) ?: null) : $image->match_strength),
                'status' => MedicineImage::PENDING, 'approved_by' => null, 'approved_at' => null, 'confidence' => 'manual', 'review_note' => null, 'replaced_image_id' => null,
            ])->save();
            $this->audit->record('medicine_image.rematched', $by, null, "Picture #{$image->id} re-matched", ['image_id' => $image->id, 'before' => $before, 'after' => ['medicine_id' => $image->medicine_id, 'generic_id' => $image->generic_id]]);

            return $image;
        });
    }

    /** Deletes one picture record and its files. */
    public function delete(MedicineImage $row, ?User $by, ?string $description = null, bool $audit = true): void
    {
        DB::transaction(function () use ($row, $by, $description, $audit) {
            $row->delete();
            $audit && $this->audit->record('medicine_image.removed', $by, null, $description ?? "Picture #{$row->id} removed", ['image_id' => $row->id, 'medicine_id' => $row->medicine_id, 'generic_id' => $row->generic_id, 'status' => $row->status]);
        });
        $this->deleteFiles($row);
    }

    /** Removes the public (approved) photo of a medicine. Waiting candidates are kept. */
    public function remove(Medicine $m, ?User $by): bool
    {
        $row = $this->approvedFor($m);
        if (! $row) {
            return false;
        }
        $this->delete($row, $by, "Photo of medicine #{$m->id} removed");

        return true;
    }

    /** Every picture of a medicine, used when the medicine itself is deleted. */
    public function removeAll(Medicine $m): void
    {
        foreach (MedicineImage::where('medicine_id', $m->id)->get() as $row) {
            $this->delete($row, null, "Photo of medicine #{$m->id} removed (the medicine was deleted)");
        }
    }

    public function approvedFor(Medicine $m): ?MedicineImage
    {
        return MedicineImage::query()->approved()->where('medicine_id', $m->id)->latest('approved_at')->first();
    }

    /** The approved generic illustration that fits this medicine's generic, dosage form and (when the picture names one) strength. */
    public function illustrationFor(Medicine $m): ?MedicineImage
    {
        if (! $m->generic_id) {
            return null;
        }
        $strength = DosageForm::strength($m->strength);

        return MedicineImage::query()->approved()->whereNull('medicine_id')->where('generic_id', $m->generic_id)->where('match_form', DosageForm::kind($m->dosage_form))
            ->where(fn ($w) => $w->whereNull('match_strength')->orWhere('match_strength', $strength))
            ->orderByRaw('CASE WHEN match_strength IS NULL THEN 1 ELSE 0 END')->latest('approved_at')->first();
    }

    private function deleteFiles(MedicineImage $row): void
    {
        $disk = Storage::disk('local');
        foreach ((array) $row->widths as $width) {
            foreach ((array) ($row->formats ?: ['jpg']) as $format) {
                $disk->delete($this->fileFor($row->token, (int) $width, $format));
            }
        }
        if ($row->original_path) {
            $disk->delete($row->original_path);
        }
    }

    /**
     * What the storefront needs to draw the picture of a medicine: only approved pictures. With $illustrations (product pages only, where the
     * label is shown) a medicine without its own photo gets the matching generic illustration, marked as such.
     *
     * @return array<string,mixed>|null
     */
    public function publicData(Medicine $m, string $lang = 'en', bool $illustrations = false): ?array
    {
        $row = $m->relationLoaded('image') ? $m->image : $this->approvedFor($m);
        $illustrative = false;
        if (! $row && $illustrations) {
            $row = $this->illustrationFor($m);
            $illustrative = $row !== null;
        }
        if (! $row || $row->status !== MedicineImage::APPROVED) {
            return null;
        }
        $widths = array_map('intval', (array) $row->widths);
        $url = fn (int $w, string $f = 'jpg') => '/api/store/medicine-images/'.$row->token.'/'.$w.($f === 'jpg' ? '' : '/'.$f);
        $srcset = fn (string $f) => implode(', ', array_map(fn ($w) => $url($w, $f).' '.$w.'w', $widths));
        $alt = $lang === 'bn' && trim($row->alt_bn) !== '' ? $row->alt_bn : (trim($row->alt_en) !== '' ? $row->alt_en : trim($m->name.' '.$m->strength));
        $sources = [];
        foreach (['avif', 'webp'] as $f) {
            if (in_array($f, (array) $row->formats, true)) {
                $sources[] = ['type' => self::MIME[$f], 'srcset' => $srcset($f)];
            }
        }

        $data = [
            'src' => $url(max($widths)),
            'srcset' => $srcset('jpg'),
            'width' => (int) $row->width,
            'height' => (int) $row->height,
            'alt' => $alt,
            'sources' => $sources,
        ];
        if (LicencePolicy::needsAttribution($row->licence_code)) {
            $data['attribution'] = ['text' => (string) $row->attribution_text, 'url' => $row->source_url, 'licence' => $row->licence_name, 'licence_url' => $row->licence_url];
        }
        if ($illustrative) {
            $data['illustrative'] = true;
            $data['note'] = $row->source === 'dailymed'
                ? __('Illustrative picture of a US product with the same ingredient. It is not this product.')
                : __('Illustrative picture of the same ingredient and form. Your pack may look different.');
            $data['alt'] = $data['note'];
        }

        return $data;
    }

    /** @return array<string,mixed>|null the public photo, for the staff screens */
    public function adminData(Medicine $m): ?array
    {
        $row = $this->approvedFor($m);
        if (! $row) {
            return null;
        }
        $w = (array) $row->widths;

        return ['id' => $row->id, 'url' => '/api/store/medicine-images/'.$row->token.'/'.($w[min(1, count($w) - 1)] ?? $w[0]), 'width' => $row->width, 'height' => $row->height, 'alt_en' => $row->alt_en, 'alt_bn' => $row->alt_bn, 'widths' => $w, 'source' => $row->source];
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
