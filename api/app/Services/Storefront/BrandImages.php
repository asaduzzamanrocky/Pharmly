<?php

namespace App\Services\Storefront;

/**
 * The owner's brand picture library: stock photos optimised by `node tools/media/optimise.mjs` into storefront/public/images/brand (AVIF and WebP at three
 * widths). The script also writes api/resources/brand-images.json (this class reads it) and brand-animations.json (Lottie files in
 * storefront/public/animations). A section refers to one as "brand:<slug>" like it refers to an uploaded picture by token, so the admin can pick or
 * replace it in the storefront editor. The files themselves are served by the storefront; the originals are never in git.
 */
class BrandImages
{
    public const PREFIX = 'brand:';

    /** @return array<string,array<string,mixed>> */
    public function all(): array
    {
        static $cache = null;

        return $cache ??= is_file(resource_path('brand-images.json')) ? (array) json_decode((string) file_get_contents(resource_path('brand-images.json')), true) : [];
    }

    /** @return list<string> */
    public function animations(): array
    {
        $f = resource_path('brand-animations.json');

        return is_file($f) ? array_values((array) json_decode((string) file_get_contents($f), true)) : [];
    }

    public static function isRef(?string $v): bool
    {
        return is_string($v) && str_starts_with($v, self::PREFIX);
    }

    public function has(string $ref): bool
    {
        return self::isRef($ref) && isset($this->all()[substr($ref, strlen(self::PREFIX))]);
    }

    /** What the storefront needs to draw the picture: responsive WebP and AVIF sources, the real size, a tiny blur placeholder and alt text in the visitor's language. @return array<string,mixed>|null */
    public function present(string $ref, string $lang): ?array
    {
        $m = $this->all()[substr($ref, strlen(self::PREFIX))] ?? null;
        if (! $m) {
            return null;
        }
        $srcset = fn (string $fmt) => implode(', ', array_map(fn ($w, $url) => "$url {$w}w", array_keys($m['files'][$fmt]), $m['files'][$fmt]));
        $mid = $m['files']['webp'][1280] ?? end($m['files']['webp']);
        $alt = $lang === 'bn' && trim((string) ($m['alt_bn'] ?? '')) !== '' ? $m['alt_bn'] : $m['alt_en'];

        return ['src' => $mid, 'srcset' => $srcset('webp'), 'avif_srcset' => $srcset('avif'), 'width' => (int) $m['width'], 'height' => (int) $m['height'], 'alt' => $alt, 'blur' => $m['blur'] ?? null];
    }

    /** For the admin picker. @return list<array<string,mixed>> */
    public function library(): array
    {
        return array_values(array_map(fn ($m) => ['ref' => self::PREFIX.$m['slug'], 'slug' => $m['slug'], 'alt_en' => $m['alt_en'], 'alt_bn' => $m['alt_bn'] ?? '', 'use' => $m['use'] ?? '', 'width' => $m['width'], 'height' => $m['height'], 'preview' => $m['files']['webp'][640] ?? reset($m['files']['webp'])], $this->all()));
    }
}
