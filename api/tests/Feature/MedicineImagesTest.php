<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Medicine;
use App\Models\MedicineImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

/** Step 3: medicine photos: upload checks, resizing, storage, public delivery, bulk by file name or barcode, and what the storefront receives. */
class MedicineImagesTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    private array $json = ['Accept' => 'application/json'];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function pic(string $name = 'photo.jpg', int $w = 1600, int $h = 1200): UploadedFile
    {
        return UploadedFile::fake()->image($name, $w, $h);
    }

    /** A real file on disk that only claims to be a picture (the framework's fake() trusts the name). */
    private function disguised(string $name, string $content, string $claims = 'image/jpeg'): UploadedFile
    {
        $p = tempnam(sys_get_temp_dir(), 'mi');
        file_put_contents($p, $content);

        return new UploadedFile($p, $name, $claims, null, true);
    }

    /** Every width in every public format, plus the private original. @return list<string> */
    private function expectedFiles(MedicineImage $row): array
    {
        $files = [$row->original_path];
        foreach ($row->widths as $w) {
            foreach ($row->formats as $f) {
                $files[] = "medicine-images/{$row->token}-$w.$f";
            }
        }
        sort($files);

        return $files;
    }

    /** @return list<string> */
    private function storedFiles(): array
    {
        $files = Storage::disk('local')->allFiles('medicine-images');
        sort($files);

        return $files;
    }

    private function upload(Medicine $m, UploadedFile $f, array $extra = [], ?object $as = null)
    {
        return $this->asStaff($as ?? $this->staff('Admin'))->post("/api/medicines/{$m->id}/image", ['file' => $f] + $extra, $this->json);
    }

    // ---- who may ----

    public function test_only_admin_and_manager_manage_photos_and_guests_cannot(): void
    {
        $m = $this->medicine('Napa');
        $this->postJson("/api/medicines/{$m->id}/image", [])->assertUnauthorized();
        foreach (['Pharmacist', 'Cashier', 'Delivery'] as $role) {
            $u = $this->staff($role);
            $this->upload($m, $this->pic(), [], $u)->assertForbidden();
            $this->asStaff($u)->getJson("/api/medicines/{$m->id}/image")->assertForbidden();
            $this->asStaff($u)->deleteJson("/api/medicines/{$m->id}/image")->assertForbidden();
            $this->asStaff($u)->post('/api/medicine-images/bulk/preview', ['files' => [$this->pic()]], $this->json)->assertForbidden();
            $this->asStaff($u)->postJson('/api/medicine-images/bulk/apply', ['batch' => str_repeat('a', 24), 'items' => []])->assertForbidden();
        }
        $this->assertSame(0, MedicineImage::count());
        $this->upload($m, $this->pic(), [], $this->staff('Manager'))->assertCreated();
    }

    // ---- the upload ----

    public function test_a_photo_is_checked_resized_to_several_widths_and_stored_privately_under_random_names(): void
    {
        $m = $this->medicine('Napa', ['strength' => '500 mg']);
        $res = $this->upload($m, $this->pic('IMG 001 ../../evil.jpg', 1600, 1200), ['alt_en' => 'Napa 500 mg strip', 'alt_bn' => 'নাপা স্ট্রিপ'])->assertCreated();
        $res->assertJsonPath('image.widths', [160, 320, 640])->assertJsonPath('image.alt_en', 'Napa 500 mg strip')->assertJsonPath('image.alt_bn', 'নাপা স্ট্রিপ');

        $row = MedicineImage::firstOrFail();
        $this->assertMatchesRegularExpression('/^[a-z0-9]{32}$/', $row->token);
        $files = Storage::disk('local')->allFiles('medicine-images');
        sort($files);
        $this->assertSame($this->expectedFiles($row), $files, 'only generated names, nothing of the uploaded name');
        $this->assertSame(['jpg', 'webp', 'avif'], $row->formats);
        $this->assertSame("medicine-images/originals/{$row->token}.jpg", $row->original_path, 'the file as received is kept privately');
        $this->assertSame(['approved', 'own_photo'], [$row->status, $row->source]);
        foreach ([160 => 120, 320 => 240, 640 => 480] as $w => $h) {
            [$fw, $fh, $type] = getimagesizefromstring(Storage::disk('local')->get("medicine-images/{$row->token}-$w.jpg"));
            $this->assertSame([$w, $h, IMAGETYPE_JPEG], [$fw, $fh, $type], "variant $w");
        }
        $this->assertSame([640, 480], [$row->width, $row->height]);
        $this->assertSame([], Storage::disk('public')->allFiles('medicine-images'), 'nothing on the public disk');
    }

    public function test_a_small_picture_is_never_made_larger(): void
    {
        $m = $this->medicine('Napa');
        $this->upload($m, $this->pic('a.png', 400, 300))->assertCreated()->assertJsonPath('image.widths', [160, 320, 400]);
        $n = $this->medicine('Seclo');
        $this->upload($n, $this->pic('b.png', 120, 120))->assertCreated()->assertJsonPath('image.widths', [120]);
    }

    public function test_pictures_that_are_not_pictures_or_are_wrongly_sized_are_refused(): void
    {
        $m = $this->medicine('Napa');
        foreach ([
            $this->disguised('a.jpg', '<?php echo shell_exec($_GET["c"]); ?>'),
            $this->disguised('b.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'image/png'),
            $this->disguised('c.jpg', "GIF89a\x01\x00\x01\x00\x00\x00\x00;"),                                   // a GIF named .jpg
            $this->disguised('d.jpg', "MZ\x90\x00 a Windows program"),
            $this->disguised('e.webp', '', 'image/webp'),
            UploadedFile::fake()->create('f.pdf', 10, 'application/pdf'),
            UploadedFile::fake()->create('big.jpg', 6000, 'image/jpeg'),                                        // over 5 MB
            $this->pic('tiny.png', 60, 60),                                                                      // under 100 px
            $this->pic('wide.png', 8001, 120),                                                                   // over 8000 px
        ] as $bad) {
            $this->upload($m, $bad)->assertUnprocessable();
        }
        $this->asStaff($this->staff('Admin'))->post("/api/medicines/{$m->id}/image", [], $this->json)->assertUnprocessable();
        $this->assertSame(0, MedicineImage::count());
        $this->assertSame([], Storage::disk('local')->allFiles('medicine-images'));
    }

    public function test_replacing_removes_the_old_files_and_changes_the_address_and_alt_text_and_removal_are_audited(): void
    {
        $admin = $this->staff('Admin');
        $m = $this->medicine('Napa', ['strength' => '500 mg']);
        $this->upload($m, $this->pic(), ['alt_en' => 'first'], $admin)->assertCreated();
        $first = MedicineImage::firstOrFail()->token;

        $this->upload($m, $this->pic('new.jpg', 800, 800), [], $admin)->assertCreated();
        $second = MedicineImage::firstOrFail();
        $this->assertNotSame($first, $second->token, 'a new address for a new picture');
        $this->assertSame('first', $second->alt_en, 'the alt text is kept');
        $this->assertSame(1, MedicineImage::count());
        $this->assertSame($this->expectedFiles($second), $this->storedFiles());
        Storage::disk('local')->assertMissing("medicine-images/$first-640.jpg");
        Storage::disk('local')->assertMissing("medicine-images/originals/$first.jpg");

        $this->asStaff($admin)->putJson("/api/medicines/{$m->id}/image", ['alt_en' => 'Napa <b>strip</b>', 'alt_bn' => 'নাপা'])->assertOk()->assertJsonPath('image.alt_en', 'Napa strip');
        $this->asStaff($admin)->putJson("/api/medicines/{$m->id}/image", ['alt_en' => 'Napa strip'])->assertOk();    // unchanged: no entry

        $this->asStaff($admin)->deleteJson("/api/medicines/{$m->id}/image")->assertOk()->assertJsonPath('image', null);
        $this->assertSame(0, MedicineImage::count());
        $this->assertSame([], Storage::disk('local')->allFiles('medicine-images'));

        $actions = AuditLog::whereIn('action', ['medicine_image.added', 'medicine_image.replaced', 'medicine_image.alt_changed', 'medicine_image.removed'])->orderBy('id')->pluck('action')->all();
        $this->assertSame(['medicine_image.added', 'medicine_image.replaced', 'medicine_image.alt_changed', 'medicine_image.removed'], $actions);
        $this->assertSame($admin->id, AuditLog::where('action', 'medicine_image.added')->value('user_id'));
    }

    public function test_deleting_a_medicine_deletes_its_photo_files(): void
    {
        $m = $this->medicine('Napa');
        $this->upload($m, $this->pic())->assertCreated();
        $this->assertSame($this->expectedFiles(MedicineImage::firstOrFail()), $this->storedFiles());
        $m->delete();
        $this->assertSame(0, MedicineImage::count());
        $this->assertSame([], Storage::disk('local')->allFiles('medicine-images'));
    }

    // ---- public delivery ----

    public function test_the_photo_is_served_to_everyone_by_its_random_address_and_nothing_else_can_be_reached_this_way(): void
    {
        $m = $this->medicine('Napa');
        $this->upload($m, $this->pic())->assertCreated();
        $t = MedicineImage::firstOrFail()->token;
        app('auth')->forgetGuards();
        $this->flushHeaders();

        $res = $this->get("/api/store/medicine-images/$t/320")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertStringContainsString('immutable', $res->headers->get('Cache-Control'));
        $this->assertSame([320, 240], array_slice(getimagesizefromstring($res->getContent()), 0, 2));

        $this->get("/api/store/medicine-images/$t/999")->assertNotFound();          // a width that was not made
        $this->get("/api/store/medicine-images/$t/0")->assertNotFound();
        $this->get('/api/store/medicine-images/'.str_repeat('a', 32).'/320')->assertNotFound();
        $this->get('/api/store/medicine-images/short/320')->assertNotFound();
        $this->get('/api/store/medicine-images/..%2F..%2Fprescriptions%2Fx/320')->assertNotFound();
        $this->get('/api/store/medicine-images/'.strtoupper($t).'/320')->assertNotFound();
        $this->get("/storage/medicine-images/$t-320.jpg")->assertNotFound();       // not under any public folder
    }

    // ---- what the storefront receives ----

    public function test_the_catalogue_carries_the_photo_with_a_srcset_and_alt_text_in_the_visitors_language_or_null_for_the_placeholder(): void
    {
        $with = $this->medicine('Napa', ['strength' => '500 mg', 'dosage_form' => 'Tablet', 'is_online' => true]);
        $without = $this->medicine('Seclo', ['strength' => '20 mg', 'dosage_form' => 'Capsule', 'is_online' => true]);
        $this->batch($with, 50);
        $this->batch($without, 50);
        $this->upload($with, $this->pic(), ['alt_bn' => 'নাপা ৫০০ মি.গ্রা.'])->assertCreated();
        $t = MedicineImage::firstOrFail()->token;
        app('auth')->forgetGuards();
        $this->flushHeaders();

        $list = collect($this->getJson('/api/store/products?per_page=20')->assertOk()->json('data'))->keyBy('name');
        $this->assertNull($list['Seclo']['image'], 'no photo: the storefront draws the placeholder for the form');
        $this->assertSame('Capsule', $list['Seclo']['dosage_form']);
        $img = $list['Napa']['image'];
        $this->assertSame("/api/store/medicine-images/$t/640", $img['src']);
        $this->assertSame("/api/store/medicine-images/$t/160 160w, /api/store/medicine-images/$t/320 320w, /api/store/medicine-images/$t/640 640w", $img['srcset']);
        $this->assertSame([640, 480], [$img['width'], $img['height']], 'real size, so the page does not jump when it loads');
        $this->assertSame('Napa 500 mg', $img['alt'], 'no alt text entered: the name and strength');

        $this->assertSame('নাপা ৫০০ মি.গ্রা.', $this->withHeader('X-Language', 'bn')->getJson("/api/store/products/{$with->id}")->json('image.alt'));
        $this->assertSame('Napa 500 mg', $this->withHeader('X-Language', 'en')->getJson("/api/store/products/{$with->id}")->json('image.alt'));
    }

    public function test_a_controlled_medicine_never_shows_a_photo_online(): void
    {
        $c = $this->medicine('Diazepam', ['is_controlled' => true, 'is_online' => true]);
        $this->upload($c, $this->pic())->assertCreated();
        app('auth')->forgetGuards();
        $this->flushHeaders();
        $res = $this->getJson("/api/store/products/{$c->id}")->assertOk();
        $this->assertArrayNotHasKey('image', $res->json());
        $this->assertStringNotContainsString(MedicineImage::firstOrFail()->token, $this->getJson('/api/store/products?per_page=50')->getContent());
    }

    // ---- bulk by file name or barcode ----

    public function test_bulk_preview_matches_by_barcode_and_by_name_flags_ambiguous_missing_and_invalid_and_attaches_nothing(): void
    {
        $byCode = $this->medicine('Alpha', ['barcode' => '8901234567890']);
        $byName = $this->medicine('Napa Extra', ['strength' => '500 mg']);
        $twinA = $this->medicine('Twin', ['strength' => '10 mg']);
        $twinB = $this->medicine('Twin', ['strength' => '10 mg']);
        $this->medicine('Seclo', ['strength' => '20 mg']);
        $admin = $this->staff('Admin');

        $res = $this->asStaff($admin)->post('/api/medicine-images/bulk/preview', ['files' => [
            $this->pic('8901234567890.jpg', 500, 500),
            $this->pic('napa_extra-500mg.png', 500, 500),
            $this->pic('Seclo.jpg', 500, 500),                  // name only: matches "Seclo" (the strength is optional)
            $this->pic('Twin.jpg', 500, 500),
            $this->pic('nothing-like-it.jpg', 500, 500),
            $this->disguised('notes.jpg', 'just text'),
            $this->pic('small.png', 50, 50),
        ]], $this->json)->assertOk();

        $byFile = collect($res->json('files'))->keyBy('name');
        $this->assertSame(['matched', 'barcode', $byCode->id], [$byFile['8901234567890.jpg']['status'], $byFile['8901234567890.jpg']['by'], $byFile['8901234567890.jpg']['medicines'][0]['id']]);
        $this->assertSame(['matched', 'name', $byName->id], [$byFile['napa_extra-500mg.png']['status'], $byFile['napa_extra-500mg.png']['by'], $byFile['napa_extra-500mg.png']['medicines'][0]['id']]);
        $this->assertSame('matched', $byFile['Seclo.jpg']['status']);
        $this->assertSame('ambiguous', $byFile['Twin.jpg']['status']);
        $this->assertEqualsCanonicalizing([$twinA->id, $twinB->id], array_column($byFile['Twin.jpg']['medicines'], 'id'));
        $this->assertSame('not_found', $byFile['nothing-like-it.jpg']['status']);
        $this->assertSame('invalid', $byFile['notes.jpg']['status']);
        $this->assertNotEmpty($byFile['notes.jpg']['message']);
        $this->assertSame('invalid', $byFile['small.png']['status']);
        $this->assertSame(['matched' => 3, 'ambiguous' => 1, 'not_found' => 1, 'invalid' => 2], $res->json('counts'));

        $this->assertSame(0, MedicineImage::count(), 'a preview attaches nothing');
        // the preview picture is shown to staff only
        $url = $byFile['Seclo.jpg']['preview'];
        $this->asStaff($admin)->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        app('auth')->forgetGuards();
        $this->flushHeaders();
        $this->getJson($url)->assertUnauthorized();
        $this->asStaff($this->staff('Cashier'))->getJson($url)->assertForbidden();
    }

    public function test_bulk_apply_attaches_the_chosen_pictures_skips_medicines_that_have_one_unless_replace_and_writes_one_audit_entry(): void
    {
        $a = $this->medicine('Alpha', ['barcode' => '111']);
        $b = $this->medicine('Beta', ['barcode' => '222']);
        $c = $this->medicine('Gamma', ['barcode' => '333']);
        $admin = $this->staff('Admin');
        $this->upload($b, $this->pic('existing.jpg', 700, 700), [], $admin)->assertCreated();
        $existing = MedicineImage::where('medicine_id', $b->id)->value('token');
        $audits = AuditLog::count();

        $preview = $this->asStaff($admin)->post('/api/medicine-images/bulk/preview', ['files' => [$this->pic('111.jpg', 500, 500), $this->pic('222.jpg', 500, 500), $this->pic('333.jpg', 500, 500)]], $this->json)->assertOk();
        $batch = $preview->json('batch');
        $keys = collect($preview->json('files'))->pluck('key', 'name');
        $this->assertTrue(collect($preview->json('files'))->firstWhere('name', '222.jpg')['medicines'][0]['has_image'], 'the preview says Beta already has a photo');

        // choose only Alpha and Beta; Beta is skipped (it has one), Gamma was not chosen
        $res = $this->asStaff($admin)->postJson('/api/medicine-images/bulk/apply', ['batch' => $batch, 'source_note' => 'Photos taken in our shop', 'items' => [['key' => $keys['111.jpg'], 'medicine_id' => $a->id], ['key' => $keys['222.jpg'], 'medicine_id' => $b->id]]])->assertOk();
        $res->assertJsonPath('attached', 1)->assertJsonPath('skipped', 1)->assertJsonPath('failed', 0);
        $this->assertTrue(MedicineImage::where('medicine_id', $a->id)->exists());
        $this->assertSame($existing, MedicineImage::where('medicine_id', $b->id)->value('token'), 'Beta kept its photo');
        $this->assertFalse(MedicineImage::where('medicine_id', $c->id)->exists());
        $this->assertSame($audits + 1, AuditLog::count(), 'one audit entry for the whole action');
        $entry = AuditLog::where('action', 'medicine_image.bulk')->firstOrFail();
        $this->assertSame([1, 1, 0], [$entry->meta['attached'], $entry->meta['skipped'], $entry->meta['failed']]);
        $this->assertSame([], Storage::disk('local')->allFiles('medicine-images/tmp'), 'the preview folder is removed');

        // the same batch cannot be applied twice; a new one with "replace" does replace
        $this->asStaff($admin)->postJson('/api/medicine-images/bulk/apply', ['batch' => $batch, 'source_note' => 'Photos taken in our shop', 'items' => [['key' => $keys['333.jpg'], 'medicine_id' => $c->id]]])->assertOk()->assertJsonPath('attached', 0)->assertJsonPath('failed', 1);
        $p2 = $this->asStaff($admin)->post('/api/medicine-images/bulk/preview', ['files' => [$this->pic('222.jpg', 500, 500)]], $this->json)->json();
        $this->asStaff($admin)->postJson('/api/medicine-images/bulk/apply', ['batch' => $p2['batch'], 'source_note' => 'Photos taken in our shop', 'replace' => true, 'items' => [['key' => $p2['files'][0]['key'], 'medicine_id' => $b->id]]])->assertOk()->assertJsonPath('attached', 1);
        $this->assertNotSame($existing, MedicineImage::where('medicine_id', $b->id)->value('token'));
    }

    public function test_bulk_limits_and_bad_input(): void
    {
        $admin = $this->staff('Admin');
        $m = $this->medicine('Alpha', ['barcode' => '111']);
        $files = array_map(fn ($i) => $this->pic("$i.jpg", 120, 120), range(1, 51));
        $this->asStaff($admin)->post('/api/medicine-images/bulk/preview', ['files' => $files], $this->json)->assertUnprocessable();
        $this->asStaff($admin)->post('/api/medicine-images/bulk/preview', [], $this->json)->assertUnprocessable();
        $this->asStaff($admin)->postJson('/api/medicine-images/bulk/apply', ['batch' => '../../etc', 'items' => [['key' => 'abcdefghij', 'medicine_id' => $m->id]]])->assertUnprocessable();
        $this->asStaff($admin)->postJson('/api/medicine-images/bulk/apply', ['batch' => str_repeat('a', 24), 'items' => [['key' => '../x', 'medicine_id' => $m->id]]])->assertUnprocessable();
        $this->asStaff($admin)->getJson('/api/medicine-images/bulk/'.str_repeat('a', 24).'/abcdefghij')->assertNotFound();
        $this->asStaff($admin)->getJson('/api/medicine-images/bulk/..%2F../abcdefghij')->assertNotFound();
        $this->assertSame(0, MedicineImage::count());
    }

    public function test_old_preview_folders_are_cleaned_and_fresh_ones_and_real_photos_are_not(): void
    {
        $admin = $this->staff('Admin');
        $m = $this->medicine('Alpha', ['barcode' => '111']);
        $this->upload($m, $this->pic(), [], $admin)->assertCreated();
        $old = $this->asStaff($admin)->post('/api/medicine-images/bulk/preview', ['files' => [$this->pic('a.jpg', 300, 300)]], $this->json)->json('batch');
        $fresh = $this->asStaff($admin)->post('/api/medicine-images/bulk/preview', ['files' => [$this->pic('b.jpg', 300, 300)]], $this->json)->json('batch');
        // make the first one look two days old
        $file = Storage::disk('local')->path('medicine-images/tmp/'.$old);
        foreach (glob($file.'/*') as $f) {
            touch($f, time() - 2 * 86400);
        }
        $this->artisan('images:clean-temp')->assertSuccessful();
        $this->assertFalse(Storage::disk('local')->exists("medicine-images/tmp/$old"));
        $this->assertTrue(Storage::disk('local')->exists("medicine-images/tmp/$fresh"));
        $this->assertSame($this->expectedFiles(MedicineImage::firstOrFail()), array_values(array_filter($this->storedFiles(), fn ($f) => ! str_contains($f, '/tmp/'))), 'the real photo is untouched');
    }
}
