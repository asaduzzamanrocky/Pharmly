<?php

namespace App\Services\Storefront;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Medicine;
use App\Models\StorefrontImage;
use App\Support\SafeHtml;
use Carbon\Carbon;

/**
 * The fixed list of storefront section types and the fields each one has. Nothing here accepts raw HTML, script, iframe or style: plain text is
 * stripped of tags, rich text goes through SafeHtml, links must be http(s), tel:, mailto: or a path inside the shop, images and records are
 * referenced by id / token and checked. clean() returns the settings as they will be stored; problems are collected in $errors by field path.
 */
class SectionTypes
{
    public const TYPES = ['hero', 'announcement', 'trust_strip', 'category_tiles', 'medicine_row', 'request_banner', 'delivery_strip', 'text_block', 'contact_hours', 'faq_list', 'promo_banner', 'callouts', 'form_tiles'];

    /** The icons a trust strip item may use (drawn by the storefront; a fixed list, never an uploaded or typed icon). */
    public const ICONS = ['truck', 'shield-check', 'clock', 'phone', 'pill', 'heart-pulse', 'badge-check', 'map-pin', 'credit-card', 'headset', 'package', 'star'];

    public const SOURCES = ['manual', 'newest', 'most_requested', 'category', 'brand'];

    public const MAX_SLIDES = 5;

    public const MAX_TRUST = 4;

    public const MAX_TILES = 12;

    public const MAX_FAQ = 20;

    public const MAX_MEDICINES = 24;

    public const MAX_SECTIONS = 30;

    /** English label for the admin and for error messages. */
    public const LABELS = [
        'hero' => 'Hero banner', 'announcement' => 'Announcement bar', 'trust_strip' => 'Trust strip', 'category_tiles' => 'Category tiles', 'medicine_row' => 'Medicine row',
        'request_banner' => 'Request banner', 'delivery_strip' => 'Delivery information strip', 'text_block' => 'Text block', 'contact_hours' => 'Contact and hours', 'faq_list' => 'FAQ list',
        'promo_banner' => 'Picture banner', 'callouts' => 'Call-outs (for example upload a prescription)', 'form_tiles' => 'Dosage form tiles',
    ];

    /** @param array<string,string> $errors */
    public function clean(string $type, mixed $s, string $path, array &$errors): array
    {
        $s = is_array($s) ? $s : [];

        return match ($type) {
            'hero' => $this->hero($s, $path, $errors),
            'announcement' => $this->announcement($s, $path, $errors),
            'trust_strip' => $this->trust($s, $path, $errors),
            'category_tiles' => $this->tiles($s, $path, $errors),
            'medicine_row' => $this->row($s, $path, $errors),
            'request_banner' => $this->pair($s, $path, $errors, ['title' => [120, true], 'text' => [240, false], 'button' => [40, true]]),
            'delivery_strip' => $this->pair($s, $path, $errors, ['text' => [240, true]]),
            'text_block' => $this->textBlock($s, $path, $errors),
            'contact_hours' => $this->pair($s, $path, $errors, ['title' => [120, false]]),
            'faq_list' => $this->faq($s, $path, $errors),
            'promo_banner' => $this->promo($s, $path, $errors),
            'callouts' => $this->callouts($s, $path, $errors),
            'form_tiles' => $this->formTiles($s, $path, $errors),
            default => [],
        };
    }

    // ---------------------------------------------------------------- the types

    private function hero(array $s, string $p, array &$e): array
    {
        $slides = $this->list($s['slides'] ?? [], self::MAX_SLIDES, "$p.slides", $e, 1);
        $out = [];
        foreach ($slides as $i => $slide) {
            $sp = "$p.slides.$i";
            $row = $this->pair($slide, $sp, $e, ['title' => [120, true], 'subtext' => [240, false], 'button' => [40, false]]);
            $row['image'] = $this->image($slide['image'] ?? null, "$sp.image", $e);
            $row['link'] = $this->link($slide['link'] ?? null, "$sp.link", $e, required: trim((string) ($row['button_en'] ?? '')) !== '');
            $out[] = $row;
        }

        return ['slides' => $out];
    }

