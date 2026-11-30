<?php

namespace App\Services\Ops;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Tells someone when the server needs attention: always in the log, and by e-mail when ALERT_EMAIL is set (with the default mail driver "log"
 * nothing leaves the machine). The same problem is repeated at most once every few hours. Messages hold no names, phones or amounts.
 */
class OpsAlerts
{
    /** @return bool true when it was sent now (false = already raised recently) */
    public function raise(string $key, string $title, string $detail): bool
    {
        if (! Cache::add('ops.alert.'.$key, time(), (int) config('monitoring.alert_repeat_hours') * 3600)) {
            return false;
        }
        Log::critical("ALERT $title: $detail");
        $to = trim((string) config('monitoring.alert_email'));
        if ($to !== '') {
            try {
                Mail::raw("$title\n\n$detail\n\nServer: ".config('app.url')."\nTime (UTC): ".now()->toDateTimeString(), fn ($m) => $m->to($to)->subject('[Pharmacy server] '.$title));
            } catch (\Throwable $e) {
                Log::error('The alert e-mail could not be sent: '.$e->getMessage());
            }
        }

        return true;
    }

    /** The problem is gone: the next time it happens it is reported again at once. */
    public function clear(string $key): void
    {
        Cache::forget('ops.alert.'.$key);
    }
}
