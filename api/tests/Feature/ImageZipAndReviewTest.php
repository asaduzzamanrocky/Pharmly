<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Generic;
use App\Models\ImageImportBatch;
use App\Models\Medicine;
use App\Models\MedicineImage;
use App\Services\MedicineImages;
use App\Services\Storefront\BrandImages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesPictures;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;
use ZipArchive;

/** "Import images (ZIP)" (preview, apply, undo), the review queue rules, and the photo coverage figure. */
class ImageZipAndReviewTest extends TestCase
{
    use MakesPictures;
    use MakesStoreData;
    use RefreshDatabase;

    private array $json = ['Accept' => 'application/json'];

    private array $meta = ['source_name' => 'Acme Distributors', 'permission_note' => 'Written permission by e-mail from Acme on 2026-11-20', 'licence_note' => 'Written permission from Acme'];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    /** @param  array<string,string>  $files name => bytes */
    private function zip(array $files): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'zt');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($files as $name => $bytes) {
            $zip->addFromString($name, $bytes);
        }
        $zip->close();

        return new UploadedFile($path, 'images.zip', 'application/zip', null, true);
    }

    private function preview(UploadedFile $zip, array $extra = [])
    {
        return $this->asStaff($this->staff('Admin'))->post('/api/medicine-images/zip/preview', ['zip' => $zip] + $extra + $this->meta, $this->json);
    }

    /** @return array<string,array<string,mixed>> rows by file name */
    private function rows(array $report): array
    {
        return collect($report)->keyBy('name')->all();
    }

    private function attachOwn(Medicine $m, int $seed): MedicineImage
    {
        $bytes = $this->picture($seed);
        $svc = app(MedicineImages::class);

        return $svc->attach($m, $svc->process($bytes, modern: true), $this->staff('Admin'), original: $bytes);
    }

    public function test_the_preview_says_what_each_file_is_and_stores_no_picture(): void
    {
        $napa = $this->medicine('Napa', ['strength' => '500 mg', 'barcode' => '8941100000017']);
        $this->medicine('Seclo', ['strength' => '20 mg', 'dosage_form' => 'Capsule']);
        $this->medicine('Twin', ['strength' => '10 mg']);
        $this->medicine('Twin', ['strength' => '10 mg']);
        $this->attachOwn($this->medicine('Already'), 99);

        $csv = "file,medicine_id,barcode,brand,strength,form,source_name,source_url,permission_or_licence,author,retrieved_at\n"
            ."nc.jpg,{$napa->id},,,,,Somewhere,https://example.test/x,CC BY-NC 4.0,Someone,2026-11-20\n"
            ."byrow.jpg,,,Seclo,20mg,capsule,Maker,https://example.test/s,CC0,,2026-11-20\n"
            ."gone.jpg,999999,,,,,Maker,,written permission,,\n";
        $res = $this->preview($this->zip([
            '8941100000017.jpg' => $this->picture(1),
            'folder/seclo_20mg_capsule.png' => $this->picture(2, 800, 600, 'png'),
            'Twin 10 mg.jpg' => $this->picture(3),
            'nobody.jpg' => $this->picture(4),
            'copy-of-existing.jpg' => $this->picture(99),
            'copy-of-first.jpg' => $this->picture(1),
            'small.jpg' => $this->picture(5, 250, 250),
            'fake.jpg' => '<?php echo 1; ?>',
            'nc.jpg' => $this->picture(6),
            'byrow.jpg' => $this->picture(7),
            'gone.jpg' => $this->picture(8),
            '../../evil_name.jpg' => $this->picture(9),
            '__MACOSX/._x.jpg' => 'junk',
            'manifest.csv' => $csv,
        ]))->assertCreated();

        $rows = $this->rows($res->json('batch.report'));
        $this->assertSame(['matched', 'barcode'], [$rows['8941100000017.jpg']['status'], $rows['8941100000017.jpg']['by']]);
        $this->assertSame(['matched', 'brand_strength_form'], [$rows['seclo_20mg_capsule.png']['status'], $rows['seclo_20mg_capsule.png']['by']]);
        $this->assertSame('ambiguous', $rows['Twin 10 mg.jpg']['status']);
        $this->assertSame('unmatched', $rows['nobody.jpg']['status']);
        $this->assertSame('duplicate', $rows['copy-of-existing.jpg']['status']);
        $this->assertSame('duplicate', $rows['copy-of-first.jpg']['status']);
        $this->assertSame('too_small', $rows['small.jpg']['status']);
        $this->assertSame('wrong_type', $rows['fake.jpg']['status']);
        $this->assertSame('refused', $rows['nc.jpg']['status']);
        $this->assertSame(['matched', 'csv brand, strength and form', 'cc0'], [$rows['byrow.jpg']['status'], $rows['byrow.jpg']['by'], $rows['byrow.jpg']['provenance']['licence_code']]);
        $this->assertSame('unmatched', $rows['gone.jpg']['status'], 'a CSV that names a missing medicine is never replaced by a guess');
        $this->assertArrayHasKey('evil_name.jpg', $rows);
        $this->assertArrayNotHasKey('._x.jpg', $rows);
        foreach (Storage::disk('local')->allFiles('medicine-images') as $f) {
            $this->assertStringNotContainsString('..', $f);
            $this->assertStringNotContainsString('evil', $f);
        }
        $this->assertSame(1, MedicineImage::count(), 'only the photo that existed');
        $audit = AuditLog::where('action', 'medicine_image.zip_preview')->firstOrFail();
        $this->assertSame($this->meta['permission_note'], $audit->meta['permission_note']);
        $this->get($rows['nobody.jpg']['preview'])->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    }

    public function test_the_source_permission_and_licence_notes_are_required_and_only_an_admin_imports(): void
    {
        $zip = $this->zip(['a.jpg' => $this->picture(1)]);
        $this->asStaff($this->staff('Admin'))->post('/api/medicine-images/zip/preview', ['zip' => $zip], $this->json)
            ->assertUnprocessable()->assertJsonValidationErrors(['source_name', 'permission_note', 'licence_note']);
        foreach (['Manager', 'Pharmacist', 'Cashier', 'Delivery'] as $role) {
            $this->asStaff($this->staff($role))->post('/api/medicine-images/zip/preview', ['zip' => $zip] + $this->meta, $this->json)->assertForbidden();
        }
        $this->assertSame(0, ImageImportBatch::count());
    }

    public function test_apply_makes_pending_pictures_approve_all_covers_only_exact_matches_and_one_click_undo_restores_what_was_replaced(): void
    {
        $napa = $this->medicine('Napa', ['strength' => '500 mg', 'barcode' => '111111']);
        $old = $this->attachOwn($napa, 50);
        $seclo = $this->medicine('Seclo', ['strength' => '20 mg', 'dosage_form' => 'Capsule']);
        $paired = $this->medicine('Paired');
        $res = $this->preview($this->zip(['111111.jpg' => $this->picture(1), 'unknown.jpg' => $this->picture(2)]))->assertCreated();
        $rows = $this->rows($res->json('batch.report'));
        $id = $res->json('batch.id');
        $items = [
            ['key' => $rows['111111.jpg']['key'], 'medicine_id' => $napa->id],
            ['key' => $rows['unknown.jpg']['key'], 'medicine_id' => $paired->id],       // paired by hand
        ];
        $admin = $this->staff('Admin');
        $this->asStaff($admin)->postJson("/api/medicine-images/zip/$id/apply", ['items' => $items, 'approve_all' => true])->assertOk()
            ->assertJsonPath('batch.counts.stored', 2)->assertJsonPath('batch.counts.approved', 1);

        $new = MedicineImage::where('medicine_id', $napa->id)->approved()->firstOrFail();
        $this->assertSame(['zip_import', 'high', $old->id, 'Written permission'], [$new->source, $new->confidence, $new->replaced_image_id, $new->licence_name]);
        $this->assertSame('rejected', $old->fresh()->status);
        $hand = MedicineImage::where('medicine_id', $paired->id)->firstOrFail();
        $this->assertSame(['pending', 'manual'], [$hand->status, $hand->confidence]);
        $this->getJson("/api/store/products/{$paired->id}")->assertJsonPath('id', $paired->id)->assertJsonPath('image', null);
        $this->asStaff($admin)->postJson("/api/medicine-images/zip/$id/apply", ['items' => $items])->assertUnprocessable();
        $audit = AuditLog::where('action', 'medicine_image.zip_import')->firstOrFail();
        $this->assertSame([$this->meta['source_name'], $this->meta['permission_note'], 2, 1], [$audit->meta['source_name'], $audit->meta['permission_note'], $audit->meta['stored'], $audit->meta['approved']]);

        $this->asStaff($this->staff('Pharmacist'))->postJson("/api/medicine-images/batches/$id/undo")->assertForbidden();
        $this->asStaff($admin)->postJson("/api/medicine-images/batches/$id/undo")->assertOk()->assertJsonPath('removed', 2)->assertJsonPath('batch.status', 'undone');
        $this->assertSame([$old->id], MedicineImage::pluck('id')->all(), 'the replaced photo is back and the batch is gone');
        $this->assertSame('approved', $old->fresh()->status);
        $this->assertSame([], array_values(array_filter(Storage::disk('local')->allFiles('medicine-images'), fn ($f) => str_contains($f, $new->token))));
        $this->asStaff($admin)->postJson("/api/medicine-images/batches/$id/undo")->assertUnprocessable();
        $this->assertSame(1, AuditLog::where('action', 'medicine_image.batch_undone')->count());
        $this->assertNotNull($seclo);
    }

    public function test_a_zip_bomb_and_a_broken_zip_are_refused(): void
    {
        config(['images.zip.max_total_mb' => 1]);
        $this->preview($this->zip(['a.bin' => str_repeat('0', 2 * 1048576)]))->assertUnprocessable()->assertJsonValidationErrors('zip');
        $broken = tempnam(sys_get_temp_dir(), 'bz');
        file_put_contents($broken, 'PK not really a zip');
        $this->preview(new UploadedFile($broken, 'x.zip', 'application/zip', null, true))->assertUnprocessable();
        config(['images.zip.max_total_mb' => 400, 'images.zip.max_file_mb' => 0]);
        $res = $this->preview($this->zip(['big.jpg' => $this->picture(1)]))->assertCreated();
        $this->assertSame('too_large', $res->json('batch.report.0.status'));
    }

    public function test_an_open_licence_named_in_the_manifest_is_held_to_the_allowlist_and_attribution_is_stored(): void
    {
        $this->medicine('Napa', ['strength' => '500 mg']);
        $csv = "file,source_name,source_url,permission_or_licence,author\nnapa.jpg,Wikimedia Commons,https://commons.wikimedia.org/wiki/File:X,CC BY-SA 4.0,Jane Doe\n";
        $zip = fn () => $this->zip(['napa.jpg' => $this->picture(3), 'manifest.csv' => $csv]);
        $this->assertSame('refused', $this->preview($zip())->json('batch.report.0.status'));
        $this->setting('images_allow_cc_by_sa', '1');
        $res = $this->preview($zip())->assertCreated();
        $row = $res->json('batch.report.0');
        $this->assertSame('matched', $row['status']);
        $this->asStaff($this->staff('Admin'))->postJson('/api/medicine-images/zip/'.$res->json('batch.id').'/apply', ['items' => [['key' => $row['key'], 'medicine_id' => $row['medicines'][0]['id']]], 'approve_all' => true])->assertOk();
        $img = MedicineImage::firstOrFail();
        $this->assertSame(['cc-by-sa-4.0', 'Jane Doe, CC BY-SA 4.0, Wikimedia Commons (resized)'], [$img->licence_code, $img->attribution_text]);
        $m = Medicine::firstOrFail();
        $this->batch($m, 5);
        $this->assertSame('Jane Doe, CC BY-SA 4.0, Wikimedia Commons (resized)', $this->getJson("/api/store/products/{$m->id}")->json('image.attribution.text'));
    }

    // ---- the review queue ----

    private function candidate(array $extra, int $seed = 11): MedicineImage
    {
        $svc = app(MedicineImages::class);

        return $svc->addCandidate($extra + ['source' => 'wikimedia_commons', 'source_url' => "https://commons.wikimedia.org/wiki/File:$seed", 'licence_code' => 'cc0', 'licence_name' => 'CC0', 'confidence' => 'high'], $svc->process($this->picture($seed), modern: true), $this->picture($seed));
    }

    public function test_the_queue_is_for_staff_and_only_admin_and_pharmacist_decide(): void
    {
        $napa = $this->medicine('Napa');
        $img = $this->candidate(['medicine_id' => $napa->id]);
        foreach (['Cashier', 'Delivery'] as $role) {
            $this->asStaff($this->staff($role))->getJson('/api/medicine-images/review')->assertForbidden();
        }
        $manager = $this->staff('Manager');
        $this->asStaff($manager)->getJson('/api/medicine-images/review')->assertOk()->assertJsonPath('data.0.id', $img->id)->assertJsonPath('data.0.medicine.name', 'Napa')->assertJsonPath('status_counts.pending', 1);
        $this->asStaff($manager)->get("/api/medicine-images/{$img->id}/file")->assertOk();
        foreach (['approve', 'reject', 'rematch'] as $action) {
            $this->asStaff($manager)->postJson("/api/medicine-images/{$img->id}/$action", ['medicine_id' => $napa->id])->assertForbidden();
        }
        $this->asStaff($manager)->postJson('/api/medicine-images/bulk-approve', ['ids' => [$img->id]])->assertForbidden();
        $this->asStaff($this->staff('Pharmacist'))->deleteJson("/api/medicine-images/{$img->id}")->assertForbidden();
        app('auth')->forgetGuards();
        $this->flushHeaders();
        $this->getJson("/api/medicine-images/{$img->id}/file")->assertUnauthorized();

        $pharmacist = $this->staff('Pharmacist');
        $this->asStaff($pharmacist)->postJson("/api/medicine-images/{$img->id}/approve")->assertOk()->assertJsonPath('image.approved_by', $pharmacist->name);
        $this->asStaff($pharmacist)->postJson("/api/medicine-images/{$img->id}/reject", ['note' => 'wrong pack'])->assertOk()->assertJsonPath('image.status', 'rejected');
        $this->getJson("/api/store/medicine-images/{$img->token}/160")->assertNotFound();
        $this->asStaff($this->staff('Admin'))->deleteJson("/api/medicine-images/{$img->id}")->assertOk();
        $this->assertSame(['medicine_image.approved', 'medicine_image.rejected', 'medicine_image.removed'], AuditLog::whereIn('action', ['medicine_image.approved', 'medicine_image.rejected', 'medicine_image.removed'])->orderBy('id')->pluck('action')->all());
    }

    public function test_bulk_approval_takes_only_high_confidence_and_a_generic_picture_needs_its_form(): void
    {
        $a = $this->medicine('Alpha');
        $b = $this->medicine('Beta');
        $high = $this->candidate(['medicine_id' => $a->id], 1);
        $medium = $this->candidate(['medicine_id' => $b->id, 'confidence' => 'medium'], 2);
        $admin = $this->staff('Admin');
        $this->asStaff($admin)->postJson('/api/medicine-images/bulk-approve', ['ids' => [$high->id, $medium->id]])->assertUnprocessable();
        $this->assertSame(0, MedicineImage::approved()->count());
        $this->asStaff($admin)->postJson('/api/medicine-images/bulk-approve', ['ids' => [$high->id]])->assertOk()->assertJsonPath('approved', [$high->id]);
        $this->assertSame(1, AuditLog::where('action', 'medicine_image.bulk_approved')->count());

        $g = Generic::create(['name' => 'Cetirizine']);
        $generic = $this->candidate(['generic_id' => $g->id, 'confidence' => 'medium'], 3);
        $this->asStaff($admin)->postJson("/api/medicine-images/{$generic->id}/approve")->assertUnprocessable()->assertJsonValidationErrors('form');
        $this->asStaff($admin)->postJson("/api/medicine-images/{$generic->id}/approve", ['form' => 'tablet'])->assertOk();
    }

    public function test_a_licence_switched_off_later_cannot_be_approved_and_rematch_waits_for_approval_again(): void
    {
        $a = $this->medicine('Alpha');
        $b = $this->medicine('Beta');
        $this->setting('images_allow_cc_by_sa', '1');
        $img = $this->candidate(['medicine_id' => $a->id, 'licence_code' => 'cc-by-sa-4.0', 'attribution_text' => 'X, CC BY-SA 4.0']);
        $this->setting('images_allow_cc_by_sa', '0');
        $admin = $this->staff('Admin');
        $this->asStaff($admin)->postJson("/api/medicine-images/{$img->id}/approve")->assertUnprocessable();
        $this->setting('images_allow_cc_by_sa', '1');
        $this->asStaff($admin)->postJson("/api/medicine-images/{$img->id}/approve")->assertOk();
        $this->asStaff($admin)->postJson("/api/medicine-images/{$img->id}/rematch", ['medicine_id' => $b->id])->assertOk()->assertJsonPath('image.status', 'pending')->assertJsonPath('image.confidence', 'manual');
        $this->assertNull(app(MedicineImages::class)->approvedFor($a));
        $this->assertNull(app(MedicineImages::class)->approvedFor($b));
    }

    public function test_a_controlled_medicine_still_never_shows_a_picture_even_when_approved(): void
    {
        $c = $this->medicine('Sedil', ['is_controlled' => true]);
        $img = $this->candidate(['medicine_id' => $c->id]);
        $this->asStaff($this->staff('Admin'))->postJson("/api/medicine-images/{$img->id}/approve")->assertOk();
        $this->getJson("/api/store/products/{$c->id}")->assertOk()->assertJsonPath('controlled', true)->assertJsonMissingPath('image');
    }

    public function test_photo_coverage_is_on_the_dashboard_and_a_preflight_warning(): void
    {
        $a = $this->medicine('Alpha');
        $b = $this->medicine('Beta');
        $this->medicine('Gamma');
        $this->batch($a, 5);
        $this->batch($b, 5);
        $this->attachOwn($a, 1);
        $this->candidate(['medicine_id' => $b->id], 2);       // pending does not count
        $admin = $this->staff('Admin');
        $this->asStaff($admin)->getJson('/api/medicine-images/coverage')->assertOk()
            ->assertJsonPath('coverage.stocked', 2)->assertJsonPath('coverage.stocked_with_photo', 1)->assertJsonPath('coverage.stocked_percent', 50)
            ->assertJsonPath('coverage.catalogue', 3)->assertJsonPath('coverage.catalogue_percent', 33.3)->assertJsonPath('coverage.pending', 1);
        $this->asStaff($admin)->getJson('/api/dashboard')->assertOk()->assertJsonPath('photo_coverage.stocked_percent', 50);
        Artisan::call('pharmaflow:preflight', ['--no-network' => true]);
        $this->assertMatchesRegularExpression('/WARN\s*\|?\s*photo coverage/i', Artisan::output());
    }

    public function test_placeholder_pictures_are_chosen_by_an_admin_from_the_brand_library(): void
    {
        $admin = $this->staff('Admin');
        $ref = app(BrandImages::class)->library()[0]['ref'];
        $this->asStaff($this->staff('Manager'))->putJson('/api/medicine-images/placeholders', ['placeholders' => ['tablet' => $ref]])->assertForbidden();
        $this->asStaff($admin)->putJson('/api/medicine-images/placeholders', ['placeholders' => ['tablet' => 'brand:nope']])->assertUnprocessable();
        $this->asStaff($admin)->putJson('/api/medicine-images/placeholders', ['placeholders' => ['wand' => $ref]])->assertUnprocessable();
        $this->asStaff($admin)->putJson('/api/medicine-images/placeholders', ['placeholders' => ['tablet' => $ref]])->assertOk()->assertJsonPath('chosen.tablet', $ref);
        $this->assertNotEmpty($this->getJson('/api/store/config')->json('placeholders.tablet.src'));
        $this->asStaff($admin)->putJson('/api/medicine-images/placeholders', ['placeholders' => ['tablet' => null]])->assertOk();
        $this->assertSame([], (array) $this->getJson('/api/store/config')->json('placeholders'));
        $this->assertSame(2, AuditLog::where('action', 'medicine_image.placeholders_changed')->count());
    }
}
