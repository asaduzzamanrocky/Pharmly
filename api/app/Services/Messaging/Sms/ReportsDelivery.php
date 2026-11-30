<?php

namespace App\Services\Messaging\Sms;

use Illuminate\Http\Request;

/**
 * Optional for a gateway whose provider CALLS US BACK with delivery reports (POST or GET /api/webhooks/sms/delivery; the route answers 404
 * for a gateway that does not implement this). Check the caller first, as the provider's documentation says (a shared secret in the callback
 * address, a header, a signature, or their IP addresses); then translate their states.
 */
interface ReportsDelivery
{
    public function reportsAreAuthentic(Request $request): bool;

    /** @return list<array{id:string,status:string}> id = our provider message id; status = App\Models\SmsMessage::DELIVERED | UNDELIVERED | FAILED */
    public function parseReports(Request $request): array;
}
