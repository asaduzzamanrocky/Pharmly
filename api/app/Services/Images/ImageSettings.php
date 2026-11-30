<?php

namespace App\Services\Images;

use App\Models\Setting;

/**
 * The Admin's picture settings (`settings` table, keys `images_*`). The safe values are the defaults: only public domain and CC0, DailyMed not
 * used, no contact (so nothing is fetched until one is entered) and the project's own placeholder drawings.
 */
class ImageSettings
{
    public const DEFAULTS = [
        'images_allow_cc_by' => '0',
        'images_allow_cc_by_sa' => '0',
        'images_dailymed_cleared' => '0',      // DailyMed pictures carry no licence statement: "unknown" unless the owner has a legal clearance
        'images_dailymed_note' => '',
        'images_fetch_contact' => '',          // website or e-mail sent in the User-Agent (Wikimedia asks for it); env IMAGES_FETCH_CONTACT is the fallback
        'images_placeholders' => '',           // JSON {dosage-form kind: picture reference from the brand library or an uploaded storefront picture}
    ];

    /** @return array<string,string> */
    public function raw(): array
    {
        $stored = Setting::whereIn('key', array_keys(self::DEFAULTS))->pluck('value', 'key')->all();
        $out = [];
        foreach (self::DEFAULTS as $k => $d) {
            $out[$k] = (string) ($stored[$k] ?? $d);
        }

        return $out;
    }

    public function set(string $key, string $value): void
    {
        if (! array_key_exists($key, self::DEFAULTS)) {
            throw new \InvalidArgumentException("Unknown picture setting $key");
        }
        Setting::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    public function allowCcBy(): bool
    {
        return $this->raw()['images_allow_cc_by'] === '1';
    }

    public function allowCcBySa(): bool
    {
        return $this->raw()['images_allow_cc_by_sa'] === '1';
    }

    public function dailymedCleared(): bool
    {
        return $this->raw()['images_dailymed_cleared'] === '1';
    }

    public function contact(): string
    {
        $c = trim($this->raw()['images_fetch_contact']);

        return $c !== '' ? $c : trim((string) config('images.fetch.contact'));
    }

    /** @return array<string,string> kind => picture reference */
    public function placeholders(): array
    {
        $v = json_decode($this->raw()['images_placeholders'], true);

        return is_array($v) ? array_intersect_key(array_filter($v, fn ($x) => is_string($x) && $x !== ''), array_flip(DosageForm::KINDS)) : [];
    }
}