    private function announcement(array $s, string $p, array &$e): array
    {
        $out = $this->pair($s, $p, $e, ['text' => [200, true]]);
        $out['link'] = $this->link($s['link'] ?? null, "$p.link", $e);
        $out['start_date'] = $this->date($s['start_date'] ?? null, "$p.start_date", $e);
        $out['end_date'] = $this->date($s['end_date'] ?? null, "$p.end_date", $e);
        if ($out['start_date'] && $out['end_date'] && $out['end_date'] < $out['start_date']) {
            $e["$p.end_date"] = 'The end date cannot be before the start date.';
        }

        return $out;
    }

    private function trust(array $s, string $p, array &$e): array
    {
        $items = $this->list($s['items'] ?? [], self::MAX_TRUST, "$p.items", $e, 1);
        $out = [];
        foreach ($items as $i => $item) {
            $row = $this->pair($item, "$p.items.$i", $e, ['title' => [60, true], 'text' => [140, false]]);
            $icon = (string) ($item['icon'] ?? '');
            if (! in_array($icon, self::ICONS, true)) {
                $e["$p.items.$i.icon"] = 'Choose an icon from the list.';
            }
            $row['icon'] = $icon;
            $out[] = $row;
        }

        return ['items' => $out];
    }

    private function tiles(array $s, string $p, array &$e): array
    {
        $tiles = $this->list($s['tiles'] ?? [], self::MAX_TILES, "$p.tiles", $e, 1);
        $out = [];
        $seen = [];
        foreach ($tiles as $i => $tile) {
            $id = $this->id($tile['category_id'] ?? null);
            if ($id === null || ! Category::whereKey($id)->exists()) {
                $e["$p.tiles.$i.category_id"] = 'Choose a category.';
            } elseif (isset($seen[$id])) {
                $e["$p.tiles.$i.category_id"] = 'This category is already in the list.';
            }
            $seen[$id ?? 0] = true;
            $out[] = ['category_id' => $id, 'image' => $this->image($tile['image'] ?? null, "$p.tiles.$i.image", $e)];
        }
        $title = $this->pair($s, $p, $e, ['title' => [120, false]]);

        return $title + ['tiles' => $out];
    }

    private function row(array $s, string $p, array &$e): array
    {
        $out = $this->pair($s, $p, $e, ['title' => [120, true]]);
        $source = (string) ($s['source'] ?? '');
        if (! in_array($source, self::SOURCES, true)) {
            $e["$p.source"] = 'Choose where the medicines come from.';
        }
        $limit = (int) ($s['limit'] ?? 8);
        if ($limit < 1 || $limit > self::MAX_MEDICINES) {
            $e["$p.limit"] = 'The limit must be between 1 and '.self::MAX_MEDICINES.'.';
            $limit = 8;
        }
        $out += ['source' => $source, 'limit' => $limit, 'medicine_ids' => [], 'category_id' => null, 'brand_id' => null];

        if ($source === 'manual') {
            $ids = array_values(array_unique(array_filter(array_map(fn ($v) => $this->id($v), (array) ($s['medicine_ids'] ?? [])))));
            if (count($ids) < 1) {
                $e["$p.medicine_ids"] = 'Pick at least one medicine.';
            } elseif (count($ids) > self::MAX_MEDICINES) {
                $e["$p.medicine_ids"] = 'Pick at most '.self::MAX_MEDICINES.' medicines.';
                $ids = array_slice($ids, 0, self::MAX_MEDICINES);
            } elseif (Medicine::whereIn('id', $ids)->count() !== count($ids)) {
                $e["$p.medicine_ids"] = 'One of the medicines does not exist.';
            }
            $out['medicine_ids'] = $ids;
        } elseif ($source === 'category') {
            $id = $this->id($s['category_id'] ?? null);
            if ($id === null || ! Category::whereKey($id)->exists()) {
                $e["$p.category_id"] = 'Choose a category.';
            }
            $out['category_id'] = $id;
        } elseif ($source === 'brand') {
            $id = $this->id($s['brand_id'] ?? null);
            if ($id === null || ! Brand::whereKey($id)->exists()) {
                $e["$p.brand_id"] = 'Choose a brand.';
            }
            $out['brand_id'] = $id;
        }

        return $out;
    }

