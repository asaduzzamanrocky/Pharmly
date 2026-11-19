<?php

namespace App\Services;

use App\Support\BdPhone;
use Illuminate\Support\Facades\Storage;

/**
 * The shop's public face: names (English and Bangla), contact details, opening hours, social links, logo and favicon.
 * Stored as ordinary settings (BusinessSettings), changed only by an Admin through PUT /api/settings/identity and always audited.
 */
class ShopIdentity
{
    /** Bangladesh's week starts on Saturday. */
    public const DAYS = ['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'];

    /** The default name a fresh install has: it counts as "not filled in". */
    public const DEFAULT_NAME = 'PharmaFlow Pharmacy';

    public function __construct(private BusinessSettings $settings) {}

    /**
     * Hours as stored: every day has a mode: closed, 24h or hours (open and close as HH:MM, close after open).
     *
     * @return array<string,array{mode:string,open?:string,close?:string}>
     */
    public function hours(): array
    {
        $raw = json_decode((string) ($this->settings->all()['opening_hours'] ?? ''), true);

        return self::cleanHours(is_array($raw) ? $raw : []);
    }

    /** @return array<string,array{mode:string,open?:string,close?:string}> */
    public static function cleanHours(array $in): array
    {
        $out = [];
        foreach (self::DAYS as $d) {
            $row = is_array($in[$d] ?? null) ? $in[$d] : [];
            $mode = $row['mode'] ?? 'closed';
            if ($mode === '24h') {
                $out[$d] = ['mode' => '24h'];
            } elseif ($mode === 'hours' && self::time($row['open'] ?? null) && self::time($row['close'] ?? null) && $row['close'] > $row['open']) {
                $out[$d] = ['mode' => 'hours', 'open' => $row['open'], 'close' => $row['close']];
            } else {
                $out[$d] = ['mode' => 'closed'];
            }
        }

        return $out;
    }

    private static function time(mixed $v): bool
    {
        return is_string($v) && (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v);
    }

    public function hoursFilled(): bool
    {
        foreach ($this->hours() as $day) {
            if ($day['mode'] !== 'closed') {
                return true;
            }
        }

        return false;
    }

    /** What an Admin still has to fill in (shown as a dashboard warning). @return list<string> */
    public function missing(): array
    {
        $s = $this->settings->all();
        $missing = [];
        $name = trim($s['shop_name']);
        if ($name === '' || $name === self::DEFAULT_NAME) {
            $missing[] = 'Shop name';
        }
        if (BdPhone::normalize($s['shop_phone']) === null) {
            $missing[] = 'Phone';
        }
        if (trim($s['shop_address']) === '') {
            $missing[] = 'Address';
        }
        if (trim($s['licence_no']) === '') {
            $missing[] = 'DGDA licence number';
        }
        if (! $this->hoursFilled()) {
            $missing[] = 'Opening hours';
        }

        return $missing;
    }

    public function imagePath(string $kind): ?string
    {
        $path = (string) ($this->settings->all()[$kind.'_path'] ?? '');

        return $path !== '' && Storage::disk('local')->exists($path) ? $path : null;
    }

    /** The public face, for the storefront (no BIN, nothing private). @return array<string,mixed> */
    public function public(): array
    {
        $s = $this->settings->all();
        $phone = BdPhone::normalize($s['shop_phone']);
        $wa = BdPhone::normalize($s['whatsapp'], mobileOnly: true);
        $version = fn (string $kind) => ($p = $this->imagePath($kind)) ? '?v='.substr(md5($p), 0, 8) : null;

        return [
            'shop_name' => $s['shop_name'],
            'shop_name_bn' => $s['shop_name_bn'],
            'shop_address' => $s['shop_address'],
            'shop_phone' => $s['shop_phone'],
            'phone_tel' => BdPhone::telHref($phone),
            'whatsapp' => $wa,
            'whatsapp_link' => BdPhone::whatsappHref($wa),
            'shop_email' => $s['shop_email'],
            'map_url' => $s['map_url'],
            'opening_hours' => $this->hours(),
            'hours_filled' => $this->hoursFilled(),
            'social' => array_filter([
                'facebook' => $s['social_facebook'], 'instagram' => $s['social_instagram'], 'youtube' => $s['social_youtube'], 'tiktok' => $s['social_tiktok'],
            ]),
            'logo_url' => $this->imagePath('logo') ? '/api/store/branding/logo'.$version('logo') : null,
            'favicon_url' => $this->imagePath('favicon') ? '/api/store/branding/favicon'.$version('favicon') : null,
            'licence_no' => $s['licence_no'],
        ];
    }
}
