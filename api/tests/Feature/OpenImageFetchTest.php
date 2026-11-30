<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Generic;
use App\Models\ImageImportBatch;
use App\Models\Medicine;
use App\Models\MedicineImage;
use App\Services\Images\ImageSettings;
use App\Services\Images\LicencePolicy;
use App\Services\Images\OpenImageMatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\Concerns\MakesPictures;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

/**
 * The open-licence fetch, with a SAVED real Wikimedia Commons answer (tests/Fixtures/images/commons-search-paracetamol.json, recorded
 * 2026-12-01). No test touches the network: any other request fails.
 */
class OpenImageFetchTest extends TestCase
{
    use MakesPictures;
    use MakesStoreData;
    use RefreshDatabase;

    private Generic $paracetamol;

    private Medicine $napa;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Sleep::fake();
        Http::preventStrayRequests();
        $this->paracetamol = Generic::create(['name' => 'Paracetamol']);
        Generic::create(['name' => 'Aceclofenac']);
        $this->napa = $this->medicine('Napa', ['generic_id' => $this->paracetamol->id, 'generic_name' => 'Paracetamol', 'strength' => '500 mg']);
        $this->batch($this->napa, 50);
        app(ImageSettings::class)->set('images_fetch_contact', 'https://example.test/contact');
    }

    private function fixture(): array
    {
        return json_decode(file_get_contents(base_path('tests/Fixtures/images/commons-search-paracetamol.json')), true);
    }

    private function fakeCommons(?array $answer = null): void
    {
        $answer ??= $this->fixture();
        Http::fake([
            'commons.wikimedia.org/w/api.php*' => Http::response($answer),
            'thumb.wikimedia.org/*' => fn (Request $r) => Http::response($this->picture(crc32(parse_url($r->url(), PHP_URL_PATH))), 200, ['Content-Type' => 'image/jpeg']),
            'upload.wikimedia.org/*' => fn (Request $r) => Http::response($this->picture(crc32(parse_url($r->url(), PHP_URL_PATH))), 200, ['Content-Type' => 'image/jpeg']),
        ]);
    }

    private function allowShareAlike(): void
    {
        app(ImageSettings::class)->set('images_allow_cc_by_sa', '1');
        app(ImageSettings::class)->set('images_allow_cc_by', '1');
    }

    private function rowsByTitle(ImageImportBatch $b): array
    {
        return collect($b->report)->keyBy(fn ($r) => $r['title'])->all();
    }

    private function lastBatch(): ImageImportBatch
    {
        return ImageImportBatch::latest('id')->firstOrFail();
    }

    // ---- the licence allowlist ----

    public function test_only_public_domain_and_cc0_pass_by_default_and_nc_nd_and_unknown_never_do(): void
    {
        $policy = app(LicencePolicy::class);
        $this->assertTrue($policy->fromCode('pd', 'Public domain')['ok']);
        $this->assertTrue($policy->fromCode('cc0', 'CC0')['ok']);
        foreach (['cc-by-4.0', 'cc-by-sa-3.0', 'cc-by-nc-4.0', 'cc-by-nd-4.0', 'cc-by-nc-sa-3.0', 'gfdl', 'attribution', '', 'fair use'] as $code) {
            $this->assertFalse($policy->fromCode($code)['ok'], $code);
        }
        $this->allowShareAlike();
        $this->assertTrue($policy->fromCode('cc-by-sa-3.0')['ok']);
        $this->assertTrue($policy->fromCode('cc-by-4.0')['attribution']);
        foreach (['cc-by-nc-4.0', 'cc-by-nd-4.0', 'cc-by-nc-nd-4.0', 'gfdl', 'cc-by-sa-9.9', ''] as $code) {
            $this->assertFalse($policy->fromCode($code)['ok'], "$code is never allowed");
        }
        foreach (['CC BY-NC 4.0', 'CC-BY-ND', 'All rights reserved', 'Fair use', 'free for non-commercial use'] as $text) {
            $this->assertFalse($policy->fromText($text)['ok'], $text);
        }
        $this->assertSame('cc0', $policy->fromText('CC0, Wikimedia Commons')['code']);
        $this->assertNull($policy->fromText('Written permission from Acme on 2026-11-20')['code']);
    }

    // ---- matching ----

    public function test_the_matcher_is_strict(): void
    {
        $m = app(OpenImageMatcher::class);
        $meds = Medicine::where('generic_id', $this->paracetamol->id)->get();
        $eval = fn (string $t) => $m->evaluate($t, $this->paracetamol, $meds);

        $this->assertSame(['high', null], [$eval('Paracetamol 500 mg tablets')['confidence'], $eval('Paracetamol 500 mg tablets')['medicine_id']]);
        $this->assertSame($this->napa->id, $eval('Napa paracetamol 500mg tablet strip')['medicine_id']);
        $this->assertSame('high', $eval('Acetaminophen 500 mg tablet')['confidence'], 'a synonym');
        $this->assertSame('medium', $eval('A box of paracetamol')['confidence']);
        foreach (['Ibuprofen 400 mg tablet', 'Paracetamol 650', 'Paracetamol 650 mg tablets', 'Paracetamol 500 mg capsule', 'Aceclofenac and paracetamol tablet', 'Hydrocodone paracetamol 5-500 tablet', 'Paracetamol tablets and syrup'] as $bad) {
            $this->assertFalse($eval($bad)['ok'], $bad);
        }
        $this->assertSame('medium', $eval('Paracetamol 2017 photo')['confidence'], 'a year is not a strength');
    }

    // ---- the run ----

    public function test_the_default_allowlist_keeps_nothing_from_the_real_answer_and_a_dry_run_stores_and_downloads_nothing(): void
    {
        $this->fakeCommons();
        $this->artisan('images:fetch-open')->assertSuccessful();

        $batch = $this->lastBatch();
        $this->assertSame(['fetch', 'preview'], [$batch->kind, $batch->status]);
        $this->assertSame(0, $batch->counts['kept']);
        $this->assertSame(0, $batch->counts['would_keep'], 'public-domain files in this answer are hydrocodone or do not name paracetamol');
        $rows = $this->rowsByTitle($batch);
        $this->assertStringContainsString('controlled or scheduled ingredient (hydrocodone)', $rows['Hydrocodone-paracetamol-5-500.jpg']['reason']);
        $this->assertSame('CC BY-SA is switched off', $rows['Medication Paracetamol.JPG']['reason']);
        $this->assertStringContainsString('unknown licence', $rows['HydrocodoneAcetaminophenTablets.jpg']['reason']);
        $this->assertSame(0, MedicineImage::count());
        $this->assertSame([], Storage::disk('local')->allFiles('medicine-images/originals'));
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'thumb.wikimedia.org') || str_contains($r->url(), 'upload.wikimedia.org'));
        Http::assertSent(fn (Request $r) => str_contains($r->header('User-Agent')[0], 'https://example.test/contact') && ! str_contains($r->header('User-Agent')[0], 'Pharma') && str_contains($r->url(), 'maxlag=5'));
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'dailymed'));
        $csv = Storage::disk('local')->get($batch->report_path);
        $this->assertStringContainsString('source,generic,matched_medicine,title,licence,confidence,result,reason,source_url', $csv);
        $this->assertSame(1, AuditLog::where('action', 'medicine_image.fetch')->count());
    }

    public function test_apply_stores_only_pending_pictures_with_provenance_and_a_second_run_skips_them(): void
    {
        $this->allowShareAlike();
        $this->fakeCommons();
        $admin = $this->staff('Admin');
        $this->artisan('images:fetch-open', ['--apply' => true, '--user' => $admin->email])->assertSuccessful();

        $batch = $this->lastBatch();
        $rows = $this->rowsByTitle($batch);
        $this->assertSame('kept', $rows['Medication Paracetamol.JPG']['result'], $rows['Medication Paracetamol.JPG']['reason']);
        $this->assertSame('high', $rows['Medication Paracetamol.JPG']['confidence']);
        $this->assertSame('medium', $rows['Tylenol paracetamol sustained release tablets, Chinese version (20221212120513).jpg']['confidence']);
        $this->assertStringContainsString('names a number (650)', $rows['Paracetamol 650.jpg']['reason']);
        $this->assertStringContainsString('aceclofenac', $rows['Thiocolchicoside-Aceclofenac-Paracetamol Tablet - Howrah 20170920111151.jpg']['reason']);
        $this->assertSame('the generic is not named', $rows['Ultracet tablets.jpg']['reason']);

        $image = MedicineImage::where('source_url', 'https://commons.wikimedia.org/wiki/File:Medication_Paracetamol.JPG')->firstOrFail();
        $this->assertSame(['pending', 'wikimedia_commons', null, $this->paracetamol->id, 'cc-by-sa-3.0', 'tablet', '500mg', $batch->id],
            [$image->status, $image->source, $image->medicine_id, $image->generic_id, $image->licence_code, $image->match_form, $image->match_strength, $image->batch_id]);
        $this->assertSame('Mk2010, CC BY-SA 3.0, via Wikimedia Commons (resized)', $image->attribution_text);
        $this->assertSame('https://creativecommons.org/licenses/by-sa/3.0', $image->licence_url);
        $this->assertNotNull($image->original_path);
        $this->assertSame(0, MedicineImage::where('status', 'approved')->count(), 'nothing is approved automatically');

        // nothing pending is public
        $this->getJson("/api/store/products/{$this->napa->id}")->assertOk()->assertJsonPath('id', $this->napa->id)->assertJsonPath('image', null);
        $this->get("/api/store/medicine-images/{$image->token}/{$image->widths[0]}")->assertNotFound();

        $before = MedicineImage::count();
        $this->artisan('images:fetch-open', ['--apply' => true, '--user' => $admin->email])->assertSuccessful();
        $this->assertSame($before, MedicineImage::count());
        $this->assertSame('already fetched before', $this->rowsByTitle($this->lastBatch())['Medication Paracetamol.JPG']['reason']);
    }

    public function test_an_approved_generic_illustration_shows_only_on_the_matching_product_page_with_its_attribution(): void
    {
        $this->allowShareAlike();
        $this->fakeCommons();
        $this->artisan('images:fetch-open', ['--apply' => true, '--user' => $this->staff('Admin')->email])->assertSuccessful();
        $image = MedicineImage::where('confidence', 'high')->firstOrFail();
        $syrup = $this->medicine('Napa Syrup', ['generic_id' => $this->paracetamol->id, 'dosage_form' => 'Syrup', 'strength' => '120 mg/5 ml']);
        $other = $this->medicine('Ace', ['generic_id' => $this->paracetamol->id, 'strength' => '500 mg']);
        $this->batch($syrup, 10);
        $this->batch($other, 10);

        $this->asStaff($this->staff('Pharmacist'))->postJson("/api/medicine-images/{$image->id}/approve")->assertOk()->assertJsonPath('image.status', 'approved');
        $p = $this->getJson("/api/store/products/{$other->id}")->assertOk()->json('image');
        $this->assertTrue($p['illustrative']);
        $this->assertSame('Illustrative picture of the same ingredient and form. Your pack may look different.', $p['note']);
        $this->assertSame('Mk2010, CC BY-SA 3.0, via Wikimedia Commons (resized)', $p['attribution']['text']);
        $this->assertSame('https://creativecommons.org/licenses/by-sa/3.0', $p['attribution']['licence_url']);
        $this->assertSame(['image/avif', 'image/webp'], array_column($p['sources'], 'type'));
        $this->get($p['src'])->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get(explode(' ', $p['sources'][0]['srcset'])[0])->assertOk()->assertHeader('Content-Type', 'image/avif');
        $this->getJson("/api/store/products/{$syrup->id}")->assertOk()->assertJsonPath('id', $syrup->id)->assertJsonPath('image', null);
        // lists never show an illustration (there is no room for its label there)
        $this->assertSame([null, null, null], collect($this->getJson('/api/store/products')->json('data'))->pluck('image')->all());

        // a medicine's own approved photo wins over the illustration
        $this->asStaff($this->staff('Admin'))->post("/api/medicines/{$other->id}/image", ['file' => UploadedFile::fake()->image('own.jpg', 600, 600)], ['Accept' => 'application/json'])->assertCreated();
        $this->assertArrayNotHasKey('illustrative', $this->getJson("/api/store/products/{$other->id}")->json('image'));
    }

    public function test_the_brand_named_in_the_picture_links_it_to_that_medicine_only(): void
    {
        $this->allowShareAlike();
        $answer = $this->fixture();
        $page = collect($answer['query']['pages'])->firstWhere('title', 'File:Medication Paracetamol.JPG');
        $page['imageinfo'][0]['extmetadata']['ImageDescription']['value'] = 'Napa paracetamol 500 mg tablets, a strip';
        $this->fakeCommons(['query' => ['pages' => [$page]]]);
        $this->artisan('images:fetch-open', ['--apply' => true, '--user' => $this->staff('Admin')->email])->assertSuccessful();

        $row = MedicineImage::firstOrFail();
        $this->assertSame([$this->napa->id, null, 'high', 'pending'], [$row->medicine_id, $row->generic_id, $row->confidence, $row->status]);
    }

    public function test_controlled_medicines_are_never_asked_about(): void
    {
        $diazepam = Generic::create(['name' => 'Diazepam']);
        $this->medicine('Sedil', ['generic_id' => $diazepam->id, 'generic_name' => 'Diazepam', 'is_controlled' => true]);
        $listed = Generic::create(['name' => 'Ibuprofen']);
        $this->medicine('Reumafen', ['generic_id' => $listed->id, 'generic_name' => 'Ibuprofen', 'is_controlled' => true]);
        $this->fakeCommons(['batchcomplete' => true]);
        $this->artisan('images:fetch-open', ['--limit' => 50])->assertSuccessful();

        Http::assertNotSent(fn (Request $r) => str_contains(urldecode($r->url()), 'Diazepam') || str_contains(urldecode($r->url()), 'Sedil') || str_contains(urldecode($r->url()), 'Ibuprofen'));
        Http::assertSent(fn (Request $r) => str_contains(urldecode($r->url()), 'Paracetamol'));
    }

    public function test_nothing_is_sent_without_a_contact_and_only_an_admin_may_fetch(): void
    {
        app(ImageSettings::class)->set('images_fetch_contact', '');
        config(['images.fetch.contact' => '']);
        Http::fake();
        $this->artisan('images:fetch-open')->assertFailed();
        $this->artisan('images:fetch-open', ['--apply' => true])->assertFailed();
        $this->asStaff($this->staff('Admin'))->postJson('/api/medicine-images/fetch')->assertUnprocessable()->assertJsonValidationErrors('contact');
        Http::assertNothingSent();
        foreach (['Manager', 'Pharmacist', 'Cashier'] as $role) {
            $this->asStaff($this->staff($role))->postJson('/api/medicine-images/fetch')->assertForbidden();
        }
        $this->artisan('images:fetch-open', ['--apply' => true, '--user' => $this->staff('Pharmacist')->email])->assertFailed();
    }

    public function test_a_busy_service_is_retried_after_the_time_it_asks_and_downloads_only_come_from_the_sources_own_hosts(): void
    {
        $this->allowShareAlike();
        $answer = $this->fixture();
        $page = collect($answer['query']['pages'])->firstWhere('title', 'File:Medication Paracetamol.JPG');
        $page['imageinfo'][0]['thumburl'] = 'https://evil.example/x.jpg';
        $calls = 0;
        Http::fake(['commons.wikimedia.org/*' => function () use (&$calls, $page) {
            return ++$calls === 1 ? Http::response('slow down', 429, ['Retry-After' => '7']) : Http::response(['query' => ['pages' => [$page]]]);
        }]);
        $this->artisan('images:fetch-open', ['--apply' => true, '--user' => $this->staff('Admin')->email])->assertSuccessful();

        Sleep::assertSlept(fn ($d) => $d->totalSeconds == 7);
        $row = collect($this->lastBatch()->report)->firstWhere('title', 'Medication Paracetamol.JPG');
        $this->assertSame(['error', 'The picture address is not on the allowed host.'], [$row['result'], $row['reason']]);
        $this->assertSame(0, MedicineImage::count());
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'evil.example'));
    }

    public function test_dailymed_is_refused_without_a_recorded_clearance_and_is_then_only_ever_a_generic_illustration(): void
    {
        $this->fakeCommons(['batchcomplete' => true]);
        $this->artisan('images:fetch-open')->assertSuccessful();
        $this->assertStringContainsString('DailyMed was not asked', $this->lastBatch()->counts['notes'][0]);

        $admin = $this->staff('Admin');
        $this->asStaff($admin)->putJson('/api/medicine-images/settings', ['dailymed_cleared' => true, 'dailymed_note' => 'ok'])->assertUnprocessable();
        $this->asStaff($admin)->putJson('/api/medicine-images/settings', ['dailymed_cleared' => true, 'dailymed_note' => 'Cleared in writing by our lawyer on 2026-12-01'])->assertOk();
        $this->assertSame(1, AuditLog::where('action', 'medicine_image.settings_changed')->count());

        $setid = '12345678-1234-1234-1234-123456789012';
        Http::fake([
            'dailymed.nlm.nih.gov/dailymed/services/v2/spls.json*' => Http::response(['data' => [['setid' => $setid, 'title' => 'PARACETAMOL 500MG TABLET [US LABELER]']]]),
            "dailymed.nlm.nih.gov/dailymed/services/v2/spls/$setid/media.json*" => Http::response(['data' => ['media' => [['name' => 'napa-pill.jpg', 'mime_type' => 'image/jpeg', 'url' => "https://dailymed.nlm.nih.gov/dailymed/image.cfm?setid=$setid&name=napa-pill.jpg"]]]]),
            'dailymed.nlm.nih.gov/dailymed/image.cfm*' => Http::response($this->picture(7), 200, ['Content-Type' => 'image/jpeg']),
        ]);
        $this->artisan('images:fetch-open', ['--apply' => true, '--user' => $admin->email, '--source' => ['dailymed']])->assertSuccessful();

        $row = MedicineImage::firstOrFail();
        $this->assertSame(['dailymed', null, $this->paracetamol->id, 'pending'], [$row->source, $row->medicine_id, $row->generic_id, $row->status]);
        $this->assertStringContainsString('Illustrative, US product', $row->match_note);
        $this->asStaff($admin)->postJson("/api/medicine-images/{$row->id}/rematch", ['medicine_id' => $this->napa->id])->assertUnprocessable();
        $this->asStaff($admin)->postJson("/api/medicine-images/{$row->id}/approve", ['form' => 'tablet'])->assertOk();
        $this->assertSame('Illustrative picture of a US product with the same ingredient. It is not this product.', $this->getJson("/api/store/products/{$this->napa->id}")->json('image.note'));
    }
}
