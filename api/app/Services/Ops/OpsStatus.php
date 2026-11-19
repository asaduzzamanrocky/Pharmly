<?php

namespace App\Services\Ops;

use App\Models\Sale;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * What the shop's server is doing, as plain facts: used by GET /health, the heartbeat and the preflight.
 * Nothing here contains a customer, a prescription or an amount.
 */
class OpsStatus
{
    public const WORKER_KEY = 'ops.heartbeat.worker';

    public const SCHEDULER_KEY = 'ops.heartbeat.scheduler';

    public function version(): string
    {
        $file = base_path('VERSION');

        return is_file($file) ? trim((string) file_get_contents($file)) : (string) (config('app.version') ?: 'unknown');
    }

    public function database(): bool
    {
        try {
            DB::select('select 1');

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /** The queue backend answers (for the database queue: the jobs table can be read). */
    public function queueReachable(): bool
    {
        try {
            if (config('queue.default') === 'database') {
                DB::table(config('queue.connections.database.table', 'jobs'))->limit(1)->exists();
            }

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    public function storageWritable(): bool
    {
        try {
            $name = 'health-'.bin2hex(random_bytes(4)).'.tmp';
            Storage::disk('local')->put($name, 'ok');
            $ok = Storage::disk('local')->get($name) === 'ok';
            Storage::disk('local')->delete($name);

            return $ok;
        } catch (\Throwable) {
            return false;
        }
    }

    /** Seconds since the queue worker / scheduler last reported, or null if never. */
    public function ageOf(string $key): ?int
    {
        $at = Cache::get($key);

        return $at ? max(0, now()->timestamp - (int) $at) : null;
    }

    public function workerFresh(): bool
    {
        $age = $this->ageOf(self::WORKER_KEY);

        return $age !== null && $age <= (int) config('monitoring.stale_after_seconds');
    }

    public function schedulerFresh(): bool
    {
        $age = $this->ageOf(self::SCHEDULER_KEY);

        return $age !== null && $age <= (int) config('monitoring.stale_after_seconds');
    }

    /** The newest backup zip in BACKUP_PATH (a unix time), or null. */
    public function lastBackupAt(): ?int
    {
        $dir = (string) config('backup.path');
        if (! is_dir($dir)) {
            return null;
        }
        $newest = null;
        foreach (glob($dir.DIRECTORY_SEPARATOR.'pharmaflow_*.zip') ?: [] as $f) {
            $newest = max($newest ?? 0, (int) filemtime($f));
        }

        return $newest;
    }

    public function lastSaleAt(): ?string
    {
        try {
            $at = Sale::query()->max('created_at');

            return $at ? (string) $at : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return array{free_percent:float|null,free_gb:float|null} */
    public function disk(): array
    {
        $free = @disk_free_space(base_path());
        $total = @disk_total_space(base_path());
        if ($free === false || $total === false || ! $total) {
            return ['free_percent' => null, 'free_gb' => null];
        }

        return ['free_percent' => round($free / $total * 100, 1), 'free_gb' => round($free / 1024 ** 3, 1)];
    }

    /** @return array{pending:int|null,failed:int|null,worker_age_seconds:int|null,scheduler_age_seconds:int|null} */
    public function queueState(): array
    {
        $pending = $failed = null;
        try {
            if (config('queue.default') === 'database') {
                $pending = (int) DB::table(config('queue.connections.database.table', 'jobs'))->count();
            }
            $failed = (int) DB::table(config('queue.failed.table', 'failed_jobs'))->count();
        } catch (\Throwable) {
            // unreadable: reported as null
        }

        return ['pending' => $pending, 'failed' => $failed, 'worker_age_seconds' => $this->ageOf(self::WORKER_KEY), 'scheduler_age_seconds' => $this->ageOf(self::SCHEDULER_KEY)];
    }
}
