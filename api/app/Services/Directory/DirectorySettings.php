<?php

namespace App\Services\Directory;

use App\Models\Setting;
use App\Services\Storefront\BrandImages;

/**
 * The settings of the public Medicine directory, kept in the `settings` table (keys `directory_*`). Everything is editable by an Admin
 * (Storefront > Medicine directory); every change is audited by DirectorySettingsController. Defaults are the SAFE ones: the directory is
 * off, catalogue prices are hidden, the pages are noindex and unverified catalogue medicines are not shown.
 */
class DirectorySettings
{
    public const DISCLAIMER_EN = 'General information only. Availability and price are confirmed by the pharmacy. Not a substitute for advice from a doctor or pharmacist.';

    /** Sections an Admin can switch on or off. home: what the directory home shows; page: what a medicine page shows. */
    public const SECTIONS = ['search', 'az', 'popular_generics', 'other_brands', 'alternatives', 'description'];

    public const DEFAULTS = [
        'directory_enabled' => '0',            // 1 = the directory is public
        'directory_show_prices' => '0',        // 1 = the catalogue price (MRP) is shown; the test catalogue's licence and accuracy are unverified
        'directory_verified' => '0',           // 1 = the owner confirms the catalogue licence and accuracy: pages become indexable and enter the sitemap
        'directory_interim_info_only' => '0',  // 1 = show the unverified catalogue as information only, minus the controlled list and the interim screen
        'directory_title_en' => 'Medicine directory',
        'directory_title_bn' => '',
        'directory_intro_en' => 'Look up a medicine by name, generic or letter. This is a reference: you can order only what the shop has in stock.',
        'directory_intro_bn' => '',
        'directory_disclaimer_en' => self::DISCLAIMER_EN,
        'directory_disclaimer_bn' => '',
        'directory_hero_image' => '',          // a brand-library reference such as brand:pharmacy-shelves-white, or empty
        'directory_sections' => '',            // JSON {section: bool}; empty = all on
    ];

    /** @return array<string,string> */
    public function raw(): array
    {
        $stored = Setting::whereIn('key', array_keys(self::DEFAULTS))->pluck('value', 'key')->all();
        $out = [];
        foreach (self::DEFAULTS as $key => $default) {
            $out[$key] = (string) ($stored[$key] ?? $default);
        }

        return $out;
    }

    public function enabled(): bool
    {
        return $this->raw()['directory_enabled'] === '1';
    }

    public function showPrices(): bool
    {
        return $this->raw()['directory_show_prices'] === '1';
    }

    public function verified(): bool
    {
        return $this->raw()['directory_verified'] === '1';
    }

    public function interimInfoOnly(): bool
    {
        return $this->raw()['directory_interim_info_only'] === '1';
    }

    /** @return array<string,bool> */
    public function sections(): array
    {
        $decoded = json_decode($this->raw()['directory_sections'], true);
        $out = [];
        foreach (self::SECTIONS as $s) {
            $out[$s] = is_array($decoded) && array_key_exists($s, $decoded) ? (bool) $decoded[$s] : true;
        }

        return $out;
    }

    /** The settings for the Admin screen. @return array<string,mixed> */
    public function forAdmin(): array
    {
        $r = $this->raw();

        return [
            'enabled' => $r['directory_enabled'] === '1',
            'show_prices' => $r['directory_show_prices'] === '1',
            'verified' => $r['directory_verified'] === '1',
            'interim_info_only' => $r['directory_interim_info_only'] === '1',
            'title_en' => $r['directory_title_en'], 'title_bn' => $r['directory_title_bn'],
            'intro_en' => $r['directory_intro_en'], 'intro_bn' => $r['directory_intro_bn'],
            'disclaimer_en' => $r['directory_disclaimer_en'], 'disclaimer_bn' => $r['directory_disclaimer_bn'],
            'hero_image' => $r['directory_hero_image'] ?: null,
            'sections' => $this->sections(),
        ];
    }

    /** The texts for a visitor, in their language (English where Bangla is empty). @return array<string,mixed> */
    public function forVisitor(string $lang): array
    {
        $r = $this->raw();
        $pick = fn (string $name) => $lang === 'bn' && trim($r["directory_{$name}_bn"]) !== '' ? $r["directory_{$name}_bn"] : $r["directory_{$name}_en"];
        $disclaimer = trim($pick('disclaimer')) !== '' ? $pick('disclaimer') : self::DISCLAIMER_EN;
        $hero = $r['directory_hero_image'] !== '' ? app(BrandImages::class)->present($r['directory_hero_image'], $lang) : null;

        return [
            'title' => $pick('title'),
            'intro' => $pick('intro'),
            'disclaimer' => $disclaimer,
            'hero' => $hero,
            'sections' => $this->sections(),
            'show_prices' => $r['directory_show_prices'] === '1',
        ];
    }

    /**
     * Saves the given admin-facing keys. Returns [before, after] of the raw stored values so the caller can audit exactly what changed.
     *
     * @param  array<string,mixed>  $in  keys as in forAdmin()
     * @return array{0:array<string,string>,1:array<string,string>}
     */
    public function save(array $in): array
    {
        $before = $this->raw();
        $map = [
            'enabled' => 'directory_enabled', 'show_prices' => 'directory_show_prices', 'verified' => 'directory_verified', 'interim_info_only' => 'directory_interim_info_only',
            'title_en' => 'directory_title_en', 'title_bn' => 'directory_title_bn', 'intro_en' => 'directory_intro_en', 'intro_bn' => 'directory_intro_bn',
            'disclaimer_en' => 'directory_disclaimer_en', 'disclaimer_bn' => 'directory_disclaimer_bn', 'hero_image' => 'directory_hero_image',
        ];
        foreach ($map as $field => $key) {
            if (! array_key_exists($field, $in)) {
                continue;
            }
            $v = $in[$field];
            $value = is_bool($v) ? ($v ? '1' : '0') : (string) ($v ?? '');
            Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        }
        if (array_key_exists('sections', $in) && is_array($in['sections'])) {
            $clean = [];
            foreach (self::SECTIONS as $s) {
                $clean[$s] = (bool) ($in['sections'][$s] ?? true);
            }
            Setting::updateOrCreate(['key' => 'directory_sections'], ['value' => json_encode($clean)]);
        }
        MedicineDirectory::bump();

        return [$before, $this->raw()];
    }
}
