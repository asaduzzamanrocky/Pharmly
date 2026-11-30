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

// Nightly backup (database + private files) into BACKUP_PATH; keeps the newest BACKUP_KEEP.
if (config('backup.enabled')) {
    Schedule::command('backup:run')->dailyAt(config('backup.time'))->timezone(config('app.shop_timezone'))->withoutOverlapping();
}

// Daily: personal free text is removed from old audit entries, chat messages and closed agent tasks (rows are never deleted).
Schedule::command('privacy:scrub')->dailyAt('03:30')->timezone(config('app.shop_timezone'))->withoutOverlapping();

// Every minute: a timestamp that tells the preflight and /health that the scheduler is alive.
Schedule::command('pharmaflow:tick')->everyMinute();

// Every ten minutes: old backups, a stalled queue or low disk space raise an alert (log, and e-mail when ALERT_EMAIL is set).
Schedule::command('ops:check')->everyTenMinutes()->withoutOverlapping();

// Weekly: the newest backup is restored into a throwaway database to prove it works (a failure raises an alert).
if (config('backup.enabled')) {
    Schedule::command('backup:verify')->weeklyOn(5, '04:30')->timezone(config('app.shop_timezone'))->withoutOverlapping();
}

// Once a day: the heartbeat. It sends nothing unless HEARTBEAT_URL is set (off by default).
if (config('monitoring.heartbeat_url')) {
    Schedule::command('pharmaflow:heartbeat')->dailyAt(config('monitoring.heartbeat_time'))->timezone(config('app.shop_timezone'))->withoutOverlapping();
}

// Daily: bulk-upload previews that were never applied are deleted.
Schedule::command('images:clean-temp')->dailyAt('04:10')->withoutOverlapping();

// Demo mode only: the nightly reset (wipes the fake data and the uploads and builds the fake pharmacy again). DEMO_RESET_HOUR=-1 turns it off.
if (config('demo.enabled') && config('demo.reset_hour') >= 0) {
    Schedule::command('demo:reset')->dailyAt(sprintf('%02d:00', (int) config('demo.reset_hour')))->timezone(config('app.shop_timezone'))->withoutOverlapping();
}
