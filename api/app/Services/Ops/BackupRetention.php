<?php

namespace App\Services\Ops;

use Carbon\Carbon;

/**
 * The tiered retention rule for backup zips named pharmaflow_YYYY-MM-DD_HHMMSS.zip: keep the NEWEST backup of each of the latest N days, N weeks
 * (ISO weeks) and N months; everything else may be deleted. A file whose name has no timestamp is never touched, and the newest backup is
 * always kept. This class only PLANS: it deletes nothing (see the backup:prune command, a dry run by default).
 */
class BackupRetention
{
    public function __construct(private int $daily = 7, private int $weekly = 4, private int $monthly = 3) {}

    /**
     * @param  list<string>  $files  full paths
     * @return array{keep:list<string>,delete:list<string>,untouched:list<string>}
     */
    public function plan(array $files): array
    {
        $dated = [];
        $untouched = [];
        foreach ($files as $path) {
            if (preg_match('/pharmaflow_(\d{4})-(\d{2})-(\d{2})_(\d{2})(\d{2})(\d{2})\.zip$/', basename($path), $m)) {
                $dated[$path] = Carbon::create((int) $m[1], (int) $m[2], (int) $m[3], (int) $m[4], (int) $m[5], (int) $m[6]);
            } else {
                $untouched[] = $path;
            }
        }
        uasort($dated, fn (Carbon $a, Carbon $b) => $b <=> $a);      // newest first

        $keep = [];
        foreach ([['Y-m-d', $this->daily], ['o-W', $this->weekly], ['Y-m', $this->monthly]] as [$format, $limit]) {
            $seen = [];
            foreach ($dated as $path => $at) {
                $bucket = $at->format($format);
                if (isset($seen[$bucket])) {
                    continue;
                }
                if (count($seen) >= max(0, $limit)) {
                    break;
                }
                $seen[$bucket] = true;
                $keep[$path] = true;                                  // the newest file of this day, week or month
            }
        }
        if ($dated) {
            $keep[array_key_first($dated)] = true;                    // the newest backup is always kept
        }

        $delete = array_values(array_filter(array_keys($dated), fn ($p) => ! isset($keep[$p])));
        sort($delete);
        $kept = array_keys($keep);
        sort($kept);

        return ['keep' => $kept, 'delete' => $delete, 'untouched' => $untouched];
    }
}
