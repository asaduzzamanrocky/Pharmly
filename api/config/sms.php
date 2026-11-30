<?php

/*
|--------------------------------------------------------------------------
| SMS sending (the real driver)
|--------------------------------------------------------------------------
| OFF by default: MESSAGE_DRIVER=fake only writes messages to the log. To send real SMS set MESSAGE_DRIVER=sms AND the values below in .env.
| Everything secret comes from .env; nothing here is a secret. The provider-specific part (endpoint, fields, authentication) is a gateway
| class written from the provider's official documentation; it reads only the values below.
*/
return [
    // Which gateway class to use (a key of App\Services\Messaging\Sms\GatewayManager::GATEWAYS). Empty = none written yet.
    'gateway' => env('SMS_GATEWAY'),
    'url' => env('SMS_API_URL'),
    'api_key' => env('SMS_API_KEY'),
    'sender_id' => env('SMS_SENDER_ID'),
    'timeout_seconds' => (int) env('SMS_TIMEOUT', 10),
    // Delivery-report callbacks (only for a gateway that implements ReportsDelivery): a long random secret (32+), e.g. openssl rand -hex 32.
    'report_token' => env('SMS_REPORT_TOKEN'),

    // Queue: how often a failed send is tried again, and how long to wait before each try (seconds).
    'tries' => 5,
    'backoff' => [10, 60, 300, 900],

    // Cost protection. A message to one phone number, from one address, and in total per day.
    'limits' => [
        'otp_per_phone_per_hour' => (int) env('SMS_OTP_PER_PHONE_HOUR', 5),
        'otp_per_phone_per_day' => (int) env('SMS_OTP_PER_PHONE_DAY', 10),
        'otp_per_ip_per_hour' => (int) env('SMS_OTP_PER_IP_HOUR', 20),
        'daily_cap' => (int) env('SMS_DAILY_CAP', 1000),   // all messages together; over it nothing is sent until tomorrow
    ],

    // Segment sizes. A message in Bangla (Unicode) holds 70 characters in one SMS, and 67 per part when it is longer;
    // a plain English one holds 160 / 153. Check these against the provider's own documentation.
    'segments' => [
        'gsm_single' => 160, 'gsm_multi' => 153,
        'ucs2_single' => 70, 'ucs2_multi' => 67,
    ],

    // The preflight fails when the provider reports less than this (in the provider's own unit, usually BDT).
    'low_balance' => (float) env('SMS_LOW_BALANCE', 200),
];
