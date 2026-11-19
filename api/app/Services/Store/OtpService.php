<?php

namespace App\Services\Store;

use App\Services\Messaging\MessageProvider;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * One-time codes sent by SMS (through MessageProvider; the fake driver writes them to the Laravel log).
 *
 * - 6 digits, valid for 5 minutes, at most 5 wrong tries, then the code is burnt;
 * - a code works once; asking for a new one cancels the older ones;
 * - at most 3 codes per phone number and purpose in 10 minutes;
 * - only a keyed hash of the code is stored.
 */
class OtpService
{
    public const TTL_MINUTES = 5;

    public const MAX_TRIES = 5;

    public const MAX_SENDS = 3;

    public const SEND_WINDOW_MINUTES = 10;

    public function __construct(private MessageProvider $messages) {}

    private function hash(string $phone, string $purpose, string $code): string
    {
        return hash_hmac('sha256', "$phone|$purpose|$code", (string) config('app.key'));
    }

    /** Send a fresh code. Refused (422) when too many were asked for. */
    public function issue(string $phone, string $purpose): void
    {
        $recent = DB::table('phone_verifications')
            ->where('phone', $phone)->where('purpose', $purpose)
            ->where('created_at', '>=', now()->subMinutes(self::SEND_WINDOW_MINUTES))
            ->count();

        if ($recent >= self::MAX_SENDS) {
            throw ValidationException::withMessages(['phone' => __('Too many codes were requested. Please wait a few minutes and try again.')]);
        }

        // Older codes for this phone and purpose stop working.
        DB::table('phone_verifications')->where('phone', $phone)->where('purpose', $purpose)->whereNull('consumed_at')->update(['consumed_at' => now()]);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        DB::table('phone_verifications')->insert([
            'phone' => $phone,
            'purpose' => $purpose,
            'code_hash' => $this->hash($phone, $purpose, $code),
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
            'attempts' => 0,
            'created_at' => now(),
        ]);

        $text = $purpose === 'reset'
            ? __('Your PharmaFlow password reset code is :code. It expires in :minutes minutes. Do not share it.', ['code' => $code, 'minutes' => self::TTL_MINUTES])
            : __('Your PharmaFlow verification code is :code. It expires in :minutes minutes. Do not share it.', ['code' => $code, 'minutes' => self::TTL_MINUTES]);
        $this->messages->send($phone, $text);
    }

    /** True when the code is right; the code is used up. False for wrong, expired or burnt codes. */
    public function verify(string $phone, string $purpose, string $code): bool
    {
        return DB::transaction(function () use ($phone, $purpose, $code) {
            $row = DB::table('phone_verifications')
                ->where('phone', $phone)->where('purpose', $purpose)
                ->whereNull('consumed_at')->where('expires_at', '>', now())
                ->orderByDesc('id')->lockForUpdate()->first();

            if (! $row) {
                return false;
            }

            if (hash_equals($row->code_hash, $this->hash($phone, $purpose, trim($code)))) {
                DB::table('phone_verifications')->where('id', $row->id)->update(['consumed_at' => now()]);

                return true;
            }

            $attempts = $row->attempts + 1;
            DB::table('phone_verifications')->where('id', $row->id)->update([
                'attempts' => $attempts,
                'consumed_at' => $attempts >= self::MAX_TRIES ? now() : null,   // too many wrong tries burn the code
            ]);

            return false;
        });
    }
}
