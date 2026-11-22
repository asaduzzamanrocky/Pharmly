<?php

namespace App\Console\Commands;

use App\Models\Medicine;
use App\Models\User;
use App\Support\Demo;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;

class DemoSeedCommand extends Command
{
    protected $signature = 'demo:seed';

    protected $description = 'Build the fake demo pharmacy (demo mode and a *_demo database only; safe to run again: it does nothing when already seeded)';

    public function handle(): int
    {
        if (! Demo::enabled() || ! Demo::databaseIsDemo()) {
            $this->components->error('Refused: demo:seed runs only with DEMO_MODE=true and a database whose name ends in "_demo".');

            return self::FAILURE;
        }
        if (User::where('email', 'admin@demo.test')->exists() && Medicine::query()->exists()) {
            $this->components->info('The demo is already seeded. Use demo:reset to start again.');

            return self::SUCCESS;
        }

        $this->components->info('Seeding the demo pharmacy (fake data only)...');
        $this->call('db:seed', ['--class' => DemoSeeder::class, '--force' => true]);
        $this->components->info('Done. The logins are in '.config('demo.credentials_file'));

        return self::SUCCESS;
    }
}
