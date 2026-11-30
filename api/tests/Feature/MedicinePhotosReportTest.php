<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Medicine;
use App\Models\MedicineImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

/** Part 4: photos without scraping: the "Photos missing" report, the source note on bulk attach, and the folder import with a permission note. */
class MedicinePhotosReportTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = storage_path('framework/testing/photos-'.uniqid());
        File::ensureDirectoryExists($this->dir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function jpg(string $name, int $w = 400, int $h = 300): void
    {
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, imagecolorallocate($im, 30, 120, 140));
        imagejpeg($im, $this->dir.'/'.$name);
        imagedestroy($im);
    }

    public function test_the_missing_photos_report_lists_stocked_medicines_first_then_by_sales_and_leaves_out_those_with_a_photo(): void
    {
        $stockedNoPhoto = $this->medicine('Stocked No Photo');
        $this->batch($stockedNoPhoto, 20);
        $notStocked = $this->medicine('Not Stocked');
        $hasPhoto = $this->medicine('Has Photo');
        $this->batch($hasPhoto, 20);
        MedicineImage::create(['medicine_id' => $hasPhoto->id, 'token' => str_repeat('a', 32), 'widths' => [160], 'width' => 160, 'height' => 120, 'alt_en' => '', 'alt_bn' => '', 'status' => 'approved']);
        // a picture still waiting for review does not count as a photo
        MedicineImage::create(['medicine_id' => $notStocked->id, 'token' => str_repeat('b', 32), 'widths' => [160], 'width' => 160, 'height' => 120, 'alt_en' => '', 'alt_bn' => '', 'status' => 'pending']);

        $admin = $this->staff('Admin');
        $rows = collect($this->asStaff($admin)->getJson('/api/medicine-images/missing')->assertOk()->json('data'));
        $this->assertSame(['Stocked No Photo', 'Not Stocked'], $rows->pluck('name')->all());
        $this->assertSame(20, (int) $rows[0]['stock_qty']);
        $this->assertSame(['Stocked No Photo'], collect($this->asStaff($admin)->getJson('/api/medicine-images/missing?stocked=1')->json('data'))->pluck('name')->all());
        $this->asStaff($this->staff('Manager'))->getJson('/api/medicine-images/missing')->assertOk();
        foreach (['Pharmacist', 'Cashier', 'Delivery'] as $role) {
            $this->asStaff($this->staff($role))->getJson('/api/medicine-images/missing')->assertForbidden();
        }
        $this->assertNotNull($notStocked);
    }

    public function test_bulk_attach_needs_a_source_and_permission_note_which_is_kept_in_the_audit_log(): void
    {
        $m = $this->medicine('Bulk Note', ['barcode' => '5550001']);
        $admin = $this->staff('Admin');
        $preview = $this->asStaff($admin)->post('/api/medicine-images/bulk/preview', ['files' => [UploadedFile::fake()->image('5550001.jpg', 500, 500)]], ['Accept' => 'application/json'])->assertOk()->json();
        $items = [['key' => $preview['files'][0]['key'], 'medicine_id' => $m->id]];
        $this->asStaff($admin)->postJson('/api/medicine-images/bulk/apply', ['batch' => $preview['batch'], 'items' => $items])->assertUnprocessable()->assertJsonValidationErrors('source_note');
        $this->asStaff($admin)->postJson('/api/medicine-images/bulk/apply', ['batch' => $preview['batch'], 'items' => $items, 'source_note' => 'abc'])->assertUnprocessable();
        $this->assertSame(0, MedicineImage::count());
        $this->asStaff($admin)->postJson('/api/medicine-images/bulk/apply', ['batch' => $preview['batch'], 'items' => $items, 'source_note' => 'Photos supplied by Acme Distributors, e-mail permission of 2026-11-01'])->assertOk()->assertJsonPath('attached', 1);
        $this->assertSame('Photos supplied by Acme Distributors, e-mail permission of 2026-11-01', AuditLog::where('action', 'medicine_image.bulk')->firstOrFail()->meta['source_note']);
    }

    public function test_the_folder_import_is_a_dry_run_by_default_and_saving_needs_a_source_note_and_an_admin_or_manager(): void
    {
        $a = $this->medicine('Import Alpha', ['barcode' => '7770001']);
        $b = $this->medicine('Import Beta', ['strength' => '10 mg']);
        $c = $this->medicine('Import Gamma');
        $this->jpg('7770001.jpg');                 // a barcode
        $this->jpg('import-beta-10mg.jpg');         // name and strength
        $this->jpg('mystery.jpg');                  // nothing matches
        $this->jpg('shot1.jpg');                    // matched by the CSV
        File::put($this->dir.'/map.csv', "file,medicine_id\nshot1.jpg,{$c->id}\n");
        File::put($this->dir.'/notes.txt', 'not a picture');

        $this->artisan('medicine:images-import', ['folder' => $this->dir, '--csv' => $this->dir.'/map.csv'])->assertSuccessful();
        $this->assertSame(0, MedicineImage::count());                                  // dry run

        $this->artisan('medicine:images-import', ['folder' => $this->dir, '--apply' => true, '--user' => $this->staff('Admin')->email])->assertFailed();           // no source note
        $this->artisan('medicine:images-import', ['folder' => $this->dir, '--apply' => true, '--source' => 'too short', '--user' => $this->staff('Admin')->email])->assertFailed();
        $this->artisan('medicine:images-import', ['folder' => $this->dir, '--apply' => true, '--source' => 'Supplied by Acme with written permission', '--user' => $this->staff('Pharmacist')->email])->assertFailed();
        $this->artisan('medicine:images-import', ['folder' => '/no/such/folder'])->assertFailed();
        $this->assertSame(0, MedicineImage::count());

        $admin = $this->staff('Admin');
        $this->artisan('medicine:images-import', ['folder' => $this->dir, '--csv' => $this->dir.'/map.csv', '--apply' => true, '--source' => 'Supplied by Acme with written permission', '--user' => $admin->email])->assertSuccessful();
        $this->assertEqualsCanonicalizing([$a->id, $b->id, $c->id], MedicineImage::pluck('medicine_id')->all());
        $log = AuditLog::where('action', 'medicine_image.import')->firstOrFail();
        $this->assertSame('Supplied by Acme with written permission', $log->meta['source_note']);
        $this->assertSame(3, $log->meta['attached']);
        $this->assertSame($admin->id, $log->user_id);

        // a second run skips what already has a photo unless --replace
        $this->artisan('medicine:images-import', ['folder' => $this->dir, '--csv' => $this->dir.'/map.csv', '--apply' => true, '--source' => 'Supplied by Acme with written permission', '--user' => $admin->email])->assertSuccessful();
        $this->assertSame(3, MedicineImage::count());
        $this->assertSame(0, Medicine::where('is_controlled', true)->count());
    }

    public function test_a_file_that_is_not_a_real_picture_is_refused_by_the_import_whatever_its_name(): void
    {
        $this->medicine('Import Evil', ['barcode' => '7771111']);
        File::put($this->dir.'/7771111.jpg', '<?php echo 1; ?>');
        $this->artisan('medicine:images-import', ['folder' => $this->dir, '--apply' => true, '--source' => 'Supplied by Acme with written permission', '--user' => $this->staff('Manager')->email])->assertSuccessful();
        $this->assertSame(0, MedicineImage::count());
    }
}
