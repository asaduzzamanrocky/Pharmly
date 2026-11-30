<?php

namespace App\Console\Commands;

use App\Models\Batch;
use App\Models\DeliveryZone;
use App\Models\User;
use App\Services\BusinessSettings;
use App\Services\ContentPages;
use App\Services\ControlledList;
use App\Services\DeliveryCharges;
use App\Services\Images\ImageCoverage;
use App\Services\Messaging\Sms\GatewayManager;
use App\Services\Messaging\Sms\SmsLog;
use App\Services\Monographs;
use App\Services\Ops\OpsStatus;
use App\Services\ShopIdentity;
use App\Services\Storefront\StorefrontContent;
use App\Support\Privacy;
use Database\Seeders\PosDemoSeeder;
use Illuminate\Console\Command;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\Hash;

/**
 * Run before going live and after every deploy: a read-only check that prints PASS or FAIL for each thing the shop depends on.
 * FAIL = do not go live (exit code 1). WARN = a decision for the owner, not a blocker. It changes nothing and calls nothing outside this server.
 */
class PreflightCommand extends Command
{
    protected $signature = 'pharmaflow:preflight {--no-network : Do not ask the SMS provider for its balance (everything else stays on this server anyway)}';

    /** Set from --no-network. The only check that talks to anything outside this server is the SMS balance. */
    public bool $skipNetwork = false;

    protected $description = 'Check that the system is ready for customers (read-only). FAIL means do not go live.';

    /** Values that mean "nobody changed this": a placeholder from an example file or a famous weak password. */
    private const PLACEHOLDER = '/^(changeme|change-me|change_me|your[-_ ]|xxx+|password\d*|secret|example|test|todo|replace|null|none|12345|root|admin|pharmaflow)/i';

