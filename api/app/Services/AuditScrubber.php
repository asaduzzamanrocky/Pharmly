<?php

namespace App\Services;

use App\Support\Privacy;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Keeps the audit log useful but not a store of personal data. Rows older than `audit_retention_days` (never less than 90)
 * lose personal free text (customer chat, phone numbers, e-mail addresses, notes). The rows themselves are NEVER deleted:
 * who, what, when and the old / new values stay. Only the audit_logs table is touched: never sales, returns, payments,
 * stock movements or the controlled drug register.
 */
class AuditScrubber
{
    public const MIN_DAYS = 90;

    public function __construct(private BusinessSettings $settings) {}

    public function retentionDays(): int
    {
        return max(self::MIN_DAYS, (int) $this->settings->all()['audit_retention_days']);
    }

    /**
     * @param  Carbon|null  $now  only for a dry run: pretend it is this day, to see what would be scrubbed later
     * @return array{cutoff:string,checked:int,scrubbed:int,examples:array<int,array<string,mixed>>}
     */
    public function run(?int $days = null, bool $dryRun = false, ?Carbon $now = null): array
    {
        $days = max(self::MIN_DAYS, $days ?? $this->retentionDays());
        $cutoff = ($now ?? now())->copy()->subDays($days);
        $checked = 0;
        $scrubbed = 0;
        $examples = [];

        DB::table('audit_logs')->where('created_at', '<', $cutoff->copy()->utc())->whereNull('scrubbed_at')->orderBy('id')
            ->chunkById(500, function ($rows) use (&$checked, &$scrubbed, &$examples, $dryRun) {
                foreach ($rows as $row) {
                    $checked++;
                    $description = Privacy::mask($row->description);
                    $meta = $row->meta === null ? null : Privacy::scrub(json_decode($row->meta, true));
                    $newMeta = $meta === null ? null : json_encode($meta, JSON_UNESCAPED_UNICODE);

                    if ($description !== $row->description || $newMeta !== $row->meta) {
                        $scrubbed++;
                        // Examples show the text AFTER masking, so a report never repeats the personal data it removes.
                        if ($dryRun && count($examples) < RetentionScrubber::EXAMPLES) {
                            $examples[] = ['id' => $row->id, 'action' => $row->action, 'description' => $description, 'meta' => $newMeta === null ? null : mb_substr($newMeta, 0, 160)];
                        }
                    }
                    if (! $dryRun) {
                        // A plain query on purpose: the model refuses every update. Who / what / when / old / new are not written to.
                        DB::table('audit_logs')->where('id', $row->id)->update(['description' => $description, 'meta' => $newMeta, 'scrubbed_at' => now()]);
                    }
                }
            });

        if (! $dryRun && $scrubbed > 0) {
            app(AuditLogger::class)->record('audit.scrubbed', null, null, "Personal free text removed from $scrubbed audit entries older than $days days", ['days' => $days, 'entries' => $scrubbed], 'system');
        }

        return ['cutoff' => $cutoff->toDateString(), 'checked' => $checked, 'scrubbed' => $scrubbed, 'examples' => $examples];
    }
}
