<?php

namespace App\Console\Commands;

use App\Models\SmsMessage;
use App\Services\Messaging\Sms\GatewayManager;
use App\Services\Messaging\Sms\QueuedMessageProvider;
use App\Services\Messaging\Sms\SmsLog;
use Illuminate\Console\Command;

/**
 * Sends ONE real SMS to the number you give. It is the go-live test of the SMS provider (docs/deploy.md section 14, step 1), run by a person on
 * purpose. Without --confirm it only shows what it would do. It refuses to run unless MESSAGE_DRIVER=sms and the gateway is configured.
 */
class SmsTestCommand extends Command
{
    protected $signature = 'sms:test {phone : YOUR OWN number} {--confirm : Really send (without it nothing is sent)}';

    protected $description = 'Send one real test SMS to your own number (only with --confirm)';

    public function handle(GatewayManager $gateways, QueuedMessageProvider $provider): int
    {
        $phone = (string) $this->argument('phone');
        $masked = SmsLog::maskPhone($phone);

        if (config('store.message_driver') !== 'sms') {
            $this->components->error('MESSAGE_DRIVER is not "sms": nothing can be sent. (The fake driver only writes to the log.)');

            return self::FAILURE;
        }
        if ($missing = $gateways->missing()) {
            $this->components->error('The SMS settings are incomplete: '.implode('; ', $missing));

            return self::FAILURE;
        }

        $text = 'PharmaFlow SMS test. If you can read this, SMS works.';
        if (! $this->option('confirm')) {
            $this->components->info("Dry run: would send ONE real SMS (1 part, English) to $masked through the \"".config('sms.gateway').'" gateway. Add --confirm to send it.');

            return self::SUCCESS;
        }

        config(['queue.default' => 'sync']);          // run it now, so the result is shown here
        $before = SmsMessage::max('id') ?? 0;
        try {
            $provider->send($phone, $text);
        } catch (\Throwable $e) {
            $this->components->error('The SMS could not be sent: '.SmsLog::safeError($e));

            return self::FAILURE;
        }
        $row = SmsMessage::where('id', '>', $before)->latest('id')->first();
        $this->line("Result for $masked: ".($row?->status ?? 'unknown').($row?->last_error ? ' ('.$row->last_error.')' : '').'. Check your phone.');

        return $row && in_array($row->status, [SmsMessage::SENT, SmsMessage::DELIVERED], true) ? self::SUCCESS : self::FAILURE;
    }
}
