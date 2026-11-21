<?php

namespace Tests\Feature;

use App\Console\Commands\PreflightCommand;
use App\Models\AuditLog;
use App\Models\ControlledGeneric;
use App\Models\Generic;
use App\Models\StorefrontVersion;
use App\Services\ControlledList;
use App\Services\Storefront\StorefrontContent;
use App\Services\Storefront\Theme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

/** Editable storefront, Step 1: data model and API (sections, menus, theme, draft / publish / restore, medicine safety, permissions, audit). */
class StorefrontEditorTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    private function hero(array $slide = []): array
    {
        return ['type' => 'hero', 'enabled' => true, 'settings' => ['slides' => [array_merge(['title_en' => 'Welcome', 'title_bn' => 'BN WELCOME', 'subtext_en' => 'Sub', 'subtext_bn' => 'BN SUB', 'button_en' => 'Shop', 'button_bn' => 'BN SHOP', 'link' => '/products', 'image' => null], $slide)]]];
    }

    private function row(array $s = []): array
    {
        return ['type' => 'medicine_row', 'enabled' => true, 'settings' => array_merge(['title_en' => 'Picks', 'title_bn' => 'BN PICKS', 'source' => 'manual', 'limit' => 8, 'medicine_ids' => []], $s)];
    }

    private function save(array $payload, ?object $as = null)
    {
        return $this->asStaff($as ?? $this->staff('Admin'))->putJson('/api/storefront/draft', $payload);
    }

    private function publish(array $extra = [], ?object $as = null)
    {
        return $this->asStaff($as ?? $this->staff('Admin'))->postJson('/api/storefront/publish', $extra);
    }

    // ---- the starter and the public config ----

    public function test_a_new_install_has_starter_content_marked_as_sample_and_the_public_config_is_the_published_version(): void
    {
        $res = $this->getJson('/api/store/config')->assertOk();
        $this->assertTrue($res->json('version.sample'));
        $types = collect($res->json('sections'))->pluck('type')->all();
        $this->assertContains('hero', $types);
        $this->assertContains('request_banner', $types);
        $this->assertNotEmpty($res->json('menus.header'));
        $this->assertNotEmpty($res->json('menus.footer'));
        $this->assertSame('#003032', $res->json('theme.brand_color'));
        $this->assertStringContainsString('max-age=10', (string) $res->headers->get('Cache-Control'));
        $this->assertSame(1, StorefrontVersion::where('status', 'published')->count());
        $this->assertSame(1, StorefrontVersion::where('status', 'draft')->count());
        $this->assertTrue(app(StorefrontContent::class)->isSample());
    }

    // ---- permissions ----

    public function test_only_admin_and_manager_can_use_the_editor_and_a_manager_cannot_change_theme_or_seo(): void
    {
        $this->getJson('/api/storefront/draft')->assertUnauthorized();
        foreach (['Cashier', 'Pharmacist', 'Delivery'] as $role) {
            $u = $this->staff($role);
            $this->asStaff($u)->getJson('/api/storefront/draft')->assertForbidden();
            $this->asStaff($u)->putJson('/api/storefront/draft', ['sections' => [$this->hero()]])->assertForbidden();
            $this->asStaff($u)->postJson('/api/storefront/publish')->assertForbidden();
            $this->asStaff($u)->postJson('/api/storefront/preview')->assertForbidden();
            $this->asStaff($u)->post('/api/storefront/images', [], ['Accept' => 'application/json'])->assertForbidden();
        }
        $manager = $this->staff('Manager');
        $this->save(['sections' => [$this->hero()]], $manager)->assertOk();
        $this->save(['theme' => ['brand_color' => '#112233']], $manager)->assertForbidden();
        $this->save(['seo' => ['default_title_en' => 'Hello']], $manager)->assertForbidden();
        // sending the unchanged values back is not a change
        $this->save(['theme' => Theme::DEFAULTS], $manager)->assertOk();
        $this->assertSame('#003032', $this->asStaff($manager)->getJson('/api/storefront/draft')->json('theme.brand_color'));
    }

    // ---- validation and sanitising ----

    public function test_unsafe_links_scripts_and_bad_fields_are_refused_with_the_field_named(): void
    {
        $bad = [
            ['slides.0.link', $this->hero(['link' => 'javascript:alert(1)'])],
            ['slides.0.link', $this->hero(['link' => '//evil.example/x'])],
            ['slides.0.link', $this->hero(['link' => 'data:text/html;base64,PHNjcmlwdD4='])],
            ['slides.0.title_en', $this->hero(['title_en' => ''])],
            ['slides.0.link', $this->hero(['link' => ''])],           // a button needs a link
            ['slides.0.image', $this->hero(['image' => str_repeat('a', 32)])],
        ];
        foreach ($bad as [$field, $section]) {
            $res = $this->save(['sections' => [$section]])->assertUnprocessable();
            $this->assertArrayHasKey("sections.0.settings.$field", $res->json('errors'), $field);
        }
        // too many slides, bad icon, unknown type, a second hero, bad menu link
        $this->save(['sections' => [['type' => 'hero', 'settings' => ['slides' => array_fill(0, 6, $this->hero()['settings']['slides'][0])]]]])->assertUnprocessable()->assertJsonValidationErrors('sections.0.settings.slides');
        $this->save(['sections' => [['type' => 'trust_strip', 'settings' => ['items' => [['icon' => '<script>', 'title_en' => 'x']]]]]])->assertUnprocessable()->assertJsonValidationErrors('sections.0.settings.items.0.icon');
        $this->save(['sections' => [['type' => 'raw_html', 'settings' => ['html' => '<b>']]]])->assertUnprocessable()->assertJsonValidationErrors('sections.0.type');
        $this->save(['sections' => [$this->hero(), $this->hero()]])->assertUnprocessable()->assertJsonValidationErrors('sections.1.type');
        $this->save(['menus' => ['header' => [['label_en' => 'Bad', 'url' => 'javascript:alert(1)']]]])->assertUnprocessable()->assertJsonValidationErrors('menus.header.0.url');
        $nested = ['label_en' => 'A', 'url' => '/a', 'children' => [['label_en' => 'B', 'url' => '/b', 'children' => [['label_en' => 'C', 'url' => '/c']]]]];
        $this->save(['menus' => ['header' => [$nested]]])->assertUnprocessable()->assertJsonValidationErrors('menus.header.0.children.0');
        // nothing was saved by any of the refused calls
        $this->assertSame('Genuine medicines, delivered to your door', $this->asStaff($this->staff('Admin'))->getJson('/api/storefront/draft')->json('sections.0.settings.slides.0.title_en'));
    }

    public function test_text_is_stripped_and_rich_text_is_cleaned_on_save_and_on_output(): void
    {
        $this->save(['sections' => [
            $this->hero(['title_en' => 'Big <script>alert(1)</script>sale']),
            ['type' => 'text_block', 'settings' => ['title_en' => 'About', 'body_en' => '<p onclick="x()">Hi <b>there</b><script>alert(1)</script></p><a href="javascript:alert(1)">bad</a><a href="https://example.com">ok</a>', 'body_bn' => '']],
        ]])->assertOk();
        $draft = $this->asStaff($this->staff('Admin'))->getJson('/api/storefront/draft');
        $this->assertSame('Big alert(1)sale', $draft->json('sections.0.settings.slides.0.title_en'));
        $body = $draft->json('sections.1.settings.body_en');
        $this->assertStringNotContainsString('script', $body);
        $this->assertStringNotContainsString('onclick', $body);
        $this->assertStringNotContainsString('javascript', $body);
        $this->assertStringContainsString('<strong>there</strong>', $body);
        $this->assertStringContainsString('href="https://example.com"', $body);
    }

    public function test_the_theme_refuses_a_colour_that_makes_button_text_unreadable_and_a_bad_size(): void
    {
        $admin = $this->staff('Admin');
        $this->save(['theme' => ['brand_color' => '#ffee00']], $admin)->assertUnprocessable()->assertJsonValidationErrors('theme.brand_color');
        $this->save(['theme' => ['brand_color' => 'red']], $admin)->assertUnprocessable()->assertJsonValidationErrors('theme.brand_color');
        $this->save(['theme' => ['accent_color' => '#003033']], $admin)->assertUnprocessable()->assertJsonValidationErrors('theme.accent_color');
        $this->save(['theme' => ['font_scale' => 2]], $admin)->assertUnprocessable()->assertJsonValidationErrors('theme.font_scale');
        $this->save(['theme' => ['button_style' => 'pill']], $admin)->assertUnprocessable()->assertJsonValidationErrors('theme.button_style');
        $this->save(['theme' => ['brand_color' => '#1a365d', 'accent_color' => '#bfe3ff', 'button_style' => 'square', 'font_scale' => 1.1]], $admin)->assertOk()->assertJsonPath('theme.brand_color', '#1a365d');
        $this->assertGreaterThan(4.5, (new Theme)->contrast('#003032', '#ffffff'));
    }

    // ---- draft, publish, restore ----

    public function test_a_draft_is_not_public_until_it_is_published_and_publishing_keeps_the_previous_version(): void
    {
        $admin = $this->staff('Admin');
        $before = $this->getJson('/api/store/config')->json('sections.0.slides.0.title');
        $this->save(['sections' => [$this->hero(['title_en' => 'New headline'])]], $admin)->assertOk();
        $this->assertSame($before, $this->getJson('/api/store/config')->json('sections.0.slides.0.title'));   // still the old one
        $this->assertTrue($this->asStaff($admin)->getJson('/api/storefront/draft')->json('has_changes'));

        $this->publish(['confirm_warnings' => true], $admin)->assertOk();
        $this->assertSame('New headline', $this->getJson('/api/store/config')->json('sections.0.slides.0.title'));
        $this->assertFalse($this->getJson('/api/store/config')->json('version.sample'));
        $this->assertSame(1, StorefrontVersion::where('status', 'published')->count());
        $this->assertSame(1, StorefrontVersion::where('status', 'archived')->count());
        $this->assertSame(1, StorefrontVersion::where('status', 'draft')->count());
        $this->assertFalse(app(StorefrontContent::class)->isSample());
        $this->assertFalse($this->asStaff($admin)->getJson('/api/storefront/draft')->json('has_changes'));
        $this->assertCount(2, $this->asStaff($admin)->getJson('/api/storefront/versions')->json());
    }

    public function test_restore_previous_copies_an_old_version_into_the_draft_and_the_live_site_does_not_change_until_published(): void
    {
        $admin = $this->staff('Admin');
        $old = $this->getJson('/api/store/config')->json('version.id');
        $this->save(['sections' => [$this->hero(['title_en' => 'Second'])]], $admin)->assertOk();
        $this->publish(['confirm_warnings' => true], $admin)->assertOk();

        $this->asStaff($admin)->postJson("/api/storefront/versions/$old/restore")->assertOk()->assertJsonPath('sections.0.settings.slides.0.title_en', 'Genuine medicines, delivered to your door');
        $this->assertSame('Second', $this->getJson('/api/store/config')->json('sections.0.slides.0.title'));
        $this->publish(['confirm_warnings' => true], $admin)->assertOk();
        $this->assertSame('Genuine medicines, delivered to your door', $this->getJson('/api/store/config')->json('sections.0.slides.0.title'));
        $this->asStaff($admin)->postJson('/api/storefront/versions/999999/restore')->assertNotFound();
    }

    public function test_warnings_for_missing_bangla_and_alt_text_stop_a_manager_and_an_admin_can_confirm(): void
    {
        $manager = $this->staff('Manager');
        $admin = $this->staff('Admin');
        $this->save(['sections' => [$this->hero(['title_bn' => '', 'subtext_bn' => '', 'button_bn' => ''])]], $manager)->assertOk();
        $res = $this->publish([], $manager)->assertUnprocessable();
        $this->assertSame('bangla_missing', $res->json('warnings.0.kind'));
        $this->assertSame('Genuine medicines, delivered to your door', $this->getJson('/api/store/config')->json('sections.0.slides.0.title'));   // nothing was published
        $this->publish(['confirm_warnings' => true], $manager)->assertForbidden();                    // only an Admin may override
        $this->publish(['confirm_warnings' => true], $admin)->assertOk();
        // Bangla empty: the storefront falls back to English
        $this->assertSame('Welcome', $this->withHeaders(['X-Language' => 'bn'])->getJson('/api/store/config')->json('sections.0.slides.0.title'));
    }

    public function test_bangla_is_used_when_present_and_english_otherwise(): void
    {
        $this->save(['sections' => [$this->hero()]])->assertOk();
        $this->publish(['confirm_warnings' => true])->assertOk();         // the starter menu has no Bangla labels yet
        $this->assertSame('BN WELCOME', $this->withHeaders(['X-Language' => 'bn'])->getJson('/api/store/config')->json('sections.0.slides.0.title'));
        $this->assertSame('Welcome', $this->withHeaders(['X-Language' => 'en'])->getJson('/api/store/config')->json('sections.0.slides.0.title'));
    }

    public function test_a_preview_token_shows_the_draft_to_anyone_who_has_it_for_a_short_time_and_never_the_public_config(): void
    {
        $admin = $this->staff('Admin');
        $this->save(['sections' => [$this->hero(['title_en' => 'Draft only'])]], $admin)->assertOk();
        $token = $this->asStaff($admin)->postJson('/api/storefront/preview')->assertOk()->json('token');
        $res = $this->getJson('/api/store/config?preview='.$token)->assertOk();
        $this->assertSame('Draft only', $res->json('sections.0.slides.0.title'));
        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));
        $this->getJson('/api/store/config?preview=wrong')->assertNotFound();
        $this->assertNotSame('Draft only', $this->getJson('/api/store/config')->json('sections.0.slides.0.title'));
    }

    public function test_a_disabled_section_and_an_announcement_outside_its_dates_are_not_in_the_public_config(): void
    {
        $this->save(['sections' => [
            ['type' => 'delivery_strip', 'enabled' => false, 'settings' => ['text_en' => 'Hidden strip']],
            ['type' => 'announcement', 'settings' => ['text_en' => 'Old news', 'end_date' => '2000-01-01']],
            ['type' => 'announcement', 'enabled' => true, 'settings' => ['text_en' => 'Not yet', 'start_date' => '2999-01-01']],
        ]])->assertUnprocessable();                                                                    // a second announcement is refused
        $this->save(['sections' => [
            ['type' => 'delivery_strip', 'enabled' => false, 'settings' => ['text_en' => 'Hidden strip']],
            ['type' => 'announcement', 'settings' => ['text_en' => 'Old news', 'end_date' => '2000-01-01']],
        ]])->assertOk();
        $this->publish(['confirm_warnings' => true])->assertOk();
        $this->assertSame([], $this->getJson('/api/store/config')->json('sections'));
        $this->save(['sections' => [['type' => 'announcement', 'settings' => ['text_en' => 'Eid hours', 'start_date' => '2000-01-01', 'end_date' => '2999-01-01']]]])->assertOk();
        $this->publish(['confirm_warnings' => true])->assertOk();
        $this->assertSame('Eid hours', $this->getJson('/api/store/config')->json('sections.0.text'));
    }

    // ---- medicine safety ----

    public function test_a_medicine_row_never_shows_controlled_held_or_inactive_medicines_at_publish_or_at_render_time(): void
    {
        $ok = $this->medicine('Napa Row');
        $this->batch($ok, 50);
        $flagged = $this->medicine('Flagged Row', ['is_controlled' => true]);
        $inactive = $this->medicine('Inactive Row', ['is_active' => false]);
        $rx = $this->medicine('Rx Row', ['requires_prescription' => true]);
        $later = $this->medicine('Later Row');
        foreach ([$flagged, $rx, $later] as $m) {
            $this->batch($m, 20);
        }

        $this->save(['sections' => [$this->row(['medicine_ids' => [$ok->id, $flagged->id, $inactive->id, $rx->id, $later->id]])]])->assertOk();
        $res = $this->publish(['confirm_warnings' => true])->assertOk();
        $this->assertSame(3, $res->json('removed_medicines'));                                         // controlled, inactive and Rx (online prescriptions are off)
        $names = collect($this->getJson('/api/store/config')->json('sections.0.products'))->pluck('name')->all();
        $this->assertSame(['Napa Row', 'Later Row'], $names);

        // a medicine that becomes controlled LATER disappears at once, without publishing again
        $generic = Generic::create(['name' => 'Latergen']);
        $later->update(['generic_id' => $generic->id]);
        ControlledGeneric::create(['name' => 'Latergen', 'name_key' => 'latergen', 'generic_id' => $generic->id, 'source' => 'test']);
        app(ControlledList::class)::flush();
        $this->assertSame(['Napa Row'], collect($this->getJson('/api/store/config')->json('sections.0.products'))->pluck('name')->all());

        // Rx is allowed again once online prescriptions are switched on
        $this->setting('online_rx_enabled', '1');
        $this->save(['sections' => [$this->row(['medicine_ids' => [$ok->id, $rx->id]])]])->assertOk();
        $this->publish(['confirm_warnings' => true])->assertOk();
        $this->assertContains('Rx Row', collect($this->getJson('/api/store/config')->json('sections.0.products'))->pluck('name')->all());
    }

    public function test_the_other_row_sources_apply_the_same_rule(): void
    {
        $cat = $this->category('Pain');
        $a = $this->medicine('Source A', ['category_id' => $cat->id]);
        $b = $this->medicine('Source B', ['category_id' => $cat->id, 'is_controlled' => true]);
        $this->batch($a, 10);
        $this->batch($b, 10);
        foreach ([['source' => 'category', 'category_id' => $cat->id], ['source' => 'newest']] as $opts) {
            $this->save(['sections' => [$this->row($opts)]])->assertOk();
            $this->publish(['confirm_warnings' => true])->assertOk();
            $names = collect($this->getJson('/api/store/config')->json('sections.0.products'))->pluck('name')->all();
            $this->assertContains('Source A', $names, $opts['source']);
            $this->assertNotContains('Source B', $names, $opts['source']);
        }
        $this->save(['sections' => [$this->row(['source' => 'category'])]])->assertUnprocessable()->assertJsonValidationErrors('sections.0.settings.category_id');
        $this->save(['sections' => [$this->row(['source' => 'manual', 'medicine_ids' => []])]])->assertUnprocessable()->assertJsonValidationErrors('sections.0.settings.medicine_ids');
        $this->save(['sections' => [$this->row(['limit' => 99])]])->assertUnprocessable()->assertJsonValidationErrors('sections.0.settings.limit');
    }

    public function test_the_picker_lists_only_allowed_medicines(): void
    {
        $this->batch($this->medicine('Picker Ok'), 5);
        $this->medicine('Picker Controlled', ['is_controlled' => true]);
        $names = collect($this->asStaff($this->staff('Manager'))->getJson('/api/storefront/medicines?q=Picker')->assertOk()->json())->pluck('name')->all();
        $this->assertSame(['Picker Ok'], $names);
    }

    // ---- menus, pictures, audit ----

    public function test_menus_save_two_levels_with_bangla_labels_and_come_out_in_the_visitors_language(): void
    {
        $this->save(['menus' => ['header' => [['label_en' => 'Shop', 'label_bn' => 'BN SHOP', 'url' => '/products', 'children' => [['label_en' => 'Pain', 'label_bn' => '', 'url' => '/products?category=1']]]], 'footer' => [['label_en' => 'Call', 'url' => 'tel:+8801711223344']]]])->assertOk();
        $this->publish(['confirm_warnings' => true])->assertOk();
        $bn = $this->withHeaders(['X-Language' => 'bn'])->getJson('/api/store/config')->json('menus');
        $this->assertSame('BN SHOP', $bn['header'][0]['label']);
        $this->assertSame('Pain', $bn['header'][0]['children'][0]['label']);                          // no Bangla: English
        $this->assertSame('tel:+8801711223344', $bn['footer'][0]['url']);
    }

    public function test_pictures_are_checked_by_content_need_english_alt_text_and_are_served_publicly_with_random_names(): void
    {
        $admin = $this->staff('Admin');
        $post = fn ($file, $extra = []) => $this->asStaff($admin)->post('/api/storefront/images', ['file' => $file] + $extra, ['Accept' => 'application/json']);
        $post(UploadedFile::fake()->image('hero.jpg', 1800, 700), [])->assertUnprocessable()->assertJsonValidationErrors('alt_en');
        $post(UploadedFile::fake()->createWithContent('evil.png', '<?php echo 1; ?>'), ['alt_en' => 'x'])->assertUnprocessable();
        $post(UploadedFile::fake()->image('tiny.jpg', 50, 50), ['alt_en' => 'x'])->assertUnprocessable();
        $res = $post(UploadedFile::fake()->image('hero.jpg', 1800, 700), ['alt_en' => 'Our shop front', 'alt_bn' => ''])->assertCreated();
        $token = $res->json('token');
        $this->assertMatchesRegularExpression('/^[a-z0-9]{32}$/', $token);
        $this->assertStringNotContainsString('hero', $res->json('url'));
        $this->get($res->json('url'))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get("/api/store/storefront-images/$token/999")->assertNotFound();

        // used in a slide: the public config gets a srcset and the alt text, and the draft warns that Bangla alt text is missing
        $this->save(['sections' => [$this->hero(['image' => $token])]])->assertOk();
        $this->assertSame('alt_missing', collect($this->asStaff($admin)->getJson('/api/storefront/draft')->json('warnings'))->firstWhere('kind', 'alt_missing')['kind']);
        $this->publish(['confirm_warnings' => true], $admin)->assertOk();
        $img = $this->getJson('/api/store/config')->json('sections.0.slides.0.image');
        $this->assertSame('Our shop front', $img['alt']);
        $this->assertStringContainsString('/api/store/storefront-images/'.$token.'/', $img['srcset']);
        $this->asStaff($admin)->putJson("/api/storefront/images/$token", ['alt_en' => 'Shop', 'alt_bn' => 'BN SHOP ALT'])->assertOk();
        $this->assertSame('BN SHOP ALT', $this->withHeaders(['X-Language' => 'bn'])->getJson('/api/store/config')->json('sections.0.slides.0.image.alt'));
    }

    public function test_every_change_is_audited_with_who_and_field_names_but_not_the_long_text(): void
    {
        $admin = $this->staff('Admin');
        $this->save(['sections' => [$this->hero(['title_en' => 'Secret long headline text'])], 'theme' => ['brand_color' => '#1a365d']], $admin)->assertOk();
        $this->publish(['confirm_warnings' => true], $admin)->assertOk();
        $actions = AuditLog::pluck('action')->all();
        foreach (['storefront.draft.saved', 'storefront.theme.changed', 'storefront.published'] as $a) {
            $this->assertContains($a, $actions);
        }
        $theme = AuditLog::where('action', 'storefront.theme.changed')->firstOrFail();
        $this->assertSame($admin->id, $theme->user_id);
        $this->assertSame('#003032', $theme->meta['changes']['brand_color']['old']);
        $this->assertSame('#1a365d', $theme->meta['changes']['brand_color']['new']);
        $this->assertStringNotContainsString('Secret long headline', json_encode(AuditLog::where('action', 'storefront.draft.saved')->firstOrFail()->meta));
    }

    public function test_the_editor_can_name_picked_medicines_and_marks_the_ones_that_are_no_longer_allowed(): void
    {
        $ok = $this->medicine('Named Ok');
        $bad = $this->medicine('Named Controlled', ['is_controlled' => true]);
        $rows = collect($this->asStaff($this->staff('Manager'))->getJson("/api/storefront/medicines?ids={$ok->id},{$bad->id}")->assertOk()->json())->keyBy('name');
        $this->assertTrue($rows['Named Ok']['allowed']);
        $this->assertFalse($rows['Named Controlled']['allowed']);
    }

    public function test_the_preview_response_carries_the_storefront_address_and_a_picture_can_be_read_back_for_its_alt_text(): void
    {
        $admin = $this->staff('Admin');
        $this->assertStringContainsString('/preview?token=', $this->asStaff($admin)->postJson('/api/storefront/preview')->assertOk()->json('url'));
        $token = $this->asStaff($admin)->post('/api/storefront/images', ['file' => UploadedFile::fake()->image('a.jpg', 900, 500), 'alt_en' => 'Alt'], ['Accept' => 'application/json'])->assertCreated()->json('token');
        $this->asStaff($admin)->getJson("/api/storefront/images/$token")->assertOk()->assertJsonPath('alt_en', 'Alt');
        $this->asStaff($this->staff('Cashier'))->getJson("/api/storefront/images/$token")->assertForbidden();
    }

    public function test_publishing_tells_the_storefront_to_refresh_when_a_secret_is_set_and_never_fails_when_it_is_down(): void
    {
        Http::fake(['*' => Http::response('ok', 200)]);
        $this->publish(['confirm_warnings' => true])->assertOk();
        Http::assertNothingSent();                       // no secret: no call

        config(['store.revalidate_secret' => 'shared-secret', 'store.storefront_url' => 'https://shop.example']);
        $this->save(['sections' => [$this->hero(['title_en' => 'Again'])]])->assertOk();
        $this->publish(['confirm_warnings' => true])->assertOk();
        Http::assertSent(fn ($r) => $r->url() === 'https://shop.example/revalidate' && $r->header('x-revalidate-secret') === ['shared-secret']);

        Http::fake(fn () => throw new \RuntimeException('down'));
        $this->save(['sections' => [$this->hero(['title_en' => 'Third'])]])->assertOk();
        $this->publish(['confirm_warnings' => true])->assertOk();                       // the storefront being down does not break publishing
        $this->assertSame('Third', $this->getJson('/api/store/config')->json('sections.0.slides.0.title'));
    }

    public function test_the_starter_command_creates_sample_content_once_and_never_overwrites(): void
    {
        $this->artisan('storefront:starter')->assertSuccessful();
        $id = StorefrontVersion::where('status', 'published')->value('id');
        $this->save(['sections' => [$this->hero(['title_en' => 'Mine'])]])->assertOk();
        $this->publish(['confirm_warnings' => true])->assertOk();
        $this->artisan('storefront:starter')->assertSuccessful();
        $this->assertSame('Mine', $this->getJson('/api/store/config')->json('sections.0.slides.0.title'));
        $this->assertNotSame($id, StorefrontVersion::where('status', 'published')->value('id'));
    }

    public function test_the_dashboard_warns_an_admin_and_a_manager_until_the_starter_content_is_replaced(): void
    {
        $admin = $this->staff('Admin');
        $this->assertTrue($this->asStaff($admin)->getJson('/api/dashboard')->json('setup_warnings.storefront_sample'));
        $this->save(['sections' => [$this->hero(['title_en' => 'Mine'])]], $admin)->assertOk();
        $this->publish(['confirm_warnings' => true], $admin)->assertOk();
        $this->assertFalse((bool) $this->asStaff($admin)->getJson('/api/dashboard')->json('setup_warnings.storefront_sample'));
    }

    public function test_the_preflight_fails_while_the_storefront_is_sample_content_and_warns_when_instant_refresh_is_off(): void
    {
        $row = fn (string $name) => collect(app(PreflightCommand::class)->checks())->firstWhere('check', $name);
        $this->assertSame('FAIL', $row('storefront content')['level']);
        $this->assertSame('WARN', $row('storefront refresh')['level']);
        $this->save(['sections' => [$this->hero()]])->assertOk();
        $this->publish(['confirm_warnings' => true])->assertOk();
        $this->assertSame('PASS', $row('storefront content')['level']);
        config(['store.revalidate_secret' => 'x']);
        $this->assertSame('PASS', $row('storefront refresh')['level']);
    }
}
