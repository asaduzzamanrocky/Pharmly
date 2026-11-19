<?php

namespace App\Jobs;

use App\Models\SmsMessage;
use App\Services\Messaging\Sms\GatewayManager;
use App\Services\Messaging\Sms\SmsLog;
use App\Services\Messaging\Sms\SmsPermanentException;
use App\Services\Messaging\Sms\SmsRequest;
use App\Services\Messaging\Sms\SmsTransientException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Sends one SMS through the gateway. The job is ENCRYPTED in the queue table (it carries the phone number and the text, which holds a code), is
 * tried again with a growing pause when the failure is temporary, and stops at once when it is permanent. Logs get only the masked number.
 */
class SendSmsJob implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 30;

    public function __construct(public int $messageId, private string $phone, private string $text)
    {
        $this->tries = (int) config('sms.tries');
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return array_map('intval', (array) config('sms.backoff'));
    }

    public function handle(GatewayManager $gateways): void
    {
        $row = SmsMessage::find($this->messageId);
        if (! $row || in_array($row->status, [SmsMessage::SENT, SmsMessage::DELIVERED, SmsMessage::FAILED], true)) {
            return;   // already done (a retry after a successful send must never send twice)
        }

        $gateway = $gateways->gateway();
        $row->forceFill(['attempts' => $row->attempts + 1, 'gateway' => $gateway->name()])->save();

        try {
            $result = $gateway->send(new SmsRequest($this->phone, $this->text, $row->reference));
        } catch (SmsPermanentException $e) {
            $row->forceFill(['status' => SmsMessage::FAILED, 'last_error' => SmsLog::safeError($e)])->save();
            Log::warning('SMS failed permanently', ['sms' => $row->id, 'to' => $row->phone_masked, 'error' => SmsLog::safeError($e)]);
            $this->fail(new SmsPermanentException(SmsLog::safeError($e)));     // the worker reports this one: it must be as clean as the log line above

            return;
        } catch (SmsTransientException $e) {
            $row->forceFill(['last_error' => SmsLog::safeError($e)])->save();
            Log::notice('SMS try failed, will retry', ['sms' => $row->id, 'to' => $row->phone_masked, 'attempt' => $row->attempts, 'error' => SmsLog::safeError($e)]);

            throw new SmsTransientException(SmsLog::safeError($e));     // the queue puts it back after the backoff; the worker logs THIS message, so it is the masked one
        }

        $row->forceFill(['status' => SmsMessage::SENT, 'provider_message_id' => $result->providerMessageId, 'sent_at' => now(), 'last_error' => null])->save();
    }

    /** After the last try (or a permanent failure): the row says failed. */
    public function failed(\Throwable $e): void
    {
        SmsMessage::query()->whereKey($this->messageId)->whereNotIn('status', [SmsMessage::SENT, SmsMessage::DELIVERED])
            ->update(['status' => SmsMessage::FAILED, 'last_error' => SmsLog::safeError($e)]);
    }
}
