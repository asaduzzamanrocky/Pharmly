<?php

namespace App\Console\Commands;

use App\Models\DeliveryZone;
use App\Services\BusinessSettings;
use App\Services\ControlledList;
use App\Services\DeliveryCharges;
use App\Support\Privacy;
use Illuminate\Console\Command;
use Illuminate\Database\Migrations\Migrator;

/**
 * Run before going live (and after every deploy): checks that the settings and data the shop depends on are in a safe state.
 * FAIL = do not go live (exit code 1). WARN = decide on purpose. It changes nothing.
 */
class PreflightCommand extends Command
{
    protected $signature = 'pharmaflow:preflight';

    protected $description = 'Check that the system is ready for customers (read-only). FAIL means do not go live.';

    /** @return list<array{level:string,check:string,message:string}> */
    public function checks(): array
    {
        $out = [];
        $add = function (string $level, string $check, string $message) use (&$out) {
            $out[] = ['level' => $level, 'check' => $check, 'message' => $message];
        };

        // The application
        if (app()->environment('production')) {
            config('app.debug') ? $add('FAIL', 'debug', 'APP_DEBUG is on in production.') : $add('OK', 'debug', 'APP_DEBUG is off.');
        } else {
            $add('WARN', 'environment', 'APP_ENV is "'.app()->environment().'", not production (fine on a development PC).');
        }
        try {
            Privacy::hashKey();
            $add('OK', 'privacy key', 'PRIVACY_HASH_KEY is set.');
        } catch (\Throwable) {
            $add('FAIL', 'privacy key', 'PRIVACY_HASH_KEY is missing, too short or equals the APP_KEY: the privacy scrub cannot run.');
        }

        // The database
        try {
            /** @var Migrator $migrator */
            $migrator = app('migrator');
            $ran = $migrator->getRepository()->getRan();
            $files = array_keys($migrator->getMigrationFiles($migrator->paths() + [database_path('migrations')]));
            $pending = array_diff($files, $ran);
            $pending ? $add('FAIL', 'migrations', count($pending).' migrations are pending: run php artisan migrate.') : $add('OK', 'migrations', 'All migrations have run.');
        } catch (\Throwable $e) {
            $add('FAIL', 'database', 'The database cannot be read: '.$e->getMessage());

            return $out;
        }

        // Delivery: switched on, but could a customer actually be delivered to?
        $charges = app(DeliveryCharges::class);
        if ($charges->enabled()) {
            $zones = DeliveryZone::query()->with('partner')->where('is_active', true)->where('is_serviceable', true)->get();
            $usable = $zones->filter(fn ($z) => $z->partner?->is_active && $charges->rateOn($z) !== null);
            if ($zones->isEmpty()) {
                $add('FAIL', 'delivery', 'Delivery zones are enabled but there are no active zones: no order could be delivered.');
            } elseif ($usable->isEmpty()) {
                $add('FAIL', 'delivery', 'Delivery zones are enabled but no active zone has an active partner and a rate that has started: no order could be delivered.');
            } else {
                $add('OK', 'delivery', $usable->count().' of '.$zones->count().' active zones can deliver.');
                foreach ($zones->diff($usable) as $z) {
                    $add('WARN', 'delivery zone', "Zone \"{$z->name}\" is active but has no active partner or no rate that has started: customers there are offered pickup only.");
                }
            }
            $charges->shopDistrictId() ? $add('OK', 'shop district', 'The shop district is set.') : $add('WARN', 'shop district', "The shop's own district is not set (Settings > Branches): inside-city zones cannot be made.");
        } else {
            $add('OK', 'delivery', 'Delivery zones are off: the flat delivery fee is used.');
        }

        // Controlled medicines
        $list = app(ControlledList::class)->status();
        $list['official_loaded']
            ? $add('OK', 'controlled list', "The controlled list has {$list['official_entries']} entries from an official source.")
            : $add('WARN', 'controlled list', 'Controlled list not loaded from an official source. Load it (Admin > Inventory > Controlled List) before go-live.');

        $review = app(ControlledList::class)->reviewStatus();
        $review['active']
            ? $add('FAIL', 'catalogue review', $review['message'].' Import the official list (Admin > Inventory > Controlled List, marked official) to lift the gate.')
            : $add('OK', 'catalogue review', 'No imported medicine is held back.');

        $settings = app(BusinessSettings::class)->all();
        if ($settings['online_rx_enabled'] === '1') {
            $add('WARN', 'online prescriptions', 'online_rx_enabled is ON: confirm the DGDA rules first.');
        }

        return $out;
    }

    public function handle(): int
    {
        $rows = $this->checks();
        $this->table(['Result', 'Check', 'Details'], array_map(fn ($r) => [$r['level'], $r['check'], $r['message']], $rows));

        $fails = count(array_filter($rows, fn ($r) => $r['level'] === 'FAIL'));
        $warns = count(array_filter($rows, fn ($r) => $r['level'] === 'WARN'));
        $fails ? $this->components->error("$fails problems must be fixed before going live ($warns warnings).") : $this->components->info("No blocking problems ($warns warnings to review).");

        return $fails ? self::FAILURE : self::SUCCESS;
    }
}
