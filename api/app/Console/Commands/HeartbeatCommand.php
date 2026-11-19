<?php

namespace App\Console\Commands;

use App\Models\SmsMessage;
use App\Services\Ops\OpsStatus;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Once a day: collects a few facts about the server and, ONLY when HEARTBEAT_URL is set, sends them there.
 * With no URL it just prints them (nothing leaves the machine). The document holds no names, phone numbers, prescriptions or amounts.
 */
class HeartbeatCommand extends Command
{
    protected $signature = 'pharmaflow:heartbeat {--print : Only print the document, never send it}';

    protected $description = 'Record version, last sale, last backup, disk space and queue state; send to HEARTBEAT_URL if one is set';

    /** @return array<string,mixed> */
    public function document(OpsStatus $ops): array
    {
        $backup = $ops->lastBackupAt();

        return [
            'shop' => (string) config('app.name'),
            'sent_at' => now()->toIso8601String(),
            'version' => $ops->version(),
            'last_sale_at' => $ops->lastSaleAt(),
            'last_backup_at' => $backup ? date('c', $backup) : null,
            'backup_age_hours' => $backup ? round((time() - $backup) / 3600, 1) : null,
            'backup_ok' => $backup !== null && (time() - $backup) <= (int) config('monitoring.backup_max_age_hours') * 3600,
            'disk' => $ops->disk(),
            'queue' => $ops->queueState(),
            'database' => $ops->database(),
            'sms' => $this->smsCounts(),
        ];
    }

    /** SMS sent in the last 24 hours, by status: counts only, no numbers, no text. @return array<string,int> */
    private function smsCounts(): array
    {
        try {
            $rows = SmsMessage::query()->where('created_at', '>=', now()->subDay())->selectRaw('status, count(*) as n, sum(segments) as parts')->groupBy('status')->get();
        } catch (\Throwable) {
            return [];
        }
        $out = ['parts_24h' => (int) $rows->sum('parts')];
        foreach ($rows as $r) {
            $out[$r->status.'_24h'] = (int) $r->n;
        }

        return $out;
    }

    public function handle(OpsStatus $ops): int
    {
        $doc = $this->document($ops);
        $this->line((string) json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $url = (string) config('monitoring.heartbeat_url');
        if ($url === '' || $this->option('print')) {
            $this->components->info($url === '' ? 'HEARTBEAT_URL is not set: nothing was sent.' : 'Print only: nothing was sent.');

            return self::SUCCESS;
        }

        try {
            $res = Http::timeout((int) config('monitoring.heartbeat_timeout_seconds'))->acceptJson()->post($url, $doc);
            if (! $res->successful()) {
                $this->components->error('The heartbeat URL answered '.$res->status().'.');

                return self::FAILURE;
            }
        } catch (\Throwable $e) {
            $this->components->error('The heartbeat could not be sent: '.$e->getMessage());

            return self::FAILURE;
        }
        $this->components->info('Heartbeat sent.');

        return self::SUCCESS;
    }
}
