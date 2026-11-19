<?php

return [
    /*
    | Secret for the one-way labels that replace phone numbers when old chat messages are scrubbed (HMAC-SHA256).
    | It is its own secret: not the APP_KEY, and never stored in the database. Without it the chat scrub refuses to run, because a plain
    | hash of a phone number can be reversed by trying every number. Use 32 or more random characters, for example:
    |   php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
    | Keep it safe and do not change it later: a new key gives the same sender a different label.
    */
    'hash_key' => env('PRIVACY_HASH_KEY'),
];
