<?php

namespace App\Console\Commands;

use App\Services\Ops\OpsAlerts;
use App\Services\Ops\OpsStatus;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Runs every ten minutes: backups too old, the queue stalled (worker silent, or a job waiting too long) and low disk space raise an alert.
 * The scheduler itself being dead cannot be seen from inside: watch GET /health or the heartbeat from outside for that.
 */
class OpsCheckCommand extends Command
{
    protected $signature = 'ops:check';

    protected $description = 'Check backups, the queue and disk space, and raise alerts';

    public function handle(OpsStatus $ops, OpsAlerts $alerts): int
    {
        $problems = [];

        if (config('backup.enabled')) {
            $age = ($at = $ops->lastBackupAt()) ? (time() - $at) / 3600 : null;
            $max = (int) config('monitoring.backup_max_age_hours');
            $problems['backup'] = $age === null ? 'No backup exists yet in the backup folder.' : ($age > $max ? 'The newest backup is '.round($age)." hours old (limit $max)." : null);
        }

        if (config('queue.default') !== 'sync') {
            $stall = (int) config('monitoring.queue_stall_minutes');
            $oldest = null;
            if (config('queue.default') === 'database') {
                try {
                    $oldest = DB::table(config('queue.connections.database.table', 'jobs'))->whereNull('reserved_at')->where('available_at', '<=', time())->min('available_at');
                } catch (\Throwable) {
                    $problems['queue'] = 'The queue table cannot be read.';
                }
            }
            if ($oldest !== null && time() - (int) $oldest > $stall * 60) {
                $problems['queue'] = 'A queued job has waited '.intdiv(time() - (int) $oldest, 60).' minutes: the queue worker is stopped or too slow.';
            } elseif (! isset($problems['queue']) && ! $ops->workerFresh()) {
                $problems['queue'] = 'The queue worker has not reported recently.';
            } else {
                $problems['queue'] ??= null;
            }
        }

        $disk = $ops->disk();
        $min = (float) config('monitoring.disk_min_free_percent');
        $problems['disk'] = $disk['free_percent'] !== null && $disk['free_percent'] < $min ? "Only {$disk['free_percent']}% ({$disk['free_gb']} GB) of the disk is free (limit $min%)." : null;

        $titles = ['backup' => 'Backups need attention', 'queue' => 'The queue is stalled', 'disk' => 'Disk space is low'];
        foreach ($problems as $key => $detail) {
            if ($detail === null) {
                $alerts->clear($key);
                $this->line("OK    $key");
            } else {
                $alerts->raise($key, $titles[$key], $detail);
                $this->line("ALERT $key: $detail");
            }
        }

        return array_filter($problems) ? self::FAILURE : self::SUCCESS;
    }
}