    private function textBlock(array $s, string $p, array &$e): array
    {
        $out = $this->pair($s, $p, $e, ['title' => [120, false]]);
        foreach (['en' => true, 'bn' => false] as $lang => $required) {
            $html = SafeHtml::clean((string) ($s["body_$lang"] ?? ''), 8000);
            if ($required && trim(strip_tags($html)) === '') {
                $e["$p.body_$lang"] = 'Write the text.';
            }
            $out["body_$lang"] = $html;
        }

        return $out;
    }

    /** A picture with a headline, a text and a button: for category banners, delivery, about and pickup. The picture is an upload or one from the brand library. */
    private function promo(array $s, string $p, array &$e): array
    {
        $out = $this->pair($s, $p, $e, ['title' => [120, true], 'text' => [240, false], 'button' => [40, false]]);
        $out['link'] = $this->link($s['link'] ?? null, "$p.link", $e, required: trim((string) ($out['button_en'] ?? '')) !== '');
        $out['image'] = $this->image($s['image'] ?? null, "$p.image", $e);
        $out['align'] = in_array($s['align'] ?? 'left', ['left', 'right'], true) ? ($s['align'] ?? 'left') : 'left';

        return $out;
    }

    /** One to three cards with an icon, a text and a button (for example "Upload a prescription", "Request a medicine"). */
    private function callouts(array $s, string $p, array &$e): array
    {
        $items = $this->list($s['items'] ?? [], 3, "$p.items", $e, 1);
        $out = [];
        foreach ($items as $i => $item) {
            $row = $this->pair($item, "$p.items.$i", $e, ['title' => [80, true], 'text' => [200, false], 'button' => [40, true]]);
            $icon = (string) ($item['icon'] ?? '');
            if (! in_array($icon, self::ICONS, true)) {
                $e["$p.items.$i.icon"] = 'Choose an icon from the list.';
            }
            $row['icon'] = $icon;
            $row['link'] = $this->link($item['link'] ?? null, "$p.items.$i.link", $e, required: true);
            $out[] = $row;
        }

        return ['items' => $out];
    }

    /** Tiles for dosage forms (tablet, capsule, syrup ...): each opens the medicine list filtered by that form. */
    private function formTiles(array $s, string $p, array &$e): array
    {
        $tiles = $this->list($s['tiles'] ?? [], 12, "$p.tiles", $e, 1);
        $out = [];
        $seen = [];
        foreach ($tiles as $i => $tile) {
            $row = $this->pair($tile, "$p.tiles.$i", $e, ['label' => [40, true]]);
            $form = $this->text($tile['form'] ?? '', 60, true, "$p.tiles.$i.form", $e);
            if (isset($seen[mb_strtolower($form)])) {
                $e["$p.tiles.$i.form"] = 'This dosage form is already in the list.';
            }
            $seen[mb_strtolower($form)] = true;
            $out[] = $row + ['form' => $form, 'image' => $this->image($tile['image'] ?? null, "$p.tiles.$i.image", $e)];
        }

        return $this->pair($s, $p, $e, ['title' => [120, false]]) + ['tiles' => $out];
    }

