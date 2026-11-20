<?php

namespace App\Services\Store;

use App\Models\RefillReminder;
use App\Services\AuditLogger;
use App\Services\BusinessSettings;
use App\Services\ControlledList;
use App\Services\Messaging\MessageProvider;
use App\Services\ShopIdentity;
use App\Support\Lang;

/**
 * Sends the refill reminders that are due: a customer who opted in gets ONE message a day listing the medicines they asked to be
 * reminded about. The text says only that it is time to refill; it never contains dosing or other medical advice. Messages go
 * through MessageProvider (the fake driver only logs).
 */
class RefillReminderService
{
    public function __construct(private MessageProvider $messages, private BusinessSettings $settings, private AuditLogger $audit) {}

    /** @return int how many messages were sent */
    public function sendDue(): int
    {
        $today = now(config('app.shop_timezone'))->toDateString();
        $shop = $this->settings->all();
        $core = app(ShopIdentity::class)->core();      // the shop's name and phone come from Shop identity
        $shop['shop_name'] = $core['name'];
        $shop['shop_phone'] = $core['phone'];

        $due = RefillReminder::query()->with(['account', 'medicine'])->where('active', true)->whereDate('next_due_date', '<=', $today)
            ->whereHas('account', fn ($q) => $q->where('reminders_opt_in', true)->whereNotNull('phone_verified_at'))
            ->whereHas('medicine', fn ($q) => app(ControlledList::class)->whereVisibleOnline($q->where('is_active', true)))
            ->get()->groupBy('store_account_id');

        $sent = 0;
        foreach ($due as $reminders) {
            $account = $reminders->first()->account;
            $names = $reminders->map(fn ($r) => trim($r->medicine->name.' '.$r->medicine->strength))->implode(', ');

            $text = Lang::in($account, fn () => $shop['shop_phone']
                ? __(':shop: it may be time to refill :medicines. Visit us or order online or call :phone. Switch these reminders off any time in your online account.', ['shop' => $shop['shop_name'], 'medicines' => $names, 'phone' => $shop['shop_phone']])
                : __(':shop: it may be time to refill :medicines. Visit us or order online. Switch these reminders off any time in your online account.', ['shop' => $shop['shop_name'], 'medicines' => $names]));

            try {
                $this->messages->send($account->phone, $text);
            } catch (\Throwable $e) {
                report($e);

                continue;     // not sent: it stays due and is tried again tomorrow
            }

            foreach ($reminders as $r) {
                $r->update(['last_sent_at' => now(), 'next_due_date' => now(config('app.shop_timezone'))->addDays($r->interval_days)->toDateString()]);
            }
            $this->audit->record('reminder.sent', null, $account, 'Refill reminder sent', ['medicines' => $reminders->count()], 'system');
            $sent++;
        }

        return $sent;
    }
}
