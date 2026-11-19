<?php

namespace App\Console\Commands;

use App\Services\AuditLogger;
use App\Services\AuditScrubber;
use App\Services\RetentionScrubber;
use Illuminate\Console\Command;

class PrivacyScrubCommand extends Command
{
    protected $signature = 'privacy:scrub {--dry-run : Count what would change, change nothing}';

    protected $description = 'Nightly: blank personal text in old audit entries, chat messages and closed agent tasks (rows are never deleted)';

    public function handle(AuditScrubber $audit, RetentionScrubber $retention): int
    {
        $dry = (bool) $this->option('dry-run');
        $a = $audit->run(null, $dry);
        $c = $retention->scrubChat(null, $dry);
        $t = $retention->scrubTasks(null, $dry);

        $this->components->info(sprintf(
            '%s: audit %d, chat messages %d (%d kept: prescription order waiting), tasks %d (%d kept).',
            $dry ? 'Dry run' : 'Done', $a['scrubbed'], $c['scrubbed'], $c['skipped'], $t['scrubbed'], $t['skipped'],
        ));

        if (! $dry && ($c['scrubbed'] > 0 || $t['scrubbed'] > 0)) {
            app(AuditLogger::class)->record(
                'privacy.scrubbed', null, null, "Personal text removed: {$c['scrubbed']} chat messages, {$t['scrubbed']} closed agent tasks",
                ['chat_messages' => $c['scrubbed'], 'agent_tasks' => $t['scrubbed'], 'chat_days' => $retention->chatDays(), 'task_days' => $retention->taskDays()], 'system',
            );
        }

        return self::SUCCESS;
    }
}
