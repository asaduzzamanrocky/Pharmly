<?php

use App\Agents\AgentRegistry;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// The AI agents that run on a schedule (shop timezone). Needs `php artisan schedule:run` every minute
// (Windows Task Scheduler / cron, see docs/setup.md). They only propose; nothing happens without approval.
foreach (app(AgentRegistry::class)->all() as $key => $agent) {
    if ($agent->schedule() !== null && config("agents.enabled.$key", true)) {
        Schedule::command("agents:run $key")->cron($agent->schedule())->timezone(config('app.shop_timezone'))->withoutOverlapping();
    }
}

// Refill reminders go out once a day at 10:00 (opt-in customers only).
Schedule::command('reminders:send')->dailyAt('10:00')->timezone(config('app.shop_timezone'))->withoutOverlapping();
