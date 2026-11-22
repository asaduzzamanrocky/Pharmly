<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\ControlledGeneric;
use App\Models\Generic;
use App\Models\Medicine;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Services\Directory\MedicineDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

/** The public Medicine directory: separate from the shop, the POS and the inventory; information only; controlled items never. */
class MedicineDirectoryTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    private function on(array $more = []): void
    {
        $this->asStaff($this->staff('Admin'))->putJson('/api/directory/settings', ['enabled' => true] + $more)->assertOk();
        app('auth')->forgetGuards();
    }

    /** A medicine made by a catalogue import: held back from the shop by the review gate. */
    private function imported(string $name, array $extra = []): Medicine
    {
        $m = $this->medicine($name, $extra + ['is_online' => false]);
        $m->forceFill(['imported_unreviewed' => true])->save();

        return $m;
    }

    private function ids(string $url = '/api/public/directory/medicines'): array
    {
        return collect($this->getJson($url)->assertOk()->json('data'))->pluck('id')->all();
    }

    // ---- off by default -------------------------------------------------------------------------------------------------------

    public function test_the_directory_is_off_by_default_and_only_the_config_answers(): void
    {
        $m = $this->medicine('Napa');
        $this->getJson('/api/public/directory/config')->assertOk()->assertJsonPath('enabled', false)->assertJsonPath('indexable', false)->assertJsonMissingPath('title');
        foreach (['home', 'medicines', 'suggest?q=na', 'forms', "medicines/{$m->id}", 'sitemap/0'] as $path) {
            if ($path !== 'sitemap/0') {
                $this->getJson("/api/public/directory/$path")->assertNotFound();
            }
        }
        $this->getJson('/api/public/directory/sitemap')->assertOk()->assertJsonPath('chunks', 0);
    }

    public function test_defaults_are_the_safe_ones(): void
    {
        $s = $this->asStaff($this->staff('Admin'))->getJson('/api/directory/settings')->assertOk();
        $s->assertJsonPath('settings.enabled', false)->assertJsonPath('settings.show_prices', false)->assertJsonPath('settings.verified', false)->assertJsonPath('settings.interim_info_only', false)
            ->assertJsonPath('settings.disclaimer_en', 'General information only. Availability and price are confirmed by the pharmacy. Not a substitute for advice from a doctor or pharmacist.');
    }

    // ---- what is visible --------------------------------------------------------------------------------------------------------

    public function test_a_catalogue_medicine_held_by_the_review_gate_is_not_in_the_directory_until_the_official_list_is_loaded_or_the_interim_switch_is_on(): void
    {
        $shopOwn = $this->medicine('Napa');
        $held = $this->imported('Seclo');
        $this->on();

        $this->assertSame([$shopOwn->id], $this->ids());
        $this->getJson("/api/public/directory/medicines/{$held->id}")->assertNotFound();

        // the official list lifts the gate: the imported medicine appears
        ControlledGeneric::create(['name' => 'Morphine', 'name_key' => 'morphine', 'source' => 'DGDA', 'is_official' => true]);
        $this->assertEqualsCanonicalizing([$shopOwn->id, $held->id], $this->ids());
    }

    public function test_the_interim_switch_shows_the_unverified_catalogue_as_information_only_without_the_screened_names_and_never_enables_ordering_or_requests(): void
    {
        $plain = $this->imported('Seclo');
        $screened = $this->imported('Calmpose', ['generic_name' => 'Diazepam']);
        $combo = $this->imported('Painex', ['generic_name' => 'Paracetamol + Tramadol Hydrochloride']);
        $this->on(['interim_info_only' => true]);

        $this->assertSame([$plain->id], $this->ids());
        $this->getJson("/api/public/directory/medicines/{$screened->id}")->assertNotFound();
        $this->getJson("/api/public/directory/medicines/{$combo->id}")->assertNotFound();

        // the shop did not change: the unreviewed medicine is still held back and cannot be requested
        $this->getJson("/api/store/products/{$plain->id}")->assertNotFound();
        // it may be LISTED as information only (catalogue mode), never as something that can be bought or requested
        $listed = collect($this->getJson('/api/store/products')->json('data'))->firstWhere('id', $plain->id);
        $this->assertTrue($listed['catalogue_only'] ?? false);
        $this->assertFalse($listed['can_order_online']);
        [$token] = $this->registerCustomer();
        $this->as($token)->postJson('/api/store/requests', ['medicine_id' => $plain->id])->assertUnprocessable();
        $this->getJson('/api/public/directory/config')->assertJsonPath('requests_allowed', false);
    }

    public function test_controlled_medicines_are_never_returned_by_flag_by_list_by_id_by_search_or_in_the_sitemap_even_with_the_interim_switch_and_the_gate_off(): void
    {
        $generic = Generic::create(['name' => 'Fentanyl Citrate']);
        $byFlag = $this->medicine('FlagMed', ['is_controlled' => true]);
        $byList = $this->medicine('ListMed', ['generic_id' => $generic->id]);
        $byListName = $this->medicine('NameMed', ['generic_name' => 'Zolpidem']);
        $ok = $this->medicine('Napa');
        ControlledGeneric::create(['name' => 'Fentanyl Citrate', 'name_key' => 'fentanyl citrate', 'generic_id' => $generic->id, 'source' => 'DGDA', 'is_official' => true]);
        ControlledGeneric::create(['name' => 'Zolpidem', 'name_key' => 'zolpidem', 'source' => 'DGDA', 'is_official' => true]);
        $this->on(['interim_info_only' => true, 'verified' => true]);

        $this->assertSame([$ok->id], $this->ids());
        foreach ([$byFlag, $byList, $byListName] as $m) {
            $this->getJson("/api/public/directory/medicines/{$m->id}")->assertNotFound();
            $this->assertSame([], $this->ids('/api/public/directory/medicines?q='.urlencode($m->name)));
            $this->assertSame([], $this->getJson('/api/public/directory/suggest?q='.urlencode(substr($m->name, 0, 4)))->json());
        }
        $this->getJson("/api/public/directory/generics/{$generic->id}")->assertNotFound();

        $all = json_encode([$this->getJson('/api/public/directory/sitemap/0')->json(), $this->getJson('/api/public/directory/sitemap/1')->json(), $this->getJson('/api/public/directory/home')->json()]);
        foreach ([$byFlag, $byList, $byListName] as $m) {
            $this->assertStringNotContainsString("/medicine/{$m->id}-", $all);
        }
        $this->assertStringNotContainsString("/generic/{$generic->id}", $all);
    }

    public function test_a_medicine_that_becomes_controlled_disappears_at_once_even_from_the_cache(): void
    {
        $m = $this->medicine('Napa');
        $this->on();
        $this->assertSame([$m->id], $this->ids());     // cached now
        $m->update(['is_controlled' => true]);
        $this->assertSame([], $this->ids());
        $this->getJson("/api/public/directory/medicines/{$m->id}")->assertNotFound();
    }

    public function test_inactive_medicines_are_not_listed(): void
    {
        $this->medicine('Gone', ['is_active' => false]);
        $this->on();
        $this->assertSame([], $this->ids());
    }

    // ---- safe fields, prices, stock -----------------------------------------------------------------------------------------------

    public function test_only_safe_public_fields_are_returned_and_prices_are_hidden_by_default(): void
    {
        $m = $this->medicine('Napa', ['generic_name' => 'Paracetamol']);
        $this->batch($m, 500);
        $this->on();

        $json = $this->getJson("/api/public/directory/medicines/{$m->id}")->assertOk()->assertJsonPath('in_stock', true)->assertJsonMissingPath('price');
        $text = json_encode($json->json());
        foreach (['purchase_price', 'qty_available', 'batch_no', 'stock_qty', 'expiry', 'selling_price', 'mrp', 'barcode', '"stock"'] as $leak) {
            $this->assertStringNotContainsString($leak, $text, "leaked $leak");
        }
        $list = $this->getJson('/api/public/directory/medicines')->assertOk();
        $this->assertArrayNotHasKey('price', $list->json('data.0'));

        // an Admin switches catalogue prices on (audited)
        $this->on(['show_prices' => true]);
        $this->getJson("/api/public/directory/medicines/{$m->id}")->assertJsonPath('price.per_unit', '2.50')->assertJsonPath('price.per_strip', '25.00');
    }

    public function test_a_stocked_medicine_links_to_the_shop_and_a_directory_only_one_says_ask_the_pharmacist_with_in_stock_alternatives(): void
    {
        $generic = Generic::create(['name' => 'Paracetamol']);
        $stocked = $this->medicine('Napa', ['generic_id' => $generic->id]);
        $this->batch($stocked, 500);
        $out = $this->medicine('Ace', ['generic_id' => $generic->id]);
        $this->on();

        $this->getJson("/api/public/directory/medicines/{$stocked->id}")->assertJsonPath('in_stock', true)->assertJsonPath('in_shop', true)->assertJsonPath('alternatives', []);
        $d = $this->getJson("/api/public/directory/medicines/{$out->id}")->assertJsonPath('in_stock', false)->assertJsonPath('in_shop', false)->assertJsonPath('can_request', true);
        $this->assertSame([$stocked->id], collect($d->json('alternatives'))->pluck('id')->all());

        // the shop page links back to its directory entry
        $this->getJson("/api/store/products/{$stocked->id}")->assertOk()->assertJsonPath('directory.id', $stocked->id);
    }

    public function test_the_directory_page_for_a_catalogue_only_medicine_has_no_order_path(): void
    {
        $m = $this->imported('Seclo');
        $this->on(['interim_info_only' => true]);
        $r = $this->getJson("/api/public/directory/medicines/{$m->id}")->assertOk();
        $this->assertFalse($r->json('in_shop'));
        $this->assertFalse($r->json('can_request'));           // gated: no Request button
        $this->assertArrayNotHasKey('packs', $r->json());       // no pack / cart data
        $this->assertSame(0, Batch::count());
    }

    // ---- listing, letters, search, filters ---------------------------------------------------------------------------------------

    public function test_a_to_z_search_filters_and_generic_page(): void
    {
        $g = Generic::create(['name' => 'Paracetamol']);
        $a = $this->medicine('Napa', ['generic_id' => $g->id, 'generic_name' => 'Paracetamol', 'dosage_form' => 'Tablet', 'strength' => '500 mg']);
        $b = $this->medicine('Napa Extra', ['generic_id' => $g->id, 'generic_name' => 'Paracetamol', 'dosage_form' => 'Syrup', 'strength' => '120 mg']);
        $c = $this->medicine('Zimax', ['generic_name' => 'Azithromycin']);
        $this->on();

        $home = $this->getJson('/api/public/directory/home')->assertOk();
        $this->assertSame(['N', 'Z'], collect($home->json('letters'))->pluck('letter')->all());
        $this->assertSame('Paracetamol', $home->json('popular_generics.0.name'));

        $this->assertSame([$a->id, $b->id], $this->ids('/api/public/directory/medicines?letter=N'));
        $this->assertSame([$c->id], $this->ids('/api/public/directory/medicines?letter=z'));
        $this->assertSame([$b->id], $this->ids('/api/public/directory/medicines?form=Syrup'));
        $this->assertSame([$a->id, $b->id], $this->ids('/api/public/directory/medicines?generic_id='.$g->id));
        $this->assertContains($a->id, $this->ids('/api/public/directory/medicines?q=parac'));           // generic prefix
        $this->assertSame([$a->id], $this->ids('/api/public/directory/medicines?q='.urlencode('napa 500')));
        $this->assertContains($c->id, $this->ids('/api/public/directory/medicines?q=zimaxx'));          // typo
        $this->assertSame(['Napa', 'Napa Extra'], collect($this->getJson('/api/public/directory/suggest?q=nap')->json())->pluck('name')->all());

        $gp = $this->getJson("/api/public/directory/generics/{$g->id}")->assertOk();
        $this->assertSame(['500 mg', '120 mg'], $gp->json('strengths'));
        $this->assertEqualsCanonicalizing(['Tablet', 'Syrup'], $gp->json('forms'));
        $this->assertCount(2, $gp->json('medicines'));
        $this->getJson('/api/public/directory/medicines?letter=%3B')->assertUnprocessable();
    }

    public function test_the_monograph_only_shows_reviewed_text(): void
    {
        $g = Generic::create(['name' => 'Paracetamol']);
        $m = $this->medicine('Napa', ['generic_id' => $g->id]);
        $this->on();
        $this->assertNull($this->getJson("/api/public/directory/medicines/{$m->id}")->json('description'));
    }

    // ---- settings: Admin only, audited ---------------------------------------------------------------------------------------------

    public function test_only_an_admin_manages_the_directory_and_every_change_is_audited_with_old_and_new(): void
    {
        foreach (['Manager', 'Pharmacist', 'Cashier'] as $role) {
            $this->asStaff($this->staff($role))->getJson('/api/directory/settings')->assertForbidden();
            $this->asStaff($this->staff($role))->putJson('/api/directory/settings', ['enabled' => true])->assertForbidden();
        }
        app('auth')->forgetGuards();
        $this->getJson('/api/directory/settings')->assertUnauthorized();

        $admin = $this->staff('Admin');
        $res = $this->asStaff($admin)->putJson('/api/directory/settings', ['enabled' => true, 'interim_info_only' => true, 'title_en' => 'Find a medicine', 'sections' => ['alternatives' => false]])->assertOk();
        $res->assertJsonPath('settings.enabled', true)->assertJsonPath('settings.sections.alternatives', false)->assertJsonPath('settings.sections.search', true);

        $log = AuditLog::where('action', 'directory.settings.changed')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame($admin->id, $log->user_id);
        $changes = $log->meta['changes'];
        $this->assertSame(['old' => '0', 'new' => '1'], $changes['directory_interim_info_only']);
        $this->assertSame(['old' => '0', 'new' => '1'], $changes['directory_enabled']);
        $this->assertSame('Find a medicine', $changes['directory_title_en']['new']);

        // no change, no entry
        $count = AuditLog::where('action', 'directory.settings.changed')->count();
        $this->asStaff($admin)->putJson('/api/directory/settings', ['enabled' => true])->assertOk();
        $this->assertSame($count, AuditLog::where('action', 'directory.settings.changed')->count());

        $this->asStaff($admin)->putJson('/api/directory/settings', ['hero_image' => 'brand:does-not-exist'])->assertUnprocessable();
        $this->asStaff($admin)->putJson('/api/directory/settings', ['sections' => ['nope' => true]])->assertUnprocessable();
    }

    public function test_the_counts_name_what_is_visible_hidden_as_controlled_and_hidden_by_the_gate_or_the_screen(): void
    {
        $this->medicine('Napa');
        $this->medicine('Flagged', ['is_controlled' => true]);
        $this->imported('Seclo');
        $this->imported('Calmpose', ['generic_name' => 'Diazepam']);

        $c = $this->asStaff($this->staff('Admin'))->getJson('/api/directory/settings')->assertOk()->json('counts');
        $this->assertSame(['total' => 4, 'visible' => 1, 'controlled' => 1, 'held_by_screen' => 0, 'held_by_gate' => 2], $c);

        $this->on(['interim_info_only' => true]);
        $c = $this->asStaff($this->staff('Admin'))->getJson('/api/directory/settings')->json('counts');
        $this->assertSame(['total' => 4, 'visible' => 2, 'controlled' => 1, 'held_by_screen' => 1, 'held_by_gate' => 0], $c);
    }

    // ---- SEO: noindex until verified, chunked sitemap -------------------------------------------------------------------------------

    public function test_the_sitemap_is_empty_until_the_directory_is_verified_then_it_is_chunked(): void
    {
        $this->medicine('Napa');
        $this->medicine('Ace');
        $this->on();
        $this->getJson('/api/public/directory/config')->assertJsonPath('indexable', false);
        $this->getJson('/api/public/directory/sitemap')->assertJsonPath('chunks', 0);
        $this->getJson('/api/public/directory/sitemap/1')->assertNotFound();

        $this->on(['verified' => true]);
        $this->getJson('/api/public/directory/config')->assertJsonPath('indexable', true);
        $info = $this->getJson('/api/public/directory/sitemap')->assertOk()->assertJsonPath('per_file', 5000)->assertJsonPath('chunks', 2)->json();
        $this->assertSame(2, $info['chunks']);
        $static = collect($this->getJson('/api/public/directory/sitemap/0')->json('paths'))->pluck('path')->all();
        $this->assertContains('/directory', $static);
        $this->assertContains('/directory/letter/a', $static);
        $meds = collect($this->getJson('/api/public/directory/sitemap/1')->json('paths'))->pluck('path')->all();
        $this->assertCount(2, $meds);
        $this->assertStringStartsWith('/directory/medicine/', $meds[0]);
    }

    // ---- the shop's Medicines list in catalogue mode ----------------------------------------------------------------------------------------

    public function test_the_medicines_list_shows_catalogue_only_medicines_as_information_only_when_the_directory_and_the_interim_switch_are_on(): void
    {
        $stocked = $this->medicine('Napa');
        $this->batch($stocked, 100);
        $plain = $this->imported('Seclo');
        $screened = $this->imported('Calmpose', ['generic_name' => 'Diazepam']);
        $flagged = $this->medicine('Flagged', ['is_controlled' => true]);
        $names = fn () => collect($this->getJson('/api/store/products?per_page=48')->assertOk()->json('data'))->keyBy('id');

        // directory off: exactly the shop as before
        $this->assertEqualsCanonicalizing([$stocked->id], $names()->keys()->all());

        $this->on(['interim_info_only' => true]);
        $rows = $names();
        $this->assertEqualsCanonicalizing([$stocked->id, $plain->id], $rows->keys()->all());
        $this->assertNotContains($screened->id, $rows->keys()->all());
        $this->assertNotContains($flagged->id, $rows->keys()->all());

        $info = $rows[$plain->id];
        $this->assertTrue($info['catalogue_only']);
        $this->assertFalse($info['in_stock']);
        $this->assertFalse($info['can_order_online']);
        $this->assertFalse($info['can_request']);
        $this->assertSame([], $info['packs']);
        $this->assertNull($info['price_per_unit']);
        $this->assertSame($plain->id, $info['directory']['id']);
        $this->assertArrayNotHasKey('catalogue_only', $rows[$stocked->id]);

        // still not orderable or requestable, and its shop page does not exist
        $this->getJson("/api/store/products/{$plain->id}")->assertNotFound();
        [$token] = $this->registerCustomer();
        $this->as($token)->postJson('/api/store/requests', ['medicine_id' => $plain->id])->assertUnprocessable();
        $this->assertSame(1, \App\Models\Batch::count());
    }

    // ---- the editable menu ---------------------------------------------------------------------------------------------------------------

    public function test_the_menu_link_to_the_directory_appears_only_while_the_directory_is_on(): void
    {
        $this->artisan('storefront:starter')->assertSuccessful();
        $urls = fn () => collect($this->getJson('/api/store/config')->assertOk()->json('menus.header'))->pluck('url')->all();

        $this->assertNotContains('/directory', $urls());
        $this->on();
        $this->assertContains('/directory', $urls());
    }

    // ---- shop, POS and inventory unchanged ----------------------------------------------------------------------------------------------

    public function test_the_shop_the_pos_and_the_inventory_list_are_exactly_the_same_with_the_directory_on_or_off(): void
    {
        $stocked = $this->medicine('Napa');
        $this->batch($stocked, 100);
        $this->imported('Seclo');
        $admin = $this->staff('Admin');

        $snapshot = function () use ($admin) {
            return [
                // the shop's own rows (information-only catalogue rows are a deliberate addition when the directory is on)
                collect($this->getJson('/api/store/products')->json('data'))->reject(fn ($r) => $r['catalogue_only'] ?? false)->values()->all(),
                $this->asStaff($admin)->getJson('/api/catalogue/search?q=Seclo')->json(),
                $this->asStaff($admin)->getJson('/api/medicines')->json('total') ?? $this->asStaff($admin)->getJson('/api/medicines')->json(),
                $this->asStaff($admin)->getJson('/api/batches')->json(),
            ];
        };
        $before = $snapshot();
        $this->on(['interim_info_only' => true, 'show_prices' => true, 'verified' => true]);
        $after = $snapshot();

        // the shop list differs only by the new "directory" link on a product page, which is not in the list
        $this->assertEquals($before, $after);
        $this->assertSame(1, Batch::count());
        $this->assertSame(0, StockMovement::where('reason', 'like', '%directory%')->count());
    }

    // ---- speed: 22,000 rows ---------------------------------------------------------------------------------------------------------------

    public function test_listing_search_and_pages_are_fast_with_22000_medicines(): void
    {
        RateLimiter::clear('x');
        $unit = Unit::firstOrCreate(['name' => 'Tablet'], ['abbreviation' => 'tab'])->id;
        $generics = [];
        for ($g = 1; $g <= 1500; $g++) {
            $generics[] = ['id' => $g, 'name' => 'Generic '.$g.' '.chr(65 + $g % 26), 'created_at' => now(), 'updated_at' => now()];
        }
        DB::table('generics')->insert($generics);
        $rows = [];
        $words = ['Napa', 'Seclo', 'Ace', 'Zimax', 'Losectil', 'Maxpro', 'Fexo', 'Monas', 'Cef', 'Azit'];
        for ($i = 1; $i <= 22000; $i++) {
            $rows[] = ['name' => $words[$i % 10].' '.$i, 'generic_name' => 'Generic '.(($i % 1500) + 1), 'generic_id' => ($i % 1500) + 1, 'dosage_form' => ['Tablet', 'Capsule', 'Syrup'][$i % 3], 'strength' => (($i % 5) * 100 + 100).' mg',
                'unit_id' => $unit, 'mrp' => 2.5, 'selling_price' => 2, 'is_active' => 1, 'imported_unreviewed' => 0, 'created_at' => now(), 'updated_at' => now()];
            if (count($rows) === 1000) {
                DB::table('medicines')->insert($rows);
                $rows = [];
            }
        }
        $this->on();
        MedicineDirectory::bump();

        $timed = function (string $url) {
            $t = microtime(true);
            $this->getJson($url)->assertOk();

            return (microtime(true) - $t) * 1000;
        };
        $ms = [
            'home' => $timed('/api/public/directory/home'),
            'letter' => $timed('/api/public/directory/medicines?letter=N'),
            'search' => $timed('/api/public/directory/medicines?q=nap'),
            'suggest' => $timed('/api/public/directory/suggest?q=seclo'),
            'form' => $timed('/api/public/directory/medicines?form=Syrup&page=3'),
            'generic' => $timed('/api/public/directory/generics/7'),
        ];
        foreach ($ms as $name => $t) {
            $this->assertLessThan(600, $t, "$name took ".round($t).' ms');
        }
        $this->assertSame(22000, Cache::remember('x', 1, fn () => $this->getJson('/api/public/directory/medicines?per_page=1')->json('total')));
    }
}