    /** @return list<array{level:string,check:string,message:string}> */
    public function checks(): array
    {
        $out = [];
        $add = function (string $level, string $check, string $message) use (&$out) {
            $out[] = ['level' => $level, 'check' => $check, 'message' => $message];
        };
        $pass = fn (bool $ok, string $check, string $good, string $bad) => $add($ok ? 'PASS' : 'FAIL', $check, $ok ? $good : $bad);

        // ---------------------------------------------------------------- the application
        $pass(app()->environment('production'), 'APP_ENV', 'APP_ENV is production.', 'APP_ENV is "'.app()->environment().'", not production.');
        $pass(! config('app.debug'), 'APP_DEBUG', 'APP_DEBUG is off.', 'APP_DEBUG is ON: error pages would show code, paths and secrets. Set APP_DEBUG=false.');

        $key = (string) config('app.key');
        $raw = str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : $key;
        $pass($raw !== false && strlen((string) $raw) >= 32, 'APP_KEY', 'APP_KEY is set and long enough.', 'APP_KEY is missing or too short: run php artisan key:generate (only on a new install: changing it later signs everyone out and breaks encrypted data).');
        try {
            Privacy::hashKey();
            $add('PASS', 'PRIVACY_HASH_KEY', 'PRIVACY_HASH_KEY is set, long enough and different from APP_KEY.');
        } catch (\Throwable) {
            $add('FAIL', 'PRIVACY_HASH_KEY', 'PRIVACY_HASH_KEY is missing, shorter than 32 characters or equals APP_KEY: the privacy scrub cannot run.');
        }

        // ---------------------------------------------------------------- HTTPS and cookies
        $urls = array_filter([
            'APP_URL' => config('app.url'),
            'STOREFRONT_URL' => config('store.storefront_url'),
        ]);
        foreach (array_filter(array_map('trim', (array) config('cors.allowed_origins'))) as $i => $o) {
            $urls['CORS_ALLOWED_ORIGINS #'.($i + 1)] = $o;
        }
        $insecure = array_keys(array_filter($urls, fn ($u) => ! str_starts_with((string) $u, 'https://')));
        $pass($insecure === [], 'HTTPS URLs', 'APP_URL, STOREFRONT_URL and the CORS origins all use https://.', 'These are not https:// : '.implode(', ', $insecure).'.');
        $local = array_filter($urls, fn ($u) => (bool) preg_match('#//(localhost|127\.|0\.0\.0\.0|.*\.test\b)#i', (string) $u));
        $pass($local === [], 'public domains', 'No URL points at localhost or a .test name.', 'These URLs are local: '.implode(', ', array_keys($local)).'.');

        $secure = config('session.secure') === true;
        $pass($secure, 'secure cookies', 'Session cookies are marked Secure (SESSION_SECURE_COOKIE=true).', 'SESSION_SECURE_COOKIE is not true: browsers would also send the login cookie over plain http.');
        $pass((bool) config('session.http_only'), 'HttpOnly cookies', 'Session cookies are HttpOnly.', 'SESSION_HTTP_ONLY is off: scripts could read the login cookie.');
        $same = strtolower((string) config('session.same_site'));
        $pass(in_array($same, ['lax', 'strict'], true) || ($same === 'none' && $secure), 'SameSite cookies', "SESSION_SAME_SITE is \"$same\".", 'SESSION_SAME_SITE must be lax or strict (none needs Secure cookies).');
        $stateful = (array) config('sanctum.stateful');
        $localStateful = array_filter($stateful, fn ($d) => (bool) preg_match('/^(localhost|127\.|.*\.test$)/', (string) $d));
        $pass($localStateful === [], 'Sanctum domains', 'SANCTUM_STATEFUL_DOMAINS has no localhost / .test entries.', 'SANCTUM_STATEFUL_DOMAINS still lists local names ('.implode(', ', $localStateful).'): set it to the real admin domain only.');

        // ---------------------------------------------------------------- drivers and placeholders
        $sms = (string) config('store.message_driver');
        if ($sms !== 'sms') {
            $add('FAIL', 'SMS driver', "MESSAGE_DRIVER is \"$sms\": verification codes are only written to the log, so no customer can verify a phone number. Set MESSAGE_DRIVER=sms and the SMS_* settings (docs/deploy.md section 14).");
        } elseif ($missing = app(GatewayManager::class)->missing()) {
            $add('FAIL', 'SMS driver', 'MESSAGE_DRIVER is "sms" but the settings are incomplete: '.implode('; ', $missing));
        } else {
            $add('PASS', 'SMS driver', 'MESSAGE_DRIVER is "sms" and the gateway "'.config('sms.gateway').'" is configured (URL, key and sender ID are set).');
            $out[] = $this->smsBalanceRow();
        }
        $chat = (string) config('agents.channels.driver');
        $chat !== 'fake' ? $add('PASS', 'chat driver', "CHAT_CHANNEL_DRIVER is \"$chat\".") : $add('WARN', 'chat driver', 'CHAT_CHANNEL_DRIVER is "fake": WhatsApp / Messenger replies are not sent (fine if chat is not launched).');
        $ai = (string) config('agents.driver');
        $ai !== 'fake' ? $add('PASS', 'AI driver', "AGENTS_DRIVER is \"$ai\".") : $add('WARN', 'AI driver', 'AGENTS_DRIVER is "fake": the AI agents use canned answers (fine if AI is not launched).');
        $add('WARN', 'payment and courier drivers', 'Payment gateways and couriers can only talk to their SANDBOX; there is no live switch yet. Cash on delivery and the manual courier are the only real options.');

        $db = (array) config('database.connections.'.config('database.default'));
        $bad = [];
        foreach ([
            'DB_PASSWORD' => $db['password'] ?? null, 'REDIS_PASSWORD' => config('database.redis.default.password'), 'MAIL_PASSWORD' => config('mail.mailers.smtp.password'),
            'ADMIN_SEED_PASSWORD' => env('ADMIN_SEED_PASSWORD'), 'AI_API_KEY' => config('agents.live.api_key'), 'SMS_API_KEY' => config('sms.api_key'),
        ] as $name => $v) {
            if (is_string($v) && $v !== '' && $v !== 'null' && (preg_match(self::PLACEHOLDER, $v) || strlen($v) < 8)) {
                $bad[] = $name;
            }
        }
        foreach (['store.payments', 'store.couriers'] as $group) {
            foreach ((array) config($group) as $driver => $keys) {
                foreach ((array) $keys as $k => $v) {
                    if (is_string($v) && $v !== '' && preg_match('/^(xxx|your[-_ ]|changeme|example|test|todo|replace)/i', $v)) {
                        $bad[] = strtoupper("$driver.$k");
                    }
                }
            }
        }
        $pass($bad === [], 'placeholder secrets', 'No password or key looks like a placeholder.', 'These look like placeholders or weak values: '.implode(', ', $bad).'.');

        // ---------------------------------------------------------------- accounts
        try {
            $admin = User::query()->where('email', 'admin@pharmaflow.test')->first();
        } catch (\Throwable) {
            $admin = null;
        }
        if ($admin) {
            $pass(! Hash::check('password123', (string) $admin->password), 'default admin password', 'The default admin password has been changed.', 'The seeded admin (admin@pharmaflow.test) still has the default password "password123".');
            $pass(! $admin->must_change_password, 'forced password change', 'The seeded admin already chose their own password.', 'The seeded admin must still choose a new password at the first login: log in and do it, or give the account to a real person and remove it.');
        } else {
            $add('PASS', 'default admin password', 'There is no seeded admin@pharmaflow.test account.');
            $add('PASS', 'forced password change', 'There is no seeded admin account waiting for a password change.');
        }

        // ---------------------------------------------------------------- the database
        foreach ($this->databaseUserRows($db) as $row) {
            $out[] = $row;
        }
        try {
            /** @var Migrator $migrator */
            $migrator = app('migrator');
            $ran = $migrator->getRepository()->getRan();
            $files = array_keys($migrator->getMigrationFiles($migrator->paths() + [database_path('migrations')]));
            $pending = array_diff($files, $ran);
            $pass(! $pending, 'migrations', 'All migrations have run.', count($pending).' migrations are pending: run php artisan migrate.');
        } catch (\Throwable $e) {
            $add('FAIL', 'database', 'The database cannot be read: '.$e->getMessage());

            return $out;
        }

        // ---------------------------------------------------------------- backups, queue, scheduler
        $ops = app(OpsStatus::class);
        $dir = (string) config('backup.path');
        $pass($dir !== '' && is_dir($dir) && is_writable($dir), 'backup folder', 'The backup folder exists and is writable.', "The backup folder \"$dir\" does not exist or is not writable by the web user.");
        $pass((bool) config('backup.enabled'), 'backup schedule', 'The nightly backup is switched on.', 'BACKUP_ENABLED is off: no nightly backup will run.');
        $last = $ops->lastBackupAt();
        $max = (int) config('monitoring.backup_max_age_hours');
        if ($last === null) {
            $add('FAIL', 'last backup', 'There is no backup yet: run php artisan backup:run.');
        } else {
            $hours = round((time() - $last) / 3600, 1);
            $pass($hours <= $max, 'last backup', "The newest backup is $hours hours old.", "The newest backup is $hours hours old (limit $max). Check the nightly run and the disk space.");
        }
        $marker = $dir.DIRECTORY_SEPARATOR.'.offsite-last-copy';
        if (is_file($marker)) {
            $h = round((time() - (int) filemtime($marker)) / 3600, 1);
            $pass($h <= 48, 'off-server backup', "The backups were last copied off the server $h hours ago.", "The last copy off the server was $h hours ago (limit 48): the off-server copy job has stopped.");
        } else {
            $add('FAIL', 'off-server backup', 'No sign that backups are copied off this server (the file .offsite-last-copy in the backup folder is missing). A backup on the same disk is lost with the server: see docs/deploy.md section 10.');
        }
        if (config('queue.default') === 'sync') {
            $add('WARN', 'queue worker', 'QUEUE_CONNECTION is "sync": jobs run inside the web request. Use "database" or "redis" with a worker in production.');
        } else {
            $pass($ops->workerFresh(), 'queue worker', 'The queue worker reported in the last '.config('monitoring.stale_after_seconds').' seconds.', 'The queue worker is not running (no report in the last '.config('monitoring.stale_after_seconds').' seconds): start it under Supervisor.');
        }
        $pass($ops->schedulerFresh(), 'scheduler', 'The scheduler ran in the last '.config('monitoring.stale_after_seconds').' seconds.', 'The scheduler is not running (no report in the last '.config('monitoring.stale_after_seconds').' seconds): add the every-minute cron line.');

        // ---------------------------------------------------------------- private files are not public
        $publicRoots = [realpath(public_path()) ?: public_path(), realpath(storage_path('app/public')) ?: storage_path('app/public')];
        $under = fn (string $p) => count(array_filter($publicRoots, fn ($r) => str_starts_with((realpath($p) ?: $p), $r))) > 0;
        $private = (string) config('filesystems.disks.local.root');
        $pass(! $under($private) && ! ($dir !== '' && $under($dir)), 'private files', 'Prescription files and backups are outside every public folder.', 'The private storage or the backup folder is inside a public folder: anyone could download prescriptions or backups.');

        // ---------------------------------------------------------------- the PDF invoice (Bangla needs shaping + an embedded font)
        $fonts = array_filter(['HindSiliguri-Regular.ttf', 'HindSiliguri-Bold.ttf'], fn ($f) => ! is_file(resource_path('fonts/'.$f)));
        $pass($fonts === [], 'PDF fonts', 'The Bangla invoice fonts (Hind Siliguri) are in resources/fonts.', 'Missing font files in api/resources/fonts: '.implode(', ', $fonts).' (the Bangla PDF invoice cannot be made).');
        $missingExt = array_filter(['mbstring', 'gd', 'zlib'], fn ($e) => ! extension_loaded($e));
        $pass($missingExt === [], 'PDF extensions', 'PHP has mbstring, gd and zlib (needed by the invoice PDF).', 'PHP extensions missing for the invoice PDF: '.implode(', ', $missingExt).' (sudo apt install php8.3-mbstring php8.3-gd).');
        $tmp = storage_path('app/mpdf');
        $pass(is_dir($tmp) ? is_writable($tmp) : is_writable(dirname($tmp)), 'PDF temp folder', 'The PDF temp folder storage/app/mpdf is writable.', 'storage/app/mpdf is not writable by the web user: chown www-data storage.');

        // ---------------------------------------------------------------- the shop's details
        $settings = app(BusinessSettings::class)->all();
        $identity = app(ShopIdentity::class)->core();      // the shop's own details are read from Shop identity only
        $pass(trim($identity['bin']) !== '', 'BIN', 'The shop BIN is set.', 'The BIN is empty (Settings > Shop identity): receipts and invoices would have none.');
        $pass(trim($identity['licence']) !== '', 'DGDA licence', 'The pharmacy licence number is set.', 'The drug licence number is empty (Settings > Shop identity): the licence must be in every storefront footer.');
        $pass($settings['vat_confirmed'] === '1', 'VAT confirmed', 'The accountant has confirmed the VAT settings.', 'The accountant has not confirmed the VAT mode and the VAT on the delivery charge (Settings > Business: tick "The accountant has confirmed the VAT settings" when they have).');

        // ---------------------------------------------------------------- content pages
        $unreviewed = array_map(fn ($p) => $p->slug, app(ContentPages::class)->unreviewed());
        $pass($unreviewed === [], 'content pages', 'All content pages were edited and marked as reviewed by an Admin.', count($unreviewed).' content pages are still templates or unreviewed ('.implode(', ', $unreviewed).'): edit them and have an Admin mark them as reviewed (Settings > Content pages).');

        // ---------------------------------------------------------------- the editable storefront
        $sample = app(StorefrontContent::class)->isSample();
        $pass(! $sample, 'storefront content', 'The online store shows content the owner edited and published.', 'The online store still shows the SAMPLE starter content: edit it in the admin (Storefront > Home page, Header and footer) and Publish.');
        (string) config('store.revalidate_secret') !== ''
            ? $add('PASS', 'storefront refresh', 'Publishing refreshes the storefront at once (STOREFRONT_REVALIDATE_SECRET is set).')
            : $add('WARN', 'storefront refresh', 'STOREFRONT_REVALIDATE_SECRET is empty: a published storefront change shows up within about 10 seconds instead of at once (fine, but set it with REVALIDATE_SECRET in the storefront to make it instant).');

        // ---------------------------------------------------------------- medicine descriptions
        $cov = app(Monographs::class)->coverage();
        $cov['stocked'] === 0 || $cov['percent'] >= 80
            ? $add('PASS', 'medicine descriptions', $cov['stocked'] === 0 ? 'No stocked medicines yet.' : "{$cov['percent']}% of stocked medicines have a reviewed description.")
            : $add('WARN', 'medicine descriptions', "Only {$cov['percent']}% of stocked medicines ({$cov['reviewed']} of {$cov['stocked']}) have a reviewed description. Customers see facts only (brand, strength, pack, price) and Ask the pharmacist for the others. Have a pharmacist review the most important ones (Inventory > Medicine descriptions).");

        // ---------------------------------------------------------------- medicine photos (never a FAIL)
        $photos = app(ImageCoverage::class)->figures();
        if ($photos === null) {
            $add('WARN', 'photo coverage', 'The picture migration has not run on this database: run php artisan migrate (after a backup).');
        } elseif ($photos['stocked'] > 0 && $photos['stocked_percent'] < 80) {
            $add('WARN', 'photo coverage', "Only {$photos['stocked_percent']}% of stocked medicines ({$photos['stocked_with_photo']} of {$photos['stocked']}) have an approved photo ({$photos['catalogue_percent']}% of the catalogue); the others show a drawing for their dosage form. Take photos while receiving, or import pictures you have permission to use.");
        } else {
            $add('PASS', 'photo coverage', $photos['stocked'] === 0 ? 'No stocked medicines yet.' : "{$photos['stocked_percent']}% of stocked medicines have an approved photo ({$photos['catalogue_percent']}% of the catalogue).");
        }

        // ---------------------------------------------------------------- delivery
        $charges = app(DeliveryCharges::class);
        if ($charges->enabled()) {
            $zones = DeliveryZone::query()->with('partner')->where('is_active', true)->where('is_serviceable', true)->get();
            $usable = $zones->filter(fn ($z) => $z->partner?->is_active && $charges->rateOn($z) !== null);
            if ($zones->isEmpty()) {
                $add('FAIL', 'delivery', 'Delivery zones are enabled but there are no active zones: no order could be delivered.');
            } elseif ($usable->isEmpty()) {
                $add('FAIL', 'delivery', 'Delivery zones are enabled but no active zone has an active partner and a rate that has started: no order could be delivered.');
            } else {
                $add('PASS', 'delivery', $usable->count().' of '.$zones->count().' active zones can deliver.');
                foreach ($zones->diff($usable) as $z) {
                    $add('WARN', 'delivery zone', "Zone \"{$z->name}\" is active but has no active partner or no rate that has started: customers there are offered pickup only.");
                }
            }
            $charges->shopDistrictId() ? $add('PASS', 'shop district', 'The shop district is set.') : $add('WARN', 'shop district', "The shop's own district is not set (Settings > Branches): inside-city zones cannot be made.");
        } else {
            $add('PASS', 'delivery', 'Delivery zones are off: the flat delivery fee is used.');
        }

        // ---------------------------------------------------------------- controlled medicines and the catalogue
        $list = app(ControlledList::class)->status();
        $pass((bool) $list['official_loaded'], 'controlled list', "The controlled list has {$list['official_entries']} entries from an official source.", 'Controlled list not loaded from an official source. Load it (Admin > Inventory > Controlled List, marked official) before go-live.');

        $review = app(ControlledList::class)->reviewStatus();
        $pass(! $review['active'], 'catalogue review', 'No imported medicine is held back.', $review['message'].' Import the official list (Admin > Inventory > Controlled List, marked official) to lift the gate.');
        $pass($settings['catalogue_verified'] === '1', 'catalogue verified', 'The owner confirmed the catalogue is the verified list.', 'The catalogue is not confirmed as the verified list (the development test catalogue must be wiped and replaced: docs/go-live-checklist.md, then tick it in Settings > Business).');

        // ---------------------------------------------------------------- test / demo data
        $demoBatches = Batch::query()->whereIn('batch_no', array_map(fn ($k) => $k[2], PosDemoSeeder::batchKeys()))->whereHas('medicine', fn ($q) => $q->whereIn('name', array_map(fn ($k) => $k[0], PosDemoSeeder::batchKeys())))->count();
        $pass($demoBatches === 0, 'demo stock', 'No demo stock batches exist.', "$demoBatches demo stock batches (from pos:demo) exist: remove them before real sales (nothing here deletes them for you; ask for the cleanup step).");
        $demoZones = DeliveryZone::query()->where('name', 'like', 'SAMPLE%')->count();
        $pass($demoZones === 0, 'demo zones', 'No SAMPLE delivery zones exist.', "$demoZones SAMPLE delivery zones (from delivery:demo, not real prices) exist: delete them and enter the real zones and rates.");

        if ($settings['online_rx_enabled'] === '1') {
            $add('WARN', 'online prescriptions', 'online_rx_enabled is ON: confirm the DGDA rules first.');
        }

        return $out;
    }

