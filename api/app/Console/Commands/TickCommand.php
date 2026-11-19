<?php

namespace App\Console\Commands;

use App\Services\Ops\OpsStatus;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/** Runs every minute from the scheduler: its only job is to leave a timestamp, so the preflight and /health can tell the scheduler is alive. */
class TickCommand extends Command
{
    protected $signature = 'pharmaflow:tick';

    protected $description = 'Record that the scheduler is running (every minute)';

    public function handle(): int
    {
        Cache::put(OpsStatus::SCHEDULER_KEY, now()->timestamp, now()->addDay());

        return self::SUCCESS;
    }
}