    private function faq(array $s, string $p, array &$e): array
    {
        $items = $this->list($s['items'] ?? [], self::MAX_FAQ, "$p.items", $e, 1);
        $out = [];
        foreach ($items as $i => $item) {
            $row = $this->pair($item, "$p.items.$i", $e, ['q' => [200, true]]);
            foreach (['en' => true, 'bn' => false] as $lang => $required) {
                $html = SafeHtml::clean((string) ($item["a_$lang"] ?? ''), 4000);
                if ($required && trim(strip_tags($html)) === '') {
                    $e["$p.items.$i.a_$lang"] = 'Write the answer.';
                }
                $row["a_$lang"] = $html;
            }
            $out[] = $row;
        }

        return $this->pair($s, $p, $e, ['title' => [120, false]]) + ['items' => $out];
    }

    // ---------------------------------------------------------------- field helpers

    /**
     * English and Bangla plain-text fields: for each name "x" => [max, englishRequired], keeps x_en and x_bn.
     *
     * @param  array<string,array{0:int,1:bool}>  $fields
     * @return array<string,string>
     */
    public function pair(array $s, string $p, array &$e, array $fields): array
    {
        $out = [];
        foreach ($fields as $name => [$max, $required]) {
            foreach (['en', 'bn'] as $lang) {
                $key = "{$name}_$lang";
                $out[$key] = $this->text($s[$key] ?? '', $max, $lang === 'en' && $required, "$p.$key", $e);
            }
        }

        return $out;
    }

    public function text(mixed $v, int $max, bool $required, string $path, array &$e): string
    {
        $v = is_scalar($v) ? (string) $v : '';
        $v = trim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', strip_tags($v)));
        if ($required && $v === '') {
            $e[$path] = 'This is required.';
        }
        if (mb_strlen($v) > $max) {
            $e[$path] = "Use at most $max characters.";
            $v = mb_substr($v, 0, $max);
        }

        return $v;
    }

    public function link(mixed $v, string $path, array &$e, bool $required = false): ?string
    {
        $raw = trim(is_scalar($v) ? (string) $v : '');
        if ($raw === '') {
            if ($required) {
                $e[$path] = 'A button needs a link.';
            }

            return null;
        }
        $clean = SafeHtml::link($raw, internal: true);
        if ($clean === null) {
            $e[$path] = 'Use a link that starts with https://, tel:, mailto: or a shop path such as /products.';
        }

        return $clean;
    }

    private function date(mixed $v, string $path, array &$e): ?string
    {
        $v = trim(is_scalar($v) ? (string) $v : '');
        if ($v === '') {
            return null;
        }
        try {
            $d = Carbon::createFromFormat('!Y-m-d', $v);
            if ($d && $d->format('Y-m-d') === $v) {
                return $v;
            }
        } catch (\Throwable) {
        }
        $e[$path] = 'Use a date like 2026-01-31.';

        return null;
    }

    /** An uploaded picture is referenced by its token; it must exist. */
    private function image(mixed $v, string $path, array &$e): ?string
    {
        $v = trim(is_scalar($v) ? (string) $v : '');
        if ($v === '') {
            return null;
        }
        if (BrandImages::isRef($v)) {
            if (! app(BrandImages::class)->has($v)) {
                $e[$path] = 'This picture is not in the brand library.';

                return null;
            }

            return $v;
        }
        if (! preg_match('/^[a-z0-9]{32}$/', $v) || ! StorefrontImage::where('token', $v)->exists()) {
            $e[$path] = 'This picture was not found. Upload it again.';

            return null;
        }

        return $v;
    }

    /** @return list<array> */
    private function list(mixed $v, int $max, string $path, array &$e, int $min = 0): array
    {
        if (! is_array($v) || ! array_is_list($v)) {
            $v = [];
        }
        if (count($v) < $min) {
            $e[$path] = 'Add at least '.$min.'.';
        }
        if (count($v) > $max) {
            $e[$path] = "Use at most $max.";
            $v = array_slice($v, 0, $max);
        }

        return array_map(fn ($x) => is_array($x) ? $x : [], $v);
    }

    private function id(mixed $v): ?int
    {
        return is_numeric($v) && (int) $v > 0 ? (int) $v : null;
    }
}
