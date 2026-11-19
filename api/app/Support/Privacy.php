<?php

namespace App\Support;

/** Removes personal details (phone numbers, e-mail addresses) from free text and from nested data. */
final class Privacy
{
    /** Keys whose text is personal free text (customer chat, patient details, notes): replaced as a whole. */
    public const PERSONAL_KEYS = ['prompt', 'result', 'message', 'text', 'body', 'note', 'notes', 'patient', 'patient_name', 'patient_phone', 'phone', 'sender', 'email', 'recipient', 'address'];

    /** Keys that are never touched: the record of what was changed, from what to what. */
    public const KEEP_KEYS = ['changes', 'before', 'after'];

    /**
     * The label that replaces a chat sender (a phone number) once the messages are scrubbed: HMAC-SHA256 with the secret
     * PRIVACY_HASH_KEY. The same sender always gets the same label, but without the key nobody can work the number out
     * (a plain hash could be reversed by trying all Bangladesh phone numbers).
     */
    public static function senderLabel(string $channel, string $sender): string
    {
        return 'anon-'.substr(hash_hmac('sha256', $channel.'|'.$sender, self::hashKey()), 0, 16);
    }

    /** The secret, or an exception that says how to set it. It must not be the APP_KEY and must be long enough. */
    public static function hashKey(): string
    {
        $key = (string) config('privacy.hash_key');
        if (strlen($key) < 32) {
            throw new \RuntimeException('PRIVACY_HASH_KEY is not set (or shorter than 32 characters) in .env, so chat senders cannot be anonymised safely. Set it and run the job again.');
        }
        if (hash_equals((string) config('app.key'), $key)) {
            throw new \RuntimeException('PRIVACY_HASH_KEY must be its own secret, not the same value as APP_KEY.');
        }

        return $key;
    }

    public static function mask(?string $text): ?string
    {
        if ($text === null || $text === '') {
            return $text;
        }
        $text = preg_replace('/[\w.+\-]+@[\w\-]+\.[\w.\-]+/u', '[email]', $text) ?? $text;
        // Bangladesh mobile numbers in any common writing (01712345678, +880 1712-345678, 8801712345678) and any other long digit run.
        $text = preg_replace('/(?<!\d)(?:\+?880|0)[\s\-]?1[3-9](?:[\s\-]?\d){8}(?!\d)/', '[phone]', $text) ?? $text;

        return preg_replace('/(?<!\d)\+?\d(?:[\s\-]?\d){8,14}(?!\d)/', '[phone]', $text) ?? $text;
    }

    /**
     * @param  mixed  $value  nested arrays / scalars from an audit row's meta
     * @return mixed same shape, with personal text removed
     */
    public static function scrub(mixed $value, ?string $key = null, ?array $personalKeys = null): mixed
    {
        $personalKeys ??= self::PERSONAL_KEYS;
        if ($key !== null && in_array($key, self::KEEP_KEYS, true)) {
            return $value;
        }
        if (is_array($value)) {
            $out = [];
            foreach ($value as $k => $v) {
                // A list under a personal key (e.g. the lines of `display`) is personal as a whole.
                $out[$k] = self::scrub($v, is_string($k) ? $k : (is_string($key) && in_array($key, $personalKeys, true) ? $key : null), $personalKeys);
            }

            return $out;
        }
        if (is_string($value)) {
            return $key !== null && in_array($key, $personalKeys, true) ? '[removed]' : self::mask($value);
        }

        return $value;
    }
}
