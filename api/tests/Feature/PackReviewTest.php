<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Medicine;
use App\Services\Import\CatalogueImporter;
use App\Services\Import\RowReader;
use App\Services\PackReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

class PackReviewTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    private const HEAD = "brand id,brand name,type,slug,dosage form,generic,strength,manufacturer,package container,Package Size\n";

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pfp_'.uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.DIRECTORY_SEPARATOR.'*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function catalogue(array $rows): void
    {
        $path = $this->dir.DIRECTORY_SEPARATOR.'c.csv';
        file_put_contents($path, self::HEAD.implode("\n", $rows)."\n");
        $info = RowReader::inspect($path, 'csv');
        app(CatalogueImporter::class)->run($path, 'csv', app(CatalogueImporter::class)->suggestMapping($info['columns']), ['dry_run' => false, 'review_file' => $this->dir.'/review.csv', 'errors_file' => $this->dir.'/errors.csv']);
    }

    private function rows(): array
    {
        return [
            "1,Big100,allopathic,b,Capsule,A,500 mg,M,\"Unit Price: ৳ 5.00,(100's pack: ৳ 500.00),\",",    // one pack of 100: may be a box
            "2,Edge50,allopathic,e,Tablet,B,5 mg,M,\"Unit Price: ৳ 2.00,(50's pack: ৳ 100.00),\",",        // exactly 50: listed
            "3,Small49,allopathic,s,Tablet,C,5 mg,M,\"Unit Price: ৳ 2.00,(49's pack: ৳ 98.00),\",",        // 49: not listed
            "4,Gap,allopathic,g,Tablet,D,5 mg,M,\"Unit Price: ৳ 3.00,(30's pack: ৳ 90.00),,Unit Price: ৳ 3.00,(50's pack: ৳ 150.00),\",",   // pack gap
            "5,Strip10,allopathic,t,Tablet,E,5 mg,M,\"Unit Price: ৳ 1.00,(10's pack: ৳ 10.00),(30's pack: ৳ 30.00),\",",   // fits: not listed
            '6,Bottle,allopathic,bo,Syrup,F,5 mg,M,100 ml bottle: ৳ 40.00,',
        ];
    }

    private function csvUpload(string $content): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('pack.csv', $content);
    }

    private function admin()
    {
        return $this->asStaff($this->staff('Admin'));
    }

    private function id(string $name): int
    {
        return (int) Medicine::where('name', $name)->value('id');
    }

    // ---- the importer lists single packs of 50 or more ----

    public function test_a_single_pack_of_50_or_more_and_a_pack_gap_are_marked_for_review_and_listed_in_the_review_file(): void
    {
        $this->catalogue($this->rows());

        $this->assertSame('maybe_box', Medicine::where('name', 'Big100')->value('pack_review'));
        $this->assertSame('maybe_box', Medicine::where('name', 'Edge50')->value('pack_review'));
        $this->assertNull(Medicine::where('name', 'Small49')->value('pack_review'));
        $this->assertSame('pack_gap', Medicine::where('name', 'Gap')->value('pack_review'));
        $this->assertNull(Medicine::where('name', 'Strip10')->value('pack_review'));
        $this->assertNull(Medicine::where('name', 'Bottle')->value('pack_review'));
        $this->assertSame([100, 1], [Medicine::where('name', 'Big100')->value('units_per_strip'), Medicine::where('name', 'Big100')->value('strips_per_box')]);   // read as one strip

        $review = file_get_contents($this->dir.'/review.csv');
        $this->assertStringContainsString('may be a box of strips', $review);
        $this->assertStringContainsString('One pack of 100 units is read as ONE strip', $review);
        $this->assertStringContainsString('Edge50', $review);
        $this->assertStringNotContainsString('Small49', $review);
    }

    // ---- export ----

    public function test_the_export_has_only_the_review_rows_with_the_editable_columns_and_context(): void
    {
        $this->catalogue($this->rows());
        $big = Medicine::where('name', 'Big100')->firstOrFail();
        $this->batch($big, 250);                                           // creates a stock movement

        $csv = $this->admin()->get('/api/pack-review/export')->assertOk()->streamedContent();
        $lines = array_values(array_filter(explode("\n", str_replace("\r", '', $csv))));
        $this->assertSame(implode(',', PackReview::COLUMNS), $lines[0]);
        $this->assertCount(1 + 3, $lines);                                // Big100, Edge50, Gap
        $table = array_map('str_getcsv', $lines);
        $this->assertSame([(string) $big->id, 'Big100', '500 mg', 'Capsule', 'M', '1', 'maybe_box', '100', '1', '5.00', '500.00', '500.00', '250', 'yes'], $table[1]);
        $this->assertSame(['Gap', 'pack_gap', '1', '1'], [$table[3][1], $table[3][6], $table[3][7], $table[3][8]]);
        $this->assertStringNotContainsString('Small49', $csv);

        $only = $this->admin()->get('/api/pack-review/export?kind=pack_gap')->assertOk()->streamedContent();
        $this->assertCount(2, array_values(array_filter(explode("\n", str_replace("\r", '', $only)))));
        $this->admin()->getJson('/api/pack-review')->assertOk()->assertJsonPath('counts.maybe_box', 2)->assertJsonPath('counts.pack_gap', 1);
    }

    // ---- preview ----

    private function corrected(array $edits): string
    {
        $lines = [implode(',', PackReview::COLUMNS)];
        foreach ($edits as $id => [$units, $strips]) {
            $lines[] = "$id,x,x,x,x,x,x,$units,$strips,0,0,0,0,no";
        }

        return implode("\n", $lines)."\n";
    }

    public function test_the_preview_counts_changes_and_confirmed_rows_and_changes_nothing(): void
    {
        $this->catalogue($this->rows());
        $big = $this->id('Big100');
        $edge = $this->id('Edge50');
        $before = Medicine::orderBy('id')->pluck('units_per_strip', 'id')->all();

        $r = $this->admin()->post('/api/pack-review/import', ['file' => $this->csvUpload($this->corrected([$big => [10, 10], $edge => [50, 1]])), 'preview' => 1], ['Accept' => 'application/json'])->assertOk();
        $r->assertJsonPath('will_change', 1)->assertJsonPath('confirmed_unchanged', 1)->assertJsonPath('error_count', 0)->assertJsonPath('applied', false)->assertJsonPath('with_stock_movements', 0);
        $this->assertSame('100 x 1', $r->json('examples.0.from'));
        $this->assertSame('10 x 10', $r->json('examples.0.to'));
        $this->assertSame($before, Medicine::orderBy('id')->pluck('units_per_strip', 'id')->all());
        $this->assertSame(0, AuditLog::where('action', 'like', 'medicine.pack%')->count());
    }

    public function test_bad_rows_are_listed_and_a_file_with_any_bad_row_applies_nothing(): void
    {
        $this->catalogue($this->rows());
        $big = $this->id('Big100');
        $edge = $this->id('Edge50');
        $csv = $this->corrected([$big => [10, 10], $edge => [0, 1]])."99999,x,x,x,x,x,x,5,5,0,0,0,0,no\n{$big},x,x,x,x,x,x,6,6,0,0,0,0,no\n";

        $p = $this->admin()->post('/api/pack-review/import', ['file' => $this->csvUpload($csv), 'preview' => 1], ['Accept' => 'application/json'])->assertOk();
        $p->assertJsonPath('error_count', 3);
        $reasons = implode(' | ', array_column($p->json('errors'), 'reason'));
        $this->assertStringContainsString('whole number', $reasons);
        $this->assertStringContainsString('No medicine has the id 99999', $reasons);
        $this->assertStringContainsString('appears twice', $reasons);

        $this->admin()->post('/api/pack-review/import', ['file' => $this->csvUpload($csv)], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->assertSame(100, (int) Medicine::find($big)->units_per_strip);                       // nothing was applied, not even the good row
        $this->assertSame(0, AuditLog::where('action', 'like', 'medicine.pack%')->count());
    }

    // ---- apply: audit with old and new values, reviewed medicines are not flagged again ----

    public function test_apply_changes_the_pack_audits_each_change_and_clears_the_review_for_every_row_in_the_file(): void
    {
        $this->catalogue($this->rows());
        $big = $this->id('Big100');
        $edge = $this->id('Edge50');
        $admin = $this->staff('Admin');

        $this->asStaff($admin)->post('/api/pack-review/import', ['file' => $this->csvUpload($this->corrected([$big => [10, 10], $edge => [50, 1]]))], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('applied', true)->assertJsonPath('will_change', 1);

        $m = Medicine::find($big);
        $this->assertSame([10, 10], [(int) $m->units_per_strip, (int) $m->strips_per_box]);
        $this->assertSame('5.00', $m->selling_price);                                                // the price per unit is untouched
        $this->assertNull($m->pack_review);
        $this->assertNotNull($m->pack_reviewed_at);
        $this->assertNull(Medicine::find($edge)->pack_review);                                     // confirmed as right: reviewed too
        $this->assertSame('pack_gap', Medicine::where('name', 'Gap')->value('pack_review'));       // not in the file: still waiting

        $log = AuditLog::where('action', 'medicine.pack_changed')->firstOrFail();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame($big, (int) $log->subject_id);
        $this->assertSame(['old' => 100, 'new' => 10], $log->meta['changes']['units_per_strip']);
        $this->assertSame(['old' => 1, 'new' => 10], $log->meta['changes']['strips_per_box']);
        $this->assertSame(1, AuditLog::where('action', 'medicine.pack_changed')->count());         // only the changed row; the confirmed one has no change
        $this->assertSame(1, AuditLog::where('action', 'medicine.pack_review_applied')->count());

        // a later import of the same catalogue file never flags a reviewed medicine again
        $this->catalogue($this->rows());
        $this->assertNull(Medicine::find($big)->pack_review);
        $this->assertNull(Medicine::find($edge)->pack_review);
        $this->assertSame('pack_gap', Medicine::where('name', 'Gap')->value('pack_review'));
    }

    // ---- stock movements: warning, recalculation, explicit confirmation ----

    public function test_a_medicine_with_stock_movements_shows_a_warning_and_the_stock_display_before_and_after_and_needs_confirmation(): void
    {
        $this->catalogue($this->rows());
        $big = Medicine::where('name', 'Big100')->firstOrFail();
        $this->batch($big, 540);                                                                      // 540 units, with a movement
        $csv = $this->corrected([$big->id => [10, 10]]);
        $admin = $this->staff('Admin');

        $p = $this->asStaff($admin)->post('/api/pack-review/import', ['file' => $this->csvUpload($csv), 'preview' => 1], ['Accept' => 'application/json'])->assertOk();
        $p->assertJsonPath('with_stock_movements', 1);
        $w = $p->json('stock_warnings.0');
        $this->assertSame(540, $w['stock_in_smallest_unit']);
        $this->assertSame('5 strips, 40 units', $w['stock_before']);                              // 540 = 5 x 100 + 40
        $this->assertSame('5 boxes, 4 strips', $w['stock_after']);                       // 540 = 5 x 100 + 4 x 10
        $this->assertStringContainsString('stock quantity stays the same', $w['warning']);

        // without the confirmation nothing is applied
        $this->asStaff($admin)->post('/api/pack-review/import', ['file' => $this->csvUpload($csv)], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('confirm_stock_changes');
        $this->assertSame(100, (int) Medicine::find($big->id)->units_per_strip);

        $this->asStaff($admin)->post('/api/pack-review/import', ['file' => $this->csvUpload($csv), 'confirm_stock_changes' => 1], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame(10, (int) Medicine::find($big->id)->units_per_strip);
        $this->assertSame(540, (int) DB::table('batches')->where('medicine_id', $big->id)->sum('qty_available'));   // the quantity never changes
        $log = AuditLog::where('action', 'medicine.pack_changed')->firstOrFail();
        $this->assertTrue($log->meta['had_stock_movements']);
        $this->assertSame('5 strips, 40 units', $log->meta['stock_display_before']);
        $this->assertSame('5 boxes, 4 strips', $log->meta['stock_display_after']);
    }

    public function test_the_stock_display_helper_writes_boxes_strips_and_units(): void
    {
        $this->assertSame('5 boxes, 4 strips', PackReview::display(540, 10, 10));
        $this->assertSame('1 box, 1 strip, 1 unit', PackReview::display(111, 10, 10));
        $this->assertSame('0 units', PackReview::display(0, 10, 10));
        $this->assertSame('540 units', PackReview::display(540, 1, 1));
        $this->assertSame('5 strips, 40 units', PackReview::display(540, 100, 1));
    }

    // ---- who may use it ----

    public function test_only_an_admin_can_export_preview_or_apply(): void
    {
        $this->catalogue($this->rows());
        $csv = $this->corrected([$this->id('Big100') => [10, 10]]);
        foreach (['Manager', 'Pharmacist', 'Cashier', 'Delivery'] as $role) {
            $u = $this->asStaff($this->staff($role));
            $u->getJson('/api/pack-review')->assertForbidden();
            $u->get('/api/pack-review/export')->assertForbidden();
            $u->post('/api/pack-review/import', ['file' => $this->csvUpload($csv), 'preview' => 1], ['Accept' => 'application/json'])->assertForbidden();
            $u->post('/api/pack-review/import', ['file' => $this->csvUpload($csv)], ['Accept' => 'application/json'])->assertForbidden();
        }
        $this->assertSame(100, (int) Medicine::where('name', 'Big100')->value('units_per_strip'));
    }
}
