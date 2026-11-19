<?php

namespace Tests\Support;

use App\Services\Messaging\Sms\SmsBalance;
use App\Services\Messaging\Sms\SmsGateway;
use App\Services\Messaging\Sms\SmsPermanentException;
use App\Services\Messaging\Sms\SmsRequest;
use App\Services\Messaging\Sms\SmsResult;
use App\Services\Messaging\Sms\SmsTransientException;

/** A stand-in gateway for tests: it records what it was asked to send and fails on demand. It never touches the network. */
class ScriptedSmsGateway implements SmsGateway
{
    /** @var list<SmsRequest> */
    public static array $sent = [];

    /** @var list<string> what each next call does: 'ok', 'transient', 'permanent' (empty = ok) */
    public static array $script = [];

    public static ?SmsBalance $balance = null;

    public static ?\Throwable $balanceError = null;

    public static int $balanceCalls = 0;

    public static function reset(): void
    {
        self::$sent = [];
        self::$script = [];
        self::$balance = new SmsBalance(500.0, 'BDT');
        self::$balanceError = null;
        self::$balanceCalls = 0;
    }

    public function name(): string
    {
        return 'scripted';
    }

    public function send(SmsRequest $request): SmsResult
    {
        $step = array_shift(self::$script) ?? 'ok';
        self::$sent[] = $request;
        if ($step === 'transient') {
            throw new SmsTransientException('timeout talking to the provider (api_key=SECRET-KEY-123 phone 01712345678 code 482913)');
        }
        if ($step === 'permanent') {
            throw new SmsPermanentException('number 01712345678 rejected');
        }

        return new SmsResult('prov-'.count(self::$sent));
    }

    public function balance(): ?SmsBalance
    {
        self::$balanceCalls++;
        if (self::$balanceError) {
            throw self::$balanceError;
        }

        return self::$balance;
    }
}
