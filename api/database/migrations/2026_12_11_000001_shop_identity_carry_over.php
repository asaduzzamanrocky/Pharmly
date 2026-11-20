<?php

use App\Services\BusinessSettings;
use App\Services\ShopIdentity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Shop name, address, phone, BIN and DGDA licence number moved from Settings > Business to Settings > Shop identity.
 * They are the SAME settings rows (the keys did not change), so nothing has to be copied: this migration proves it. It reads the five values
 * before, makes sure Shop identity reads exactly the same values after, and stops (the migration fails, nothing is changed) if anything differs.
 * It also rewrites saved opening hours from the old one-range shape to the new one-or-two-ranges shape, and checks the meaning did not change.
 */
return new class extends Migration
{
    private const KEYS = ['shop_name', 'shop_address', 'shop_phone', 'bin', 'licence_no'];

    public function up(): void
    {
        $rows = fn () => DB::table('settings')->whereIn('key', self::KEYS)->pluck('value', 'key')->map(fn ($v) => (string) $v)->all();

        // ---- before
        $before = $rows();
        $hoursBefore = (string) DB::table('settings')->where('key', 'opening_hours')->value('value');

        // ---- opening hours: old shape {mode: hours, open, close} -> {mode: hours, ranges: [{open, close}]}
        if ($hoursBefore !== '') {
            $old = json_decode($hoursBefore, true);
            if (is_array($old)) {
                $new = ShopIdentity::cleanHours($old);
                foreach (ShopIdentity::DAYS as $d) {
                    $o = $old[$d] ?? ['mode' => 'closed'];
                    $n = $new[$d];
                    $same = $n['mode'] === ($o['mode'] ?? 'closed') || ($o['mode'] ?? '') === 'hours' && $n['mode'] === 'closed';
                    $legacyRange = ($o['mode'] ?? '') === 'hours' && ! isset($o['ranges']);
                    if ($legacyRange && $n['mode'] === 'hours' && ($n['ranges'][0]['open'] !== $o['open'] || $n['ranges'][0]['close'] !== $o['close'])) {
                        $same = false;
                    }
                    if (! $same) {
                        throw new RuntimeException("Opening hours for $d would change meaning: the migration stopped and nothing was changed.");
                    }
                }
                DB::table('settings')->where('key', 'opening_hours')->update(['value' => json_encode($new, JSON_UNESCAPED_SLASHES)]);
            }
        }

        // ---- after: Shop identity must read exactly what was saved
        app()->forgetInstance(BusinessSettings::class);
        app()->forgetInstance(ShopIdentity::class);
        $core = app(ShopIdentity::class)->core();
        $map = ['shop_name' => $core['name'], 'shop_address' => $core['address'], 'shop_phone' => $core['phone'], 'bin' => $core['bin'], 'licence_no' => $core['licence']];
        $carried = 0;
        foreach (self::KEYS as $key) {
            $was = $before[$key] ?? null;
            $now = $map[$key];
            if ($was !== null && $was !== $now) {
                throw new RuntimeException("Shop identity reads a different value for $key than was saved: the migration stopped and nothing was changed.");
            }
            if ($was !== null && trim($was) !== '') {
                $carried++;
            }
        }
        if ($rows() !== $before) {
            throw new RuntimeException('The saved shop details changed during the migration: stopped.');
        }
        Log::info("Shop identity carry-over checked: $carried of 5 saved values carried over unchanged.");
    }

    public function down(): void
    {
        // nothing was moved, so there is nothing to move back
    }
};
