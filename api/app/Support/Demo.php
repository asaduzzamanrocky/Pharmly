<?php

namespace App\Support;

/** Client demo mode (DEMO_MODE=true). See config/demo.php and docs/demo-windows.md. */
final class Demo
{
    /**
     * The ONLY phone numbers a demo accepts: 01[3-9] then 00000 then three digits (for example 01700000123). A real subscriber number almost never has
     * five zeros there, and the demo only ever stores numbers in this reserved-looking range, so nobody types a real person's number into it.
     */
    public const PHONE_PATTERN = '/^01[3-9]00000\d{3}$/';

    public static function enabled(): bool
    {
        return (bool) config('demo.enabled');
    }

    /** The commands that would bring real data in, call a real service or write outside the demo. They refuse to run in demo mode. */
    public const BLOCKED_COMMANDS = ['medicine:import', 'medicine:seed-bulk', 'medicine:images-import', 'images:fetch-open', 'sms:test', 'monograph:import-openfda', 'pos:demo'];

    /** The demo database must be called something_demo: the demo commands refuse anything else. */
    public static function databaseIsDemo(): bool
    {
        $name = (string) config('database.connections.'.config('database.default').'.database');
        // The automated tests use an in-memory database; nothing else may be called anything but something_demo (or something_demo.sqlite).
        if ($name === ':memory:') {
            return app()->runningUnitTests();
        }

        return (bool) preg_match('/_demo(\.sqlite)?$/', $name);
    }

    /** Uploads are wiped on reset only when the storage folder is the demo's own (deploy/demo/data/storage), never api/storage of the development shop. */
    public static function storageIsDemo(): bool
    {
        $path = str_replace('\\', '/', (string) realpath(storage_path()));

        return str_contains($path, '/deploy/demo/data/');
    }

    /** National form of a typed phone number (spaces, dashes and +880 removed), or null when it is not number-like at all. */
    public static function digits(string $value): ?string
    {
        $clean = preg_replace('/[\s\-().]/', '', trim($value)) ?? '';
        if (preg_match('/^\+?880(\d{9,10})$/', $clean, $m)) {
            $clean = '0'.$m[1];
        }

        return preg_match('/^\+?\d{7,15}$/', $clean) ? ltrim($clean, '+') : null;
    }

    public static function isDemoPhone(string $value): bool
    {
        $d = self::digits($value);

        return $d !== null && (bool) preg_match(self::PHONE_PATTERN, $d);
    }
}
