# Adding the SMS provider (connector template)

For the developer. Everything except the provider's own request format is built and tested: choosing the provider, a sender ID and a balance is the owner's job. **No provider is chosen and no real provider has ever been called.**

## What is already done

| Part | Where |
|---|---|
| The interface a provider class implements | `api/app/Services/Messaging/Sms/SmsGateway.php` |
| HTTP base class (retry rules, safe error texts) | `HttpSmsGateway.php`: no answer, 429 and 5xx are retried; other 4xx are not; your `accepted()` reads a 2xx answer (many providers answer 200 with an error code) |
| Delivery reports | implement `ReportsDelivery.php`; the route `GET|POST /api/webhooks/sms/delivery` answers 404 until the configured gateway implements it; states only move forward (`SmsDeliveryReports`) |
| A copyable example (not registered, so it can never send) | `TemplateSmsGateway.php`, tested by `api/tests/Feature/SmsConnectorTemplateTest.php` |
| Queue, 5 tries with back-off, encrypted job, masked logs | `SendSmsJob`, `QueuedMessageProvider`, `SmsLog` |
| Bangla segments | `SmsSegments`: any Bangla letter or the taka sign makes the whole message Unicode: 70 characters in one SMS, 67 per part when longer (English: 160 / 153). Check these sizes against the provider's documentation (`config/sms.php`) |
| Cost limits | per phone per hour (5) and day (10) for codes, per address per hour (20), a daily cap for everything (1000): `SMS_OTP_*`, `SMS_DAILY_CAP` |
| Fake gateway for tests | `api/tests/Support/ScriptedSmsGateway.php` (scripted answers, no network) |
| Checks before going live | `php artisan sms:estimate`, `php artisan sms:test <your number> --confirm` (one real message), preflight `SMS driver` and balance |

## Settings (.env only)

`MESSAGE_DRIVER=sms`, `SMS_GATEWAY=<name>`, `SMS_API_URL`, `SMS_API_KEY`, `SMS_SENDER_ID`, `SMS_TIMEOUT` (10), `SMS_REPORT_TOKEN` (32+ random characters, for delivery reports), `SMS_DAILY_CAP`, `SMS_LOW_BALANCE`.

## Steps once the provider's official API documentation is in hand

1. Copy `TemplateSmsGateway.php` to `<Provider>SmsGateway.php`. Replace `name()`, the request (URL path, fields, number format, the Unicode flag, authentication), `accepted()` (which codes are temporary and which permanent), `balance()` if there is a balance call, and the report check and status words. Use only what the documentation says.
2. Delivery reports: check the caller the way the provider documents it (secret in the callback URL, header, signature or their IP addresses). If the provider has no callbacks, remove `ReportsDelivery` (a status lookup can be a scheduled command later).
3. Register it: add `'<name>' => <Provider>SmsGateway::class` to `GatewayManager::GATEWAYS`.
4. Copy the template test, replace the faked answers with the examples from the provider's documentation, run `php artisan test`.
5. Put the settings in the server's `.env`, run `php artisan pharmaflow:preflight`, then `php artisan sms:estimate`.
6. Only when the owner says so: `php artisan sms:test <owner's number> --confirm`. Check the Bangla text on a real phone.

Rules every connector must keep: read settings only from `config('sms.*')`; never log or put into an exception a full phone number, a message text or a key.
