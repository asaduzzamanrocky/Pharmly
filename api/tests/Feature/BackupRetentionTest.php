<?php

namespace Tests\Feature;

use App\Services\Ops\BackupRetention;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class BackupRetentionTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'backups-'.uniqid();
        mkdir($this->dir);
        config(['backup.path' => $this->dir]);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.DIRECTORY_SEPARATOR.'*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->dir);
        parent::tearDown();
    }

    /** One backup a day at 02:00, going back $days days from 2026-11-23. */
    private function daily(int $days): array
    {
        $files = [];
        for ($i = 0; $i < $days; $i++) {
            $d = (new \DateTime('2026-11-23'))->modify("-$i day")->format('Y-m-d');
            $files[] = $this->dir.DIRECTORY_SEPARATOR."pharmaflow_{$d}_020000.zip";
        }

        return $files;
    }

    public function test_keeps_the_newest_of_the_latest_days_weeks_and_months_and_never_touches_odd_names(): void
    {
        $files = array_merge($this->daily(120), [$this->dir.DIRECTORY_SEPARATOR.'notes.zip', $this->dir.DIRECTORY_SEPARATOR.'pharmaflow_manual.zip']);
        $plan = (new BackupRetention(7, 4, 3))->plan($files);

        $names = fn (array $p) => array_map('basename', $p);
        $keep = $names($plan['keep']);
        foreach (range(0, 6) as $i) {
            $this->assertContains('pharmaflow_'.(new \DateTime('2026-11-23'))->modify("-$i day")->format('Y-m-d').'_020000.zip', $keep, "day $i back is kept");
        }
        $this->assertNotContains('pharmaflow_2026-08-01_020000.zip', $keep, 'older than 3 months');
        $this->assertSame(['notes.zip', 'pharmaflow_manual.zip'], $names($plan['untouched']));
        $this->assertSame(0, count(array_intersect($plan['keep'], $plan['delete'])));
        $this->assertLessThanOrEqual(7 + 4 + 3, count($plan['keep']));
        $this->assertGreaterThanOrEqual(8, count($plan['keep']));
    }

    public function test_the_newest_backup_is_always_kept_even_with_zero_limits(): void
    {
        $plan = (new BackupRetention(0, 0, 0))->plan($this->daily(5));
        $this->assertSame(['pharmaflow_2026-11-23_020000.zip'], array_map('basename', $plan['keep']));
        $this->assertCount(4, $plan['delete']);
    }

    public function test_the_command_is_a_dry_run_and_deletes_nothing_without_apply(): void
    {
        foreach ($this->daily(40) as $f) {
            file_put_contents($f, 'data');
        }
        $before = count(glob($this->dir.DIRECTORY_SEPARATOR.'*.zip'));

        $this->assertSame(0, Artisan::call('backup:prune'));
        $out = Artisan::output();
        $this->assertStringContainsString('Dry run: nothing was deleted', $out);
        $this->assertStringContainsString('would delete', $out);
        $this->assertCount($before, glob($this->dir.DIRECTORY_SEPARATOR.'*.zip'));
    }

    public function test_apply_deletes_only_what_the_rule_does_not_keep(): void
    {
        foreach ($this->daily(40) as $f) {
            file_put_contents($f, 'data');
        }
        $plan = (new BackupRetention(7, 4, 3))->plan(glob($this->dir.DIRECTORY_SEPARATOR.'*.zip'));

        $this->assertSame(0, Artisan::call('backup:prune', ['--apply' => true]));
        $left = glob($this->dir.DIRECTORY_SEPARATOR.'*.zip');
        sort($left);
        $this->assertSame($plan['keep'], $left);
    }
}
