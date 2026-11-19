<?php

namespace App\Services\Messaging\Sms;

use App\Models\SmsMessage;

/**
 * Applies a delivery report to the message row. The provider-specific part (how a report arrives: a callback URL or a status lookup, and what
 * its statuses are called) belongs to the gateway class; it translates to one of delivered / undelivered / failed and calls this.
 * A report can arrive twice or late: a final state is never overwritten by an earlier one.
 */
class SmsDeliveryReports
{
    private const RANK = [SmsMessage::QUEUED => 0, SmsMessage::SENT => 1, SmsMessage::UNDELIVERED => 2, SmsMessage::FAILED => 2, SmsMessage::DELIVERED => 3];

    /** @return bool true when a message was found and changed */
    public function apply(string $providerMessageId, string $status): bool
    {
        if (! isset(self::RANK[$status])) {
            return false;
        }
        $row = SmsMessage::query()->where('provider_message_id', $providerMessageId)->first();
        if (! $row || self::RANK[$status] <= self::RANK[$row->status]) {
            return false;
        }
        $row->forceFill(['status' => $status, 'delivered_at' => $status === SmsMessage::DELIVERED ? now() : $row->delivered_at])->save();

        return true;
    }
}
