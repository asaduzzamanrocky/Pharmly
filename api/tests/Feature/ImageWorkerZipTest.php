<?php

namespace Tests\Feature;

use App\Models\MedicineImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

/**
 * The ZIP made by tools/image-worker (a real output, saved by its test with UPDATE_FIXTURE=1) goes through "Import images (ZIP)" as it is:
 * both rows match, keep their provenance and arrive pending.
 */
class ImageWorkerZipTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    public function test_the_image_workers_zip_imports_as_pending_pictures_with_their_provenance(): void
    {
        Storage::fake('local');
        $napa = $this->medicine('Napa', ['barcode' => '8941100000017']);
        $seclo = $this->medicine('Seclo', ['strength' => '20 mg', 'dosage_form' => 'Capsule']);
        $zip = new UploadedFile(base_path('tests/Fixtures/images/image-worker-sample.zip'), 'import.zip', 'application/zip', null, true);
        $admin = $this->staff('Admin');

        $res = $this->asStaff($admin)->post('/api/medicine-images/zip/preview', ['zip' => $zip, 'source_name' => 'image worker', 'permission_note' => 'Permissions are in the manifest rows', 'licence_note' => 'See the manifest'], ['Accept' => 'application/json'])->assertCreated();
        $rows = collect($res->json('batch.report'));
        $this->assertSame(['matched', 'matched'], $rows->pluck('status')->all(), (string) json_encode($rows));
        $this->assertEqualsCanonicalizing([$napa->id, $seclo->id], $rows->map(fn ($r) => $r['medicines'][0]['id'])->all());

        $this->asStaff($admin)->postJson('/api/medicine-images/zip/'.$res->json('batch.id').'/apply', ['items' => $rows->map(fn ($r) => ['key' => $r['key'], 'medicine_id' => $r['medicines'][0]['id']])->all()])
            ->assertOk()->assertJsonPath('batch.counts.stored', 2)->assertJsonPath('batch.counts.approved', 0);

        $this->assertSame(2, MedicineImage::where('status', 'pending')->count());
        $cc0 = MedicineImage::where('medicine_id', $seclo->id)->firstOrFail();
        $this->assertSame(['zip_import', 'cc0'], [$cc0->source, $cc0->licence_code]);
        $this->assertStringStartsWith('http://images.test', $cc0->source_url);
        $this->assertSame('Written permission', MedicineImage::where('medicine_id', $napa->id)->value('licence_name'));
    }
}
