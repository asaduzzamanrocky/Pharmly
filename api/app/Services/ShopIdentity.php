<?php

namespace App\Services;

use App\Support\BdPhone;
use Illuminate\Support\Facades\Storage;

/**
 * The shop's public face AND the one place the rest of the system reads the shop's own details from: names (English and Bangla), phone, address,
 * BIN and DGDA licence number, contact details, opening hours, social links, logo and favicon.
 * They are stored as ordinary settings rows (BusinessSettings) but are changed only by an Admin through Settings > Shop identity
 * (PUT /api/settings/identity) and always audited. Settings > Business no longer saves any of them.
 */
class ShopIdentity
{
    /** Bangladesh's week starts on Saturday. */
    public const DAYS = ['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'];

    /** The default name a fresh install has: it counts as "not filled in". */
    public const DEFAULT_NAME = 'PharmaFlow Pharmacy';

    /** At most this many opening ranges in one day (for example a shop that closes for the afternoon). */
    public const MAX_RANGES = 2;

    public function __construct(private BusinessSettings $settings) {}

    /**
     * The shop's own details as invoices, receipts, reports, messages and the preflight read them.
     *
     * @return array{name:string,name_bn:string,phone:string,address:string,bin:string,licence:string,email:string}
     */
    public function core(): array
    {
        $s = $this->settings->all();

        return [
            'name' => (string) $s['shop_name'], 'name_bn' => (string) $s['shop_name_bn'], 'phone' => (string) $s['shop_phone'], 'address' => (string) $s['shop_address'],
            'bin' => (string) $s['bin'], 'licence' => (string) $s['licence_no'], 'email' => (string) $s['shop_email'],
        ];
    }

    /**
     * Hours as stored: every day is closed, 24h, or hours with one or two ranges. A range is open and close as HH:MM; a close that is not after
     * the open time means the shop closes after midnight (the next day).
     *
     * @return array<string,array{mode:string,ranges?:list<array{open:string,close:string}>}>
     */
    public function hours(): array
    {
        $raw = json_decode((string) ($this->settings->all()['opening_hours'] ?? ''), true);

        return self::cleanHours(is_array($raw) ? $raw : []);
    }

    /** Normalises hours, also the older shape {mode: hours, open, close}. @return array<string,array{mode:string,ranges?:list<array{open:string,close:string}>}> */
    public static function cleanHours(array $in): array
    {
        $out = [];
        foreach (self::DAYS as $d) {
            $row = is_array($in[$d] ?? null) ? $in[$d] : [];
            $mode = $row['mode'] ?? 'closed';
            if ($mode === '24h') {
                $out[$d] = ['mode' => '24h'];

                continue;
            }
            $ranges = [];
            if ($mode === 'hours') {
                $list = isset($row['ranges']) && is_array($row['ranges']) ? $row['ranges'] : [['open' => $row['open'] ?? null, 'close' => $row['close'] ?? null]];
                foreach (array_slice($list, 0, self::MAX_RANGES) as $r) {
                    if (is_array($r) && self::time($r['open'] ?? null) && self::time($r['close'] ?? null) && $r['open'] !== $r['close']) {
                        $ranges[] = ['open' => $r['open'], 'close' => $r['close']];
                    }
                }
                usort($ranges, fn ($a, $b) => strcmp($a['open'], $b['open']));
            }
            $out[$d] = $ranges ? ['mode' => 'hours', 'ranges' => $ranges] : ['mode' => 'closed'];
        }

        return $out;
    }

    /**
     * Checks submitted hours. Returns messages keyed by day ("opening_hours.sat"): a bad mode, a missing or badly written time, an open time equal to
     * the close time, more than two ranges, ranges that overlap, or a night that runs into the next day's hours.
     *
     * @return array<string,string>
     */
    public static function hoursErrors(array $in): array
    {
        $errors = [];
        $iv = [];   // day => list of [startMinute, endMinute] in minutes from the start of that day (end may pass 1440 = after midnight)
        foreach (self::DAYS as $d) {
            $row = $in[$d] ?? ['mode' => 'closed'];
            $mode = $row['mode'] ?? null;
            $key = "opening_hours.$d";
            if (! in_array($mode, ['closed', '24h', 'hours'], true)) {
                $errors[$key] = 'Choose closed, 24 hours, or opening hours.';

                continue;
            }
            if ($mode !== 'hours') {
                $iv[$d] = $mode === '24h' ? [[0, 1440]] : [];

                continue;
            }
            $list = isset($row['ranges']) && is_array($row['ranges']) ? $row['ranges'] : [['open' => $row['open'] ?? null, 'close' => $row['close'] ?? null]];
            if (count($list) < 1 || count($list) > self::MAX_RANGES) {
                $errors[$key] = 'Enter one or two opening ranges.';

                continue;
            }
            $day = [];
            foreach ($list as $r) {
                if (! is_array($r) || ! self::time($r['open'] ?? null) || ! self::time($r['close'] ?? null)) {
                    $errors[$key] = 'Enter the opening and closing time as HH:MM.';

                    continue 2;
                }
                if ($r['open'] === $r['close']) {
                    $errors[$key] = 'The opening and closing time are the same: choose 24 hours instead.';

                    continue 2;
                }
                $o = self::minutes($r['open']);
                $c = self::minutes($r['close']);
                $day[] = [$o, $c < $o ? $c + 1440 : $c];   // an earlier close time means after midnight
            }
            usort($day, fn ($a, $b) => $a[0] <=> $b[0]);
            if (count($day) === 2 && $day[1][0] < $day[0][1]) {
                $errors[$key] = 'The two opening ranges overlap.';

                continue;
            }
            $iv[$d] = $day;
        }
        // a night that runs past midnight must not run into the next day's hours (Friday night into Saturday morning too)
        foreach (self::DAYS as $i => $d) {
            if (isset($errors["opening_hours.$d"])) {
                continue;
            }
            $next = self::DAYS[($i + 1) % 7];
            foreach ($iv[$d] ?? [] as [$o, $c]) {
                if ($c <= 1440 || ($in[$d]['mode'] ?? '') === '24h') {
                    continue;
                }
                $spillEnd = $c - 1440;
                foreach ($iv[$next] ?? [] as [$no, $nc]) {
                    if ($no < $spillEnd) {
                        $errors["opening_hours.$next"] ??= 'These hours overlap the previous night, which runs past midnight into this day.';
                    }
                }
            }
        }

        return $errors;
    }

    private static function minutes(string $t): int
    {
        return (int) substr($t, 0, 2) * 60 + (int) substr($t, 3, 2);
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
        $c = $this->core();
        $missing = [];
        $name = trim($c['name']);
        if ($name === '' || $name === self::DEFAULT_NAME) {
            $missing[] = 'Shop name';
        }
        if (BdPhone::normalize($c['phone']) === null) {
            $missing[] = 'Phone';
        }
        if (trim($c['address']) === '') {
            $missing[] = 'Address';
        }
        if (trim($c['licence']) === '') {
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
            'timezone' => config('app.shop_timezone'),
            'social' => array_filter([
                'facebook' => $s['social_facebook'], 'instagram' => $s['social_instagram'], 'youtube' => $s['social_youtube'], 'tiktok' => $s['social_tiktok'],
            ]),
            'logo_url' => $this->imagePath('logo') ? '/api/store/branding/logo'.$version('logo') : null,
            'favicon_url' => $this->imagePath('favicon') ? '/api/store/branding/favicon'.$version('favicon') : null,
            'licence_no' => $s['licence_no'],
        ];
    }
}