    /**
     * The database account: a dedicated user (not root) with a strong password. Public so a test can feed it a MySQL-style connection.
     *
     * @param  array<string,mixed>  $db
     * @return list<array{level:string,check:string,message:string}>
     */
    public function databaseUserRows(array $db): array
    {
        $driver = (string) ($db['driver'] ?? '');
        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            return [['level' => 'FAIL', 'check' => 'database user', 'message' => "DB_CONNECTION is \"$driver\": production uses MySQL / MariaDB with a dedicated user."]];
        }
        $user = (string) ($db['username'] ?? '');
        $userOk = ! in_array(strtolower($user), ['root', ''], true);
        $pwOk = strlen((string) ($db['password'] ?? '')) >= 16;

        return [
            ['level' => $userOk ? 'PASS' : 'FAIL', 'check' => 'database user', 'message' => $userOk ? "The database user is \"$user\" (not root)." : 'The application connects as "'.($user ?: '(empty)').'": create a dedicated user with rights on this one database only (docs/deploy.md section 3).'],
            ['level' => $pwOk ? 'PASS' : 'FAIL', 'check' => 'database password', 'message' => $pwOk ? 'The database password is 16 or more characters.' : 'The database password is empty or shorter than 16 characters.'],
        ];
    }

    /** The provider's balance: the one read-only call to the outside, skipped with --no-network. @return array{level:string,check:string,message:string} */
    private function smsBalanceRow(): array
    {
        if ($this->skipNetwork) {
            return ['level' => 'WARN', 'check' => 'SMS balance', 'message' => 'Not checked (--no-network).'];
        }
        try {
            $balance = app(GatewayManager::class)->gateway()->balance();
        } catch (\Throwable $e) {
            return ['level' => 'FAIL', 'check' => 'SMS balance', 'message' => 'The provider could not be asked for the balance: '.SmsLog::safeError($e)];
        }
        if ($balance === null) {
            return ['level' => 'WARN', 'check' => 'SMS balance', 'message' => 'This provider has no balance call: look at its dashboard before launch and every week.'];
        }
        $low = (float) config('sms.low_balance');

        return $balance->amount >= $low
            ? ['level' => 'PASS', 'check' => 'SMS balance', 'message' => "The SMS balance is {$balance->amount} {$balance->unit} (alert below $low)."]
            : ['level' => 'FAIL', 'check' => 'SMS balance', 'message' => "The SMS balance is only {$balance->amount} {$balance->unit} (alert below $low): top it up, or codes stop arriving."];
    }

    public function handle(): int
    {
        $this->skipNetwork = (bool) $this->option('no-network');
        $rows = $this->checks();
        $this->table(['Result', 'Check', 'Details'], array_map(fn ($r) => [$r['level'], $r['check'], $r['message']], $rows));

        $fails = count(array_filter($rows, fn ($r) => $r['level'] === 'FAIL'));
        $warns = count(array_filter($rows, fn ($r) => $r['level'] === 'WARN'));
        $passes = count(array_filter($rows, fn ($r) => $r['level'] === 'PASS'));
        $this->line("PASS $passes · FAIL $fails · WARN $warns");
        $fails ? $this->components->error("$fails problems must be fixed before going live ($warns warnings).") : $this->components->info("No blocking problems ($warns warnings to review).");

        return $fails ? self::FAILURE : self::SUCCESS;
    }
}
