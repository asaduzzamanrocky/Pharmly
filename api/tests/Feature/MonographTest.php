<?php

namespace Tests\Feature;

use App\Console\Commands\PreflightCommand;
use App\Models\AuditLog;
use App\Models\Brand;
use App\Models\Generic;
use App\Models\GenericMonograph;
use App\Models\Medicine;
use App\Services\Monographs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

/** Part 3: generic monographs: statuses, review rules, openFDA drafts (fixtures, no network), what the storefront and the POS may show. */
class MonographTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    private function fixture(string $name): array
    {
        return json_decode((string) file_get_contents(base_path("tests/Fixtures/openfda/$name.json")), true);
    }

    private function generic(string $name = 'Paracetamol'): Generic
    {
        return Generic::create(['name' => $name]);
    }

    private function saveText(Generic $g, array $sections, ?object $as = null)
    {
        return $this->asStaff($as ?? $this->staff('Pharmacist'))->putJson("/api/monographs/generic/{$g->id}", ['sections' => $sections]);
    }

    private function reviewed(Generic $g, array $en = ['overview' => 'A pain reliever.', 'indications' => 'Pain and fever.']): void
    {
        $sections = collect($en)->map(fn ($t) => ['en' => "<p>$t</p>"])->all();
        $pharmacist = $this->staff('Pharmacist');
        $this->saveText($g, $sections, $pharmacist)->assertOk();
        $this->asStaff($pharmacist)->postJson("/api/monographs/generic/{$g->id}/review")->assertOk();
    }

    // ---- roles ----

    public function test_only_admin_and_pharmacist_edit_and_review_and_manager_can_read_the_queue(): void
    {
        $g = $this->generic();
        $this->getJson('/api/monographs')->assertUnauthorized();
        foreach (['Cashier', 'Delivery'] as $role) {
            $u = $this->staff($role);
            $this->asStaff($u)->getJson('/api/monographs')->assertForbidden();
            $this->saveText($g, ['overview' => ['en' => 'x']], $u)->assertForbidden();
        }
        $manager = $this->staff('Manager');
        $this->asStaff($manager)->getJson('/api/monographs')->assertOk();
        $this->saveText($g, ['overview' => ['en' => 'x']], $manager)->assertForbidden();
        $this->asStaff($manager)->postJson("/api/monographs/generic/{$g->id}/review")->assertForbidden();
        $this->asStaff($manager)->postJson('/api/monographs/bulk-review', ['generic_ids' => [$g->id]])->assertForbidden();
        $this->asStaff($manager)->postJson('/api/monographs/import-openfda', [])->assertForbidden();
        foreach (['Admin', 'Pharmacist'] as $role) {
            $this->saveText($g, ['overview' => ['en' => "by $role"]], $this->staff($role))->assertOk();
        }
    }

    // ---- statuses ----

    public function test_a_saved_text_is_a_draft_it_must_have_english_text_to_be_reviewed_and_any_later_edit_sets_it_back_to_draft(): void
    {
        $g = $this->generic();
        $pharmacist = $this->staff('Pharmacist');
        $this->asStaff($pharmacist)->postJson("/api/monographs/generic/{$g->id}/review")->assertNotFound();      // nothing written yet
        $this->saveText($g, ['overview' => ['bn' => 'BN ONLY']], $pharmacist)->assertOk()->assertJsonPath('status', 'draft');
        $this->asStaff($pharmacist)->postJson("/api/monographs/generic/{$g->id}/review")->assertUnprocessable();    // no English text
        $this->saveText($g, ['overview' => ['en' => '<p>English text</p>']], $pharmacist)->assertOk();
        $res = $this->asStaff($pharmacist)->postJson("/api/monographs/generic/{$g->id}/review")->assertOk()->assertJsonPath('status', 'reviewed');
        $this->assertSame($pharmacist->name, $res->json('reviewed_by'));

        // the same text again is not a change
        $this->saveText($g, ['overview' => ['en' => '<p>English text</p>']], $pharmacist)->assertOk()->assertJsonPath('status', 'reviewed');
        // a real change in either language sends it back to draft and clears who reviewed it
        $this->saveText($g, ['overview' => ['bn' => 'NEW BN TEXT']], $pharmacist)->assertOk()->assertJsonPath('status', 'draft')->assertJsonPath('reviewed_by', null);
    }

    public function test_text_is_cleaned_and_audit_entries_name_the_sections_never_the_text(): void
    {
        $g = $this->generic();
        $this->saveText($g, ['indications' => ['en' => '<p onclick="x()">Secret clinical sentence</p><script>alert(1)</script>']])->assertOk();
        $this->assertSame('<p>Secret clinical sentence</p>', GenericMonograph::first()->sections['indications']['en']);
        $log = AuditLog::where('action', 'monograph.edited')->firstOrFail();
        $this->assertSame(['indications.en'], $log->meta['sections']);
        $this->assertStringNotContainsString('Secret clinical', json_encode($log->meta));
        $this->saveText($g, ['nonsense' => ['en' => 'x']])->assertUnprocessable();
    }

    public function test_bulk_review_marks_only_drafts_with_text_and_is_audited(): void
    {
        $a = $this->generic('A');
        $b = $this->generic('B');
        $c = $this->generic('C');
        $p = $this->staff('Pharmacist');
        $this->saveText($a, ['overview' => ['en' => 'a']], $p);
        $this->saveText($b, ['overview' => ['bn' => 'only bn']], $p);
        $res = $this->asStaff($p)->postJson('/api/monographs/bulk-review', ['generic_ids' => [$a->id, $b->id, $c->id]])->assertOk();
        $this->assertSame(1, $res->json('reviewed'));
        $this->assertSame('reviewed', GenericMonograph::where('generic_id', $a->id)->value('status'));
        $this->assertSame('draft', GenericMonograph::where('generic_id', $b->id)->value('status'));
        $this->assertNotNull(AuditLog::where('action', 'monograph.reviewed')->first());
    }

    // ---- the queue ----

    public function test_the_queue_filters_by_status_and_puts_best_selling_unreviewed_generics_first_with_the_coverage(): void
    {
        $para = $this->generic('Paracetamol');
        $other = $this->generic('Omeprazole');
        $m1 = $this->medicine('Napa Q', ['generic_id' => $para->id]);
        $m2 = $this->medicine('Seclo Q', ['generic_id' => $other->id]);
        $this->batch($m1, 100);
        $this->batch($m2, 100);
        $this->reviewed($para);
        $p = $this->staff('Pharmacist');
        $this->asStaff($p)->getJson('/api/monographs?status=reviewed')->assertOk()->assertJsonPath('page.total', 1);
        $this->asStaff($p)->getJson('/api/monographs?status=none')->assertJsonPath('page.data.0.name', 'Omeprazole');
        $this->asStaff($p)->getJson('/api/monographs?priority=1')->assertJsonPath('page.total', 1);            // reviewed ones are left out
        $this->assertSame(50, $this->asStaff($p)->getJson('/api/monographs')->json('coverage.percent'));        // one of two stocked medicines
    }

    // ---- openFDA drafts ----

    public function test_the_openfda_dry_run_saves_nothing_and_apply_saves_drafts_with_source_notice_and_licence_and_calls_no_real_network(): void
    {
        config(['monographs.delay_ms' => 0]);
        Http::preventStrayRequests();
        Http::fake(fn ($request) => str_contains(urldecode($request->url()), 'PARACETAMOL') || str_contains(urldecode($request->url()), 'Paracetamol') ? Http::response($this->fixture('paracetamol'), 200) : Http::response(['error' => ['code' => 'NOT_FOUND']], 404));
        $g = $this->generic('Paracetamol');
        $none = $this->generic('Unknownium');
        $p = $this->staff('Pharmacist');

        $dry = $this->asStaff($p)->postJson('/api/monographs/import-openfda', ['generic_ids' => [$g->id, $none->id]])->assertOk();
        $this->assertFalse($dry->json('applied'));
        $this->assertSame(0, GenericMonograph::count());
        $this->assertTrue($dry->json('rows.0.found'));
        $this->assertContains('indications', $dry->json('rows.0.sections'));
        $this->assertFalse($dry->json('rows.1.found'));

        $this->asStaff($p)->postJson('/api/monographs/import-openfda', ['generic_ids' => [$g->id, $none->id], 'apply' => true])->assertOk();
        $m = GenericMonograph::firstOrFail();
        $this->assertSame($g->id, $m->generic_id);
        $this->assertSame('draft', $m->status);
        $this->assertSame('openFDA', $m->source);
        $this->assertStringContainsString('fixture-set-0001', $m->source_url);
        $this->assertNotNull($m->retrieved_at);
        $this->assertStringContainsString('CC0', $m->licence_note);
        $this->assertStringContainsString('differ from Bangladesh', $m->notice);
        $this->assertSame('', $m->sections['indications']['bn']);                                  // nothing is translated
        $this->assertStringContainsString('<p>For the temporary relief of minor aches and pains.</p>', $m->sections['indications']['en']);
        $this->assertStringContainsString('<p>For the reduction of fever.</p>', $m->sections['indications']['en']);
        $this->assertNotNull(AuditLog::where('action', 'monograph.drafted')->first());
        Http::assertSentCount(4);                                                                  // two generics, asked once each time
    }

    public function test_openfda_text_is_escaped_warning_fields_are_joined_and_a_hand_edited_or_reviewed_text_is_never_overwritten(): void
    {
        config(['monographs.delay_ms' => 0]);
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response($this->fixture('omeprazole'), 200)]);
        $g = $this->generic('Omeprazole');
        $p = $this->staff('Pharmacist');
        $this->asStaff($p)->postJson('/api/monographs/import-openfda', ['generic_ids' => [$g->id], 'apply' => true])->assertOk();
        $m = GenericMonograph::firstOrFail();
        $this->assertStringContainsString('&lt;b&gt;only&lt;/b&gt;', $m->sections['indications']['en']);     // never raw HTML from outside
        $this->assertStringContainsString('gastric malignancy', $m->sections['warnings']['en']);
        $this->assertStringContainsString('Second warnings field', $m->sections['warnings']['en']);

        // a person edits it: the importer leaves it alone from now on
        $this->saveText($g, ['overview' => ['en' => 'Hand written']], $p)->assertOk();
        $before = GenericMonograph::first()->sections;
        $res = $this->asStaff($p)->postJson('/api/monographs/import-openfda', ['generic_ids' => [$g->id], 'apply' => true])->assertOk();
        $this->assertSame([], $res->json('rows'));
        $this->assertSame($before, GenericMonograph::first()->sections);
    }

    public function test_a_combination_generic_is_not_drafted_from_openfda_and_the_service_failing_is_reported_not_thrown(): void
    {
        config(['monographs.delay_ms' => 0]);
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response('boom', 500)]);
        $combo = $this->generic('Amoxicillin + Clavulanic Acid');
        $single = $this->generic('Cefixime');
        $res = $this->asStaff($this->staff('Admin'))->postJson('/api/monographs/import-openfda', ['generic_ids' => [$combo->id, $single->id], 'apply' => true])->assertOk();
        $this->assertCount(1, $res->json('rows'));
        $this->assertSame('Cefixime', $res->json('rows.0.generic'));
        $this->assertStringContainsString('did not answer', $res->json('rows.0.note'));
        $this->assertSame(0, GenericMonograph::count());
    }

    public function test_the_command_is_a_dry_run_by_default_and_apply_needs_an_admin_or_pharmacist_user(): void
    {
        config(['monographs.delay_ms' => 0]);
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response($this->fixture('paracetamol'), 200)]);
        $g = $this->generic('Paracetamol');
        $this->artisan('monograph:import-openfda', ['--generic' => [$g->id]])->assertSuccessful();
        $this->assertSame(0, GenericMonograph::count());
        $this->artisan('monograph:import-openfda', ['--generic' => [$g->id], '--apply' => true, '--user' => $this->staff('Cashier')->email])->assertFailed();
        $this->artisan('monograph:import-openfda', ['--generic' => [$g->id], '--apply' => true, '--user' => $this->staff('Pharmacist')->email])->assertSuccessful();
        $this->assertSame('draft', GenericMonograph::first()->status);
    }

    // ---- what customers see ----

    public function test_the_storefront_shows_facts_only_for_a_draft_and_the_description_sections_only_when_reviewed(): void
    {
        $g = $this->generic('Paracetamol');
        $maker = Brand::create(['name' => 'Beximco']);
        $m = $this->medicine('Napa Page', ['generic_id' => $g->id, 'brand_id' => $maker->id, 'pack_details' => '10 strips of 10 tablets', 'short_description' => 'Brand text', 'storage_note' => 'Keep dry']);
        $this->batch($m, 100);
        $other = $this->medicine('Ace Page', ['generic_id' => $g->id, 'strength' => '665 mg']);
        $this->batch($other, 50);

        $res = $this->getJson("/api/store/products/{$m->id}")->assertOk();
        $this->assertSame('Beximco', $res->json('facts.manufacturer'));
        $this->assertSame('10 strips of 10 tablets', $res->json('facts.pack_details'));
        $this->assertNull($res->json('description'));
        $this->assertSame(['Ace Page'], collect($res->json('other_brands'))->pluck('name')->all());

        // a draft is still not shown
        $this->saveText($g, ['overview' => ['en' => '<p>A pain reliever.</p>'], 'dosage' => ['en' => '<p>Dose text</p>', 'bn' => '<p>BN DOSE</p>']])->assertOk();
        $this->assertNull($this->getJson("/api/store/products/{$m->id}")->json('description'));

        // reviewed: the sections and the brand texts appear, Bangla where it exists
        $this->asStaff($this->staff('Pharmacist'))->postJson("/api/monographs/generic/{$g->id}/review")->assertOk();
        $d = $this->getJson("/api/store/products/{$m->id}")->json('description');
        $this->assertSame(['overview', 'dosage'], collect($d['sections'])->pluck('key')->all());
        $this->assertSame('Brand text', $d['short_description']);
        $this->assertSame('Keep dry', $d['storage_note']);
        $bn = $this->withHeaders(['X-Language' => 'bn'])->getJson("/api/store/products/{$m->id}")->json('description.sections');
        $this->assertSame('<p>BN DOSE</p>', collect($bn)->firstWhere('key', 'dosage')['html']);
        $this->assertSame('<p>A pain reliever.</p>', collect($bn)->firstWhere('key', 'overview')['html']);     // English where Bangla is empty

        // an edit takes it off the page again
        $this->saveText($g, ['overview' => ['en' => '<p>Changed</p>']])->assertOk();
        $this->assertNull($this->getJson("/api/store/products/{$m->id}")->json('description'));
    }

    public function test_a_combination_uses_its_own_reviewed_text_otherwise_the_reviewed_texts_of_its_components(): void
    {
        $a = $this->generic('Amoxicillin');
        $b = $this->generic('Clavulanic Acid');
        $combo = $this->generic('Amoxicillin + Clavulanic Acid');
        $m = $this->medicine('Augmentin Page', ['generic_id' => $combo->id]);
        $this->batch($m, 10);
        $this->assertSame([$a->id, $b->id], collect(app(Monographs::class)->syncComponents($combo))->pluck('id')->sort()->values()->all());

        $this->reviewed($a, ['overview' => 'Amoxicillin text']);
        $d = $this->getJson("/api/store/products/{$m->id}")->json('description');
        $this->assertSame(['Amoxicillin'], collect($d['components'])->pluck('generic')->all());      // only the reviewed component

        $this->reviewed($combo, ['overview' => 'Combined text written by a pharmacist']);
        $d = $this->getJson("/api/store/products/{$m->id}")->json('description');
        $this->assertSame([], $d['components']);
        $this->assertStringContainsString('Combined text', $d['sections'][0]['html']);
        $this->assertCount(2, $this->asStaff($this->staff('Pharmacist'))->getJson("/api/monographs/generic/{$combo->id}")->json('components'));
    }

    public function test_the_catalogue_review_gate_and_controlled_medicines_are_unchanged_by_a_reviewed_description(): void
    {
        $g = $this->generic('Paracetamol');
        $this->reviewed($g);
        $held = $this->medicine('Held Page', ['generic_id' => $g->id]);
        Medicine::whereKey($held->id)->update(['imported_unreviewed' => true]);        // held by the catalogue review gate
        $this->batch($held, 10);
        $this->getJson("/api/store/products/{$held->id}")->assertNotFound();                          // still hidden: no official controlled list yet

        $controlled = $this->medicine('Controlled Page', ['generic_id' => $g->id, 'is_controlled' => true]);
        $this->batch($controlled, 10);
        $res = $this->getJson("/api/store/products/{$controlled->id}")->assertOk();
        $this->assertTrue($res->json('controlled'));
        $this->assertArrayNotHasKey('description', $res->json());
        $this->assertSame([], $res->json('packs'));          // no price, pack or way to order

        // a visible brand never lists the held or controlled ones as other brands
        $visible = $this->medicine('Visible Page', ['generic_id' => $g->id]);
        $this->batch($visible, 10);
        $names = collect($this->getJson("/api/store/products/{$visible->id}")->json('other_brands'))->pluck('name')->all();
        $this->assertNotContains('Held Page', $names);
        $this->assertNotContains('Controlled Page', $names);
    }

    // ---- the POS and the go-live check ----

    public function test_the_pos_panel_gets_reviewed_text_for_the_pharmacist_and_only_the_state_for_a_draft(): void
    {
        $g = $this->generic('Paracetamol');
        $m = $this->medicine('Napa Pos Panel', ['generic_id' => $g->id]);
        $cashier = $this->staff('Cashier');
        $this->asStaff($cashier)->getJson("/api/pos/medicines/{$m->id}/monograph")->assertOk()->assertJsonPath('status', 'none');
        $this->saveText($g, ['overview' => ['en' => '<p>Draft text</p>']])->assertOk();
        $this->asStaff($cashier)->getJson("/api/pos/medicines/{$m->id}/monograph")->assertOk()->assertJsonPath('status', 'draft')->assertJsonPath('description', null);
        $this->asStaff($this->staff('Pharmacist'))->postJson("/api/monographs/generic/{$g->id}/review")->assertOk();
        $this->asStaff($cashier)->getJson("/api/pos/medicines/{$m->id}/monograph")->assertJsonPath('status', 'reviewed')->assertJsonPath('description.sections.0.key', 'overview');
    }

    public function test_the_preflight_warns_not_fails_with_the_percentage_of_stocked_medicines_that_have_a_reviewed_description(): void
    {
        $row = fn () => collect(app(PreflightCommand::class)->checks())->firstWhere('check', 'medicine descriptions');
        $this->assertSame('PASS', $row()['level']);                          // nothing stocked yet
        $g = $this->generic('Paracetamol');
        $m = $this->medicine('Napa Cov', ['generic_id' => $g->id]);
        $this->batch($m, 10);
        $this->assertSame('WARN', $row()['level']);
        $this->assertStringContainsString('0%', $row()['message']);
        $this->reviewed($g);
        $this->assertSame('PASS', $row()['level']);
    }

    public function test_the_brand_level_texts_are_saved_through_the_medicine_api(): void
    {
        $m = $this->medicine('Napa Texts');
        $admin = $this->staff('Admin');
        $this->asStaff($admin)->putJson("/api/medicines/{$m->id}", ['short_description' => 'Short', 'pack_details' => '10 x 10', 'storage_note' => 'Dry place'])->assertOk();
        $this->assertSame('Dry place', Medicine::find($m->id)->storage_note);
    }
}
