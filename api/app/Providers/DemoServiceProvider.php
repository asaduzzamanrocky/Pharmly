<?php

namespace App\Providers;

use App\Support\Demo;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\ServiceProvider;

/**
 * Demo mode guards (DEMO_MODE=true, docs/demo-windows.md). Nothing here does anything when the switch is off.
 *
 * - Every driver is the fake or the manual one and cannot be changed from the admin (there is no admin screen for drivers; the env is overridden here too).
 * - Outbound HTTP to anything but this PC throws, so no SMS, e-mail API, payment, courier, chat or AI request can leave the machine.
 * - Commands that bring real data in or call a real service refuse to run.
 */
class DemoServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        if (! Demo::enabled()) {
            return;
        }

        config([
            'store.message_driver' => 'fake',
            'agents.driver' => 'fake',
            'agents.channels.driver' => 'fake',
            'store.couriers.default' => 'manual',
            'mail.default' => 'log',
            'store.webhooks.bkash.enabled' => false,
            'store.webhooks.sslcommerz.enabled' => false,
        ]);
        // No gateway or courier can have keys in a demo: blank every credential (the base URLs stay as they are, they are never called).
        foreach (['store.payments', 'store.couriers'] as $group) {
            foreach ((array) config($group) as $name => $settings) {
                if (is_array($settings)) {
                    foreach ($settings as $key => $value) {
                        if ($key !== 'base_url') {
                            config(["$group.$name.$key" => null]);
                        }
                    }
                }
            }
        }
    }

    public function boot(): void
    {
        if (! Demo::enabled()) {
            return;
        }

        // A safety net: demo mode on a database that is not called *_demo can never start (it could be the development database).
        if (! Demo::databaseIsDemo()) {
            throw new \RuntimeException('DEMO_MODE is on but the database is not called something_demo. Refusing to start so the development database is never touched.');
        }

        // Only this PC may be called: the storefront refresh ping, nothing else.
        Http::globalRequestMiddleware(function ($request) {
            $host = strtolower((string) parse_url((string) $request->getUri(), PHP_URL_HOST));
            if (! in_array($host, ['127.0.0.1', 'localhost', '::1', '[::1]'], true)) {
                throw new ConnectionException('Demo mode: outgoing requests to '.$host.' are blocked.');
            }

            return $request;
        });

        Event::listen(CommandStarting::class, function (CommandStarting $event) {
            if (in_array($event->command, Demo::BLOCKED_COMMANDS, true)) {
                throw new \RuntimeException("Demo mode: '{$event->command}' is blocked (it would bring in real data or call a real service).");
            }
        });
    }
}
