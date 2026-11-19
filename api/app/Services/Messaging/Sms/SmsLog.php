<?php

namespace App\Services\Messaging\Sms;

/** What may be written to a log or an error message about an SMS: never a full phone number and never a code. */
final class SmsLog
{
    /** 01712345678 -> 01712*****78 (the first five and last two digits). */
    public static function maskPhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (strlen($digits) <= 7) {
            return str_repeat('*', strlen($digits));
        }

        return substr($digits, 0, 5).str_repeat('*', strlen($digits) - 7).substr($digits, -2);
    }

    /** A keyed one-way label for the phone, so the same number can be found again without storing it. */
    public static function phoneHash(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        return hash_hmac('sha256', substr($digits, -10), (string) config('app.key'));
    }

    /** Every run of 4 or more digits becomes ****: an OTP, a phone number or an order number never reaches a log. */
    public static function maskText(string $text): string
    {
        return (string) preg_replace('/\d{4,}/', '****', $text);
    }

    /** An error message that is safe to store: no digits runs, no URLs with keys, cut short. */
    public static function safeError(\Throwable $e): string
    {
        $msg = $e->getMessage();
        // the configured secrets themselves, wherever a provider's error text repeats them
        foreach (array_filter([(string) config('sms.api_key'), (string) config('sms.url')], fn ($v) => strlen($v) >= 6) as $secret) {
            $msg = str_replace($secret, '***', $msg);
        }
        $msg = self::maskText($msg);
        $msg = (string) preg_replace('~(?i)(api[_-]?key|token|secret|password|authorization)\s*[=:]\s*\S+~', '$1=***', $msg);

        return mb_substr(class_basename($e).': '.$msg, 0, 240);
    }
}
