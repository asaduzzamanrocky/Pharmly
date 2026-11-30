<?php

namespace App\Services\Storefront;

use App\Models\Batch;
use App\Models\Category;
use App\Models\ContentPage;
use App\Models\Medicine;
use App\Models\StorefrontImage;
use App\Models\StorefrontVersion;
use App\Services\ControlledList;
use App\Services\Directory\DirectorySettings;
use App\Services\Images\ImageSettings;
use App\Services\Store\StoreCatalogue;
use App\Support\Lang;
use App\Support\SafeHtml;

/**
 * Turns a storefront version into what the storefront draws, in one language. Text falls back to English when the Bangla is empty. Medicines are
 * looked up (and the safety rule applied) every time, never copied into the config, so a medicine that became controlled disappears at once.
 */
class StorefrontRenderer
{
    public function __construct(private StorefrontContent $content, private StoreCatalogue $catalogue, private ControlledList $controlled, private Theme $theme) {}

    /** @return array<string,mixed> */
    public function render(StorefrontVersion $v, string $lang): array
    {
        $lang = Lang::normalize($lang);
        $v->loadMissing(['sections', 'menuItems']);
        $pick = fn (array $a, string $k) => $lang === 'bn' && trim((string) ($a["{$k}_bn"] ?? '')) !== '' ? $a["{$k}_bn"] : ($a["{$k}_en"] ?? '');

        $sections = [];
        foreach ($v->sections as $s) {
            if (! $s->enabled) {
                continue;
            }
            $one = $this->section($s->type, $s->settings ?? [], $lang, $pick);
            if ($one !== null) {
                $sections[] = ['id' => $s->id, 'type' => $s->type] + $one;
            }
        }
        $seo = $v->seo ?: [];

        return [
            'version' => ['id' => $v->id, 'status' => $v->status, 'sample' => (bool) $v->is_sample, 'published_at' => $v->published_at?->toIso8601String()],
            'theme' => $this->themeOut($v->theme ?: []),
            'seo' => [
                'title' => $pick($seo, 'default_title'),
                'description' => $pick($seo, 'default_description'),
                'share_image' => $this->image($seo['share_image'] ?? null, $lang),
            ],
            'menus' => ['header' => $this->menu($v, 'header', $lang), 'footer' => $this->menu($v, 'footer', $lang)],
            'sections' => $sections,
            // the Admin's replacement placeholder pictures (by dosage-form kind); a kind that is not here uses the project's own drawing
            'placeholders' => (object) array_filter(array_map(fn ($ref) => $this->image($ref, $lang), app(ImageSettings::class)->placeholders())),
        ];
    }

    /** @param array<string,mixed> $t @return array<string,mixed> */
    private function themeOut(array $t): array
    {
        $t = array_merge(Theme::DEFAULTS, $t);
        // Never trust stored values blindly: a colour that fails the contrast rule falls back to the default.
        $brand = $this->theme->hex($t['brand_color']);
        if ($brand === null || $this->theme->contrast($brand, '#ffffff') < Theme::AA) {
            $brand = Theme::DEFAULTS['brand_color'];
        }
        $accent = $this->theme->hex($t['accent_color']);
        if ($accent === null || $this->theme->contrast($accent, $brand) < Theme::AA) {
            $accent = Theme::DEFAULTS['accent_color'];
            if ($this->theme->contrast($accent, $brand) < Theme::AA) {
                $accent = '#ffffff';
            }
        }

        return ['brand_color' => $brand, 'accent_color' => $accent, 'button_style' => in_array($t['button_style'], Theme::STYLES, true) ? $t['button_style'] : 'rounded', 'font_scale' => max(Theme::MIN_SCALE, min(Theme::MAX_SCALE, (float) $t['font_scale'])), 'animation' => ($t['animation'] === 'none' || in_array($t['animation'], app(BrandImages::class)->animations(), true)) ? $t['animation'] : 'none'];
    }

    /** @return list<array<string,mixed>> */
    private function menu(StorefrontVersion $v, string $loc, string $lang): array
    {
        // A link to a content page (/about ...) with no Bangla label of its own uses that page's Bangla title when the page has one.
        $pageTitles = $lang === 'bn' ? ContentPage::query()->get(['slug', 'title_bn'])->filter(fn ($p) => trim((string) $p->title_bn) !== '')->pluck('title_bn', 'slug')->all() : [];
        $label = function ($m) use ($lang, $pageTitles) {
            if ($lang !== 'bn') {
                return $m['label_en'];
            }
            if (trim($m['label_bn']) !== '') {
                return $m['label_bn'];
            }

            return $pageTitles[ltrim($m['url'], '/')] ?? $m['label_en'];
        };

        // A link into the Medicine directory is shown only while the directory is switched on (otherwise it would lead to a "not available" page).
        $directoryOn = app(DirectorySettings::class)->enabled();
        $visible = fn (array $m) => $directoryOn || ! preg_match('#^/directory(/|$)#', (string) $m['url']);
        $tree = array_values(array_filter($this->content->menuTree($v, $loc), $visible));

        return array_map(fn ($m) => ['label' => $label($m), 'url' => $m['url'], 'children' => array_map(fn ($c) => ['label' => $label($c), 'url' => $c['url']], array_values(array_filter($m['children'], $visible)))], $tree);
    }

