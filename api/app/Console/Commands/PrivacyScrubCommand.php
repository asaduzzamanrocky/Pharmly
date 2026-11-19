<?php

namespace App\Console\Commands;

use App\Services\AuditLogger;
use App\Services\AuditScrubber;
use App\Services\RetentionScrubber;
use Carbon\Carbon;
use Illuminate\Console\Command;

class PrivacyScrubCommand extends Command
{
    protected $signature = 'privacy:scrub
        {--dry-run : Report what would change (rows per table and masked examples) and change nothing}
        {--as-of= : With --dry-run only: pretend it is this date (YYYY-MM-DD) to see what would be scrubbed later}';

    protected $description = 'Nightly: blank personal text in old audit entries, chat messages and closed agent tasks (rows are never deleted)';

    public function handle(AuditScrubber $audit, RetentionScrubber $retention): int
    {
        $dry = (bool) $this->option('dry-run');
        $now = null;
        if ($this->option('as-of') !== null) {
            if (! $dry) {
                $this->components->error('--as-of can only be used with --dry-run.');

                return self::FAILURE;
            }
            $now = Carbon::parse($this->option('as-of'), config('app.shop_timezone'));
        }

        $r = $retention->scrubRequests(null, $dry, $now);
        $a = $audit->run(null, $dry, $now);
        $t = $retention->scrubTasks(null, $dry, $now);
        $failed = false;
        try {
            $c = $retention->scrubChat(null, $dry, $now);
        } catch (\RuntimeException $e) {
            // Without the secret key the chat senders cannot be anonymised safely: nothing is changed in chat_messages.
            $this->components->error($e->getMessage());
            $c = ['cutoff' => '-', 'checked' => 0, 'scrubbed' => 0, 'skipped' => 0, 'examples' => []];
            $failed = true;
        }

        $this->components->info(($dry ? 'Dry run, nothing was changed' : 'Done').($now ? ' (as if today were '.$now->toDateString().')' : '').'.');
        $this->table(['Table', 'Rows older than the setting', 'Would change / changed', 'Kept (still needed)'], [
            ['audit_logs', $a['checked'], $a['scrubbed'], '-'],
            ['chat_messages', $c['checked'], $c['scrubbed'], $c['skipped']],
            ['agent_tasks', $t['checked'], $t['scrubbed'], $t['skipped']],
            ['medicine_requests (closed)', $r['checked'], $r['scrubbed'], '- (open ones are never touched)'],
        ]);

        if ($dry) {
            foreach (['audit_logs' => $a['examples'], 'chat_messages' => $c['examples'], 'agent_tasks' => $t['examples'], 'medicine_requests' => $r['examples']] as $table => $examples) {
                $this->line("<fg=cyan>$table</> masked examples (".count($examples).' shown):');
                foreach ($examples as $example) {
                    $this->line('  '.json_encode($example, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                }
                if ($examples === []) {
                    $this->line('  (none)');
                }
            }
        }

        if (! $dry && ($c['scrubbed'] > 0 || $t['scrubbed'] > 0 || $r['scrubbed'] > 0)) {
            app(AuditLogger::class)->record(
                'privacy.scrubbed', null, null, "Personal text removed: {$c['scrubbed']} chat messages, {$t['scrubbed']} closed agent tasks, {$r['scrubbed']} closed medicine requests",
                ['chat_messages' => $c['scrubbed'], 'agent_tasks' => $t['scrubbed'], 'medicine_requests' => $r['scrubbed'], 'request_days' => $retention->requestDays(), 'chat_days' => $retention->chatDays(), 'task_days' => $retention->taskDays()], 'system',
            );
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
