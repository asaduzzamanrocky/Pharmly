<?php

/*
| Online store: payment and courier drivers.
|
| Every gateway and courier driver talks to its SANDBOX only: the base URLs below are the
| providers' test environments and there is no switch for live ones. Going live is a separate,
| deliberate change (and needs the owner's approval, see docs/decisions.md).
| Drivers stay "not configured" until the keys are put in .env.
*/
return [
    'payments' => [
        'sslcommerz' => [
            'base_url' => 'https://sandbox.sslcommerz.com',
            'store_id' => env('SSLCOMMERZ_STORE_ID'),
            'store_password' => env('SSLCOMMERZ_STORE_PASSWORD'),
        ],
        'bkash' => [
            'base_url' => 'https://tokenized.sandbox.bka.sh/v1.2.0-beta',
            'app_key' => env('BKASH_APP_KEY'),
            'app_secret' => env('BKASH_APP_SECRET'),
            'username' => env('BKASH_USERNAME'),
            'password' => env('BKASH_PASSWORD'),
        ],
        'nagad' => [
            'base_url' => 'https://sandbox-ssl.mynagad.com/api/dfs',
            'merchant_id' => env('NAGAD_MERCHANT_ID'),
            'merchant_number' => env('NAGAD_MERCHANT_NUMBER'),
            'public_key' => env('NAGAD_PUBLIC_KEY'),     // Nagad's public key (PEM body)
            'private_key' => env('NAGAD_PRIVATE_KEY'),   // the merchant's private key (PEM body)
        ],
    ],

    'couriers' => [
        'default' => env('STORE_COURIER', 'manual'),
        'steadfast' => [
            'base_url' => 'https://portal.packzy.com/api/v1',
            'api_key' => env('STEADFAST_API_KEY'),
            'secret_key' => env('STEADFAST_SECRET_KEY'),
        ],
        'pathao' => [
            'base_url' => 'https://courier-api-sandbox.pathao.com',
            'client_id' => env('PATHAO_CLIENT_ID'),
            'client_secret' => env('PATHAO_CLIENT_SECRET'),
            'username' => env('PATHAO_USERNAME'),
            'password' => env('PATHAO_PASSWORD'),
            'store_id' => env('PATHAO_STORE_ID'),
        ],
        'redx' => [
            'base_url' => 'https://sandbox.redx.com.bd/v1.0.0-beta',
            'access_token' => env('REDX_ACCESS_TOKEN'),
        ],
    ],

    // Drivers that have really been run against the provider's sandbox. Empty: every gateway and courier driver is "unverified" (the admin says so).
    // Add a key here only after a documented sandbox run.
    'verified_drivers' => [],

    // Server-to-server payment notifications, OFF by default (docs/api.md "Payment webhooks"). Written from the providers' public documentation;
    // none has been tested against a live sandbox. Pathao, Steadfast, RedX and Nagad publish no webhook documentation, so none is built for them.
    'webhooks' => [
        'bkash' => [
            'enabled' => (bool) env('BKASH_WEBHOOK_ENABLED', false),
            'topic_arn' => env('BKASH_WEBHOOK_TOPIC_ARN'),      // required: the SNS topic bKash gives you; other topics are refused
            'max_age_minutes' => 24 * 60,
        ],
        'sslcommerz' => [
            'enabled' => (bool) env('SSLCOMMERZ_IPN_ENABLED', false),
            'allow_ips' => env('SSLCOMMERZ_IPN_IPS', '103.26.139.87'),     // the sandbox address SSLCommerz documents; empty = no address check
        ],
    ],

    // Who sends SMS (one-time codes). "fake" only writes the message to storage/logs/laravel.log.
    'message_driver' => env('MESSAGE_DRIVER', 'fake'),

    // Requests a minute per address for the public store API (the e2e tests raise it: every page they open counts).
    'rate_per_minute' => (int) env('STORE_RATE_PER_MINUTE', 120),

    // Where customers land after paying (the storefront).
    'storefront_url' => env('STOREFRONT_URL', 'http://localhost:3001'),

    // Shared secret the API sends to the storefront (POST /revalidate) when the storefront is published, so the change shows at once.
    // Empty = no call; the storefront then refreshes by itself within 10 seconds. The same value must be in the storefront's REVALIDATE_SECRET.
    'revalidate_secret' => env('STOREFRONT_REVALIDATE_SECRET', ''),

    // Where the API sends that refresh call. Empty = the storefront address above. The client demo sets it to the storefront's own local port, because the
    // public address sits behind a login gate.
    'revalidate_url' => env('STOREFRONT_REVALIDATE_URL', ''),
];