    /** @param array<string,mixed> $s */
    private function section(string $type, array $s, string $lang, callable $pick): ?array
    {
        switch ($type) {
            case 'hero':
                return ['slides' => array_map(fn ($sl) => ['title' => $pick($sl, 'title'), 'subtext' => $pick($sl, 'subtext'), 'button' => $pick($sl, 'button'), 'link' => $sl['link'] ?? null, 'image' => $this->image($sl['image'] ?? null, $lang)], $s['slides'] ?? [])];
            case 'announcement':
                $today = Batch::today();
                if ((! empty($s['start_date']) && $today < $s['start_date']) || (! empty($s['end_date']) && $today > $s['end_date'])) {
                    return null;
                }

                return ['text' => $pick($s, 'text'), 'link' => $s['link'] ?? null];
            case 'trust_strip':
                return ['items' => array_map(fn ($i) => ['icon' => $i['icon'], 'title' => $pick($i, 'title'), 'text' => $pick($i, 'text')], $s['items'] ?? [])];
            case 'category_tiles':
                $tiles = [];
                foreach ($s['tiles'] ?? [] as $t) {
                    $cat = Category::find($t['category_id']);
                    if ($cat) {
                        $tiles[] = ['category_id' => $cat->id, 'name' => $cat->name, 'image' => $this->image($t['image'] ?? null, $lang)];
                    }
                }

                return $tiles ? ['title' => $pick($s, 'title'), 'tiles' => $tiles] : null;
            case 'medicine_row':
                $products = $this->catalogue->sectionMedicines((string) ($s['source'] ?? ''), $s, (int) ($s['limit'] ?? 8));

                return $products ? ['title' => $pick($s, 'title'), 'source' => $s['source'], 'products' => $products] : null;
            case 'request_banner':
                return ['title' => $pick($s, 'title'), 'text' => $pick($s, 'text'), 'button' => $pick($s, 'button'), 'link' => '/request'];
            case 'delivery_strip':
                return ['text' => $pick($s, 'text'), 'link' => '/delivery-information'];
            case 'text_block':
                $usedBn = $lang === 'bn' && trim(strip_tags((string) ($s['body_bn'] ?? ''))) !== '';

                // cleaned again on output, in case a row was written some other way
                return ['title' => $pick($s, 'title'), 'body' => SafeHtml::clean((string) ($usedBn ? $s['body_bn'] : ($s['body_en'] ?? '')), 8000)];
            case 'contact_hours':
                return ['title' => $pick($s, 'title')];
            case 'promo_banner':
                return ['title' => $pick($s, 'title'), 'text' => $pick($s, 'text'), 'button' => $pick($s, 'button'), 'link' => $s['link'] ?? null, 'image' => $this->image($s['image'] ?? null, $lang), 'align' => $s['align'] ?? 'left'];
            case 'callouts':
                return ['items' => array_map(fn ($i) => ['icon' => $i['icon'], 'title' => $pick($i, 'title'), 'text' => $pick($i, 'text'), 'button' => $pick($i, 'button'), 'link' => $i['link'] ?? null], $s['items'] ?? [])];
            case 'form_tiles':
                return ['title' => $pick($s, 'title'), 'tiles' => array_map(fn ($t) => ['form' => $t['form'], 'label' => $pick($t, 'label'), 'image' => $this->image($t['image'] ?? null, $lang)], $s['tiles'] ?? [])];
            case 'faq_list':
                return ['title' => $pick($s, 'title'), 'items' => array_map(function ($i) use ($lang, $pick) {
                    $usedBn = $lang === 'bn' && trim(strip_tags((string) ($i['a_bn'] ?? ''))) !== '';

                    return ['question' => $pick($i, 'q'), 'answer' => SafeHtml::clean((string) ($usedBn ? $i['a_bn'] : ($i['a_en'] ?? '')), 4000)];
                }, $s['items'] ?? [])];
        }

        return null;
    }

    /** @return array<string,mixed>|null the picture as the storefront draws it (srcset, size, alt text) */
    public function image(?string $token, string $lang): ?array
    {
        if (! $token) {
            return null;
        }
        if (BrandImages::isRef($token)) {
            return app(BrandImages::class)->present($token, $lang);
        }
        $img = StorefrontImage::where('token', $token)->first();
        if (! $img) {
            return null;                          // the storefront draws its clear placeholder
        }
        $widths = array_map('intval', (array) $img->widths);
        $url = fn (int $w) => '/api/store/storefront-images/'.$img->token.'/'.$w;
        $alt = $lang === 'bn' && trim($img->alt_bn) !== '' ? $img->alt_bn : $img->alt_en;

        return ['src' => $url(max($widths)), 'srcset' => implode(', ', array_map(fn ($w) => $url($w).' '.$w.'w', $widths)), 'width' => (int) $img->width, 'height' => (int) $img->height, 'alt' => $alt];
    }
}
