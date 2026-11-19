<?php

namespace App\Services\Messaging\Sms;

use App\Jobs\SendSmsJob;
use App\Models\SmsMessage;
use App\Services\Messaging\MessageProvider;
use Illuminate\Support\Str;

/**
 * The real SMS driver as the rest of the system sees it (MESSAGE_DRIVER=sms): it counts the parts, checks the daily cost cap, writes the status
 * row (masked number, no text) and puts the send on the queue; the gateway class does the provider-specific call.
 */
class QueuedMessageProvider implements MessageProvider
{
    public function send(string $phone, string $message): void
    {
        $cap = (int) config('sms.limits.daily_cap');
        if ($cap > 0 && SmsMessage::query()->where('created_at', '>=', now()->startOfDay())->count() >= $cap) {
            throw new SmsLimitReached('The daily SMS cap of '.$cap.' was reached.');
        }

        $info = SmsSegments::analyse($message);
        $row = SmsMessage::create([
            'reference' => (string) Str::uuid(),
            'phone_masked' => SmsLog::maskPhone($phone),
            'phone_hash' => SmsLog::phoneHash($phone),
            'encoding' => $info['encoding'],
            'characters' => $info['characters'],
            'segments' => $info['segments'],
            'status' => SmsMessage::QUEUED,
        ]);

        SendSmsJob::dispatch($row->id, $phone, $message);
    }
}
