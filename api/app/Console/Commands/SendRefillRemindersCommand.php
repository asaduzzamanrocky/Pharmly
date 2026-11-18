<?php

namespace App\Console\Commands;

use App\Services\Store\RefillReminderService;
use Illuminate\Console\Command;

class SendRefillRemindersCommand extends Command
{
    protected $signature = 'reminders:send';

    protected $description = 'Send the refill reminders that are due (opt-in customers only; the fake message driver just logs them)';

    public function handle(RefillReminderService $service): int
    {
        $this->components->info($service->sendDue().' reminder message(s) sent.');

        return self::SUCCESS;
    }
}
