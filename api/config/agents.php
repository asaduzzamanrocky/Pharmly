<?php

/*
| AI agents. Agents PROPOSE; people approve (see AGENTS.md section 6).
|
| The default driver is "fake": no network, no key, no cost. The "anthropic" driver calls the Claude API and
| needs ANTHROPIC_API_KEY and CLAUDE_MODEL in .env (the model name is never hard-coded). Keys stay empty in
| .env.example; nothing in the build or the tests calls the real API.
*/
return [
    'driver' => env('AGENTS_DRIVER', 'fake'),

    'anthropic' => [
        'api_key' => env('ANTHROPIC_API_KEY'),
        'model' => env('CLAUDE_MODEL'),
        'base_url' => 'https://api.anthropic.com',
        'version' => '2023-06-01',
        'max_tokens' => (int) env('CLAUDE_MAX_TOKENS', 1024),
    ],

    // US dollars per million tokens, for the cost written to the audit log. Set them to the model's real prices.
    'price_per_million' => [
        'input' => (float) env('CLAUDE_PRICE_INPUT', 0),
        'output' => (float) env('CLAUDE_PRICE_OUTPUT', 0),
    ],

    // Reading a prescription means sending the image to the Claude API. Off until the owner decides it is acceptable.
    'prescription_reader' => (bool) env('AGENT_RX_READER', false),

    // Most tool calls one conversation may make, so a confused model cannot loop.
    'max_tool_rounds' => 5,

    // Agents that run on a schedule can be switched off here.
    'enabled' => [
        'reorder' => true,
        'expiry' => true,
        'weekly_report' => true,
    ],

    // Chat channels (WhatsApp Cloud API, Messenger). "fake" only logs outgoing messages.
    'channels' => [
        'driver' => env('CHAT_CHANNEL_DRIVER', 'fake'),
        'whatsapp' => [
            'token' => env('WHATSAPP_TOKEN'),
            'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
            'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),
            'app_secret' => env('WHATSAPP_APP_SECRET'),
        ],
        'messenger' => [
            'page_token' => env('MESSENGER_PAGE_TOKEN'),
            'verify_token' => env('MESSENGER_VERIFY_TOKEN'),
            'app_secret' => env('MESSENGER_APP_SECRET'),
        ],
    ],
];
