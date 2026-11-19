<?php

namespace App\Console\Commands;

use App\Services\Messaging\Sms\SmsSegments;
use App\Support\Lang;
use Illuminate\Console\Command;

/**
 * Shows how many SMS parts each message the system sends costs, in English and in Bangla. Sends nothing and calls nothing.
 * A Bangla message is Unicode: 70 characters in one SMS, 67 per part after that, so the same sentence costs more parts than in English.
 */
class SmsEstimateCommand extends Command
{
    protected $signature = 'sms:estimate {text? : Check one text instead of the system messages}';

    protected $description = 'How many SMS parts (cost) each system message takes, in English and Bangla (read-only)';

    /** The messages the system sends, with sample values (the real ones are longer or shorter by a few characters). */
    private const TEMPLATES = [
        'verification code' => ['Your PharmaFlow verification code is :code. It expires in :minutes minutes. Do not share it.', ['code' => '123456', 'minutes' => 5]],
        'password reset code' => ['Your PharmaFlow password reset code is :code. It expires in :minutes minutes. Do not share it.', ['code' => '123456', 'minutes' => 5]],
        'medicine available' => [':shop: :medicine is now available. Please visit us or order online.', ['shop' => 'PharmaFlow Pharmacy', 'medicine' => 'Napa Extra 500 mg']],
        'refill reminder' => [':shop: it may be time to refill :medicines. Visit us or order online. Switch these reminders off any time in your online account.', ['shop' => 'PharmaFlow Pharmacy', 'medicines' => 'Napa Extra 500 mg, Seclo 20 mg']],
        'order received (chat)' => ['Your order :order has been received. We will let you know when it is ready.', ['order' => 'ON-20261120-000001']],
    ];

    public function handle(): int
    {
        if ($text = $this->argument('text')) {
            $i = SmsSegments::analyse($text);
            $this->line(sprintf('%s, %d characters, %d units, %d SMS part(s) (limit for one part: %d).', $i['encoding'], $i['characters'], $i['units'], $i['segments'], $i['single_limit']));

            return self::SUCCESS;
        }

        $rows = [];
        foreach (self::TEMPLATES as $label => [$text, $vars]) {
            foreach (['en', 'bn'] as $lang) {
                $translated = Lang::in((object) ['language' => $lang], fn () => __($text, $vars));
                $untranslated = $lang === 'bn' && $translated === strtr($text, array_combine(array_map(fn ($k) => ':'.$k, array_keys($vars)), array_map('strval', $vars)));
                $i = SmsSegments::analyse($translated);
                $rows[] = [$label, $lang.($untranslated ? ' (no Bangla yet)' : ''), $i['encoding'], $i['characters'], $i['segments']];
            }
        }
        $this->table(['Message', 'Language', 'Encoding', 'Characters', 'SMS parts'], $rows);
        $this->line('Cost risk: one Bangla (Unicode) SMS holds 70 characters, 67 per part when longer; English holds 160 / 153. A Bangla message of 140 characters is 3 parts, the same English text is 1. Keep Bangla messages short and check the provider\'s own price per part.');
        $this->line('Per day at the configured cap ('.config('sms.limits.daily_cap').' messages) the worst case is that many messages times the parts shown above.');

        return self::SUCCESS;
    }
}
