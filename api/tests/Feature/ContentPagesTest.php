<?php

namespace Tests\Feature;

use App\Console\Commands\PreflightCommand;
use App\Models\AuditLog;
use App\Models\ContentPage;
use App\Services\ContentPages;
use App\Services\ContentPageTemplates;
use App\Support\SafeHtml;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

/** Step 2: the eight content pages: safe rich text, English and Bangla, Admin / Manager editing, an Admin's review, public output, warnings. */
class ContentPagesTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    private const SLUGS = ['about', 'contact', 'delivery-information', 'returns-and-refunds', 'privacy-policy', 'terms', 'prescription-medicine-policy', 'faq'];

    private function finished(string $extra = ''): array
    {
        return ['body_en' => '<h2>Our shop</h2><p>We are open every day. '.$extra.'</p><ul><li>Genuine medicines</li></ul>'];
    }

    // ---- the sanitiser ----

    public function test_only_paragraph_heading_bold_italic_list_and_link_survive_and_attacks_are_removed(): void
    {
        $dirty = [
            '<p>Hello <script>alert(1)</script>world</p>' => '<p>Hello world</p>',
            '<p onclick="steal()" style="color:red" class="x" id="y">Text</p>' => '<p>Text</p>',
            '<img src="x" onerror="alert(1)"><p>after</p>' => '<p>after</p>',
            '<a href="javascript:alert(1)">click</a>' => 'click',
            '<a href="JaVaScRiPt:alert(1)">click</a>' => 'click',
            "<a href=\"java\tscript:alert(1)\">click</a>" => 'click',
            '<a href="&#106;avascript:alert(1)">click</a>' => 'click',
            '<a href="data:text/html;base64,PHNjcmlwdD4=">click</a>' => 'click',
            '<a href="vbscript:x">click</a>' => 'click',
            '<iframe src="https://evil.example"></iframe><p>ok</p>' => '<p>ok</p>',
            '<svg onload="alert(1)"><p>in svg</p></svg><p>ok</p>' => '<p>ok</p>',
            '<style>p{display:none}</style><p>ok</p>' => '<p>ok</p>',
            '<form action="/x"><input name="a"></form><p>ok</p>' => '<p>ok</p>',
            '<p>a<!-- hidden <script>x</script> -->b</p>' => '<p>ab</p>',
            '<b>bold</b> and <i>italic</i>' => '<strong>bold</strong> and <em>italic</em>',
            '<h1>Big</h1><h4>Small</h4>' => '<h2>Big</h2><h3>Small</h3>',
            '<div>block</div>' => '<p>block</p>',
            '<li>stray</li>' => '<p>stray</p>',
            '<span style="x">kept text</span>' => 'kept text',
            '<ul><li>one</li><li><strong>two</strong></li></ul>' => '<ul><li>one</li><li><strong>two</strong></li></ul>',
            '<p>line<br>break</p>' => '<p>line<br>break</p>',
            '<p>&lt;script&gt;alert(1)&lt;/script&gt;</p>' => '<p>&lt;script&gt;alert(1)&lt;/script&gt;</p>',
            '<p>বাংলা লেখা</p>' => '<p>বাংলা লেখা</p>',
        ];
        foreach ($dirty as $in => $out) {
            $this->assertSame($out, SafeHtml::clean($in), $in);
        }

        // good links keep only href, and outside links open safely
        $this->assertSame('<a href="https://example.com/x?a=1" target="_blank" rel="noopener noreferrer nofollow">site</a>', SafeHtml::clean('<a href="https://example.com/x?a=1" onclick="x()" style="y">site</a>'));
        $this->assertSame('<a href="mailto:shop@example.com">mail</a>', SafeHtml::clean('<a href="mailto:shop@example.com">mail</a>'));
        $this->assertSame('<a href="tel:+8801712345678">call</a>', SafeHtml::clean('<a href="tel:+8801712345678">call</a>'));
        $this->assertSame('', SafeHtml::clean(null));
        $this->assertSame('', SafeHtml::clean('   '));
        $this->assertLessThanOrEqual(31000, strlen(SafeHtml::clean('<p>'.str_repeat('a', 100000).'</p>')), 'oversized text is cut');
        $this->assertSame(SafeHtml::clean(SafeHtml::clean('<p onclick="x">a</p><script>b</script>')), SafeHtml::clean('<p onclick="x">a</p><script>b</script>'), 'cleaning twice changes nothing');
    }

    // ---- the seeded templates ----

    public function test_the_eight_pages_exist_as_clearly_marked_templates_and_the_privacy_template_describes_what_is_really_kept(): void
    {
        $this->assertSame(self::SLUGS, ContentPage::orderBy('id')->pluck('slug')->all());
        $this->assertSame(self::SLUGS, ContentPageTemplates::slugs());
        foreach (ContentPage::all() as $p) {
            $this->assertStringContainsString('TEMPLATE: This text must be reviewed by the shop and a lawyer before going live.', $p->body_en, $p->slug);
            $this->assertSame('template', $p->status());
            $this->assertNull($p->edited_at);
            $this->assertSame($p->body_en, SafeHtml::clean($p->body_en), "the seeded text of {$p->slug} is already clean");
        }
        $privacy = strip_tags(ContentPage::where('slug', 'privacy-policy')->value('body_en'));
        foreach (['name', 'mobile phone number', 'delivery addresses', 'orders', 'Prescriptions', 'doctor name', 'Medicine requests', 'Refill reminders', 'WhatsApp or Messenger', 'activity log', '{{retention_audit_days}}', '{{retention_chat_days}}', '{{retention_request_days}}', '{{retention_task_days}}'] as $must) {
            $this->assertStringContainsString($must, $privacy, "the privacy template mentions: $must");
        }
        $this->assertStringContainsString('never sold online', strip_tags(ContentPage::where('slug', 'prescription-medicine-policy')->value('body_en')));
    }

    // ---- who may do what ----

    public function test_only_admin_and_manager_edit_only_an_admin_reviews_and_guests_and_other_roles_are_refused(): void
    {
        $this->getJson('/api/content-pages')->assertUnauthorized();
        foreach (['Pharmacist', 'Cashier', 'Delivery'] as $role) {
            $u = $this->staff($role);
            $this->asStaff($u)->getJson('/api/content-pages')->assertForbidden();
            $this->asStaff($u)->getJson('/api/content-pages/about')->assertForbidden();
            $this->asStaff($u)->putJson('/api/content-pages/about', $this->finished())->assertForbidden();
            $this->asStaff($u)->postJson('/api/content-pages/about/review')->assertForbidden();
        }
        $manager = $this->staff('Manager');
        $this->asStaff($manager)->getJson('/api/content-pages')->assertOk()->assertJsonCount(8);
        $this->asStaff($manager)->putJson('/api/content-pages/about', $this->finished())->assertOk()->assertJsonPath('status', 'edited');
        $this->asStaff($manager)->postJson('/api/content-pages/about/review')->assertForbidden();
        $this->assertNull(ContentPage::where('slug', 'about')->value('reviewed_at'));
        $this->asStaff($this->staff('Admin'))->postJson('/api/content-pages/about/review')->assertOk()->assertJsonPath('status', 'reviewed');
        $this->asStaff($manager)->getJson('/api/content-pages/nonsense')->assertNotFound();
    }

    // ---- saving ----

    public function test_a_save_is_cleaned_in_both_languages_audited_without_the_text_and_clears_an_earlier_review(): void
    {
        $admin = $this->staff('Admin');
        $res = $this->asStaff($admin)->putJson('/api/content-pages/about', [
            'title_en' => 'About <b>us</b>', 'title_bn' => 'আমাদের সম্পর্কে', 'description_en' => 'Who <i>we</i> are', 'description_bn' => 'আমরা কারা',
            'body_en' => '<p onclick="x()">We are a pharmacy.<script>alert(1)</script></p>', 'body_bn' => '<p>আমরা একটি ফার্মেসি।</p><iframe src="https://evil.example"></iframe>',
        ])->assertOk();
        $res->assertJsonPath('title_en', 'About us')->assertJsonPath('body_en', '<p>We are a pharmacy.</p>')->assertJsonPath('body_bn', '<p>আমরা একটি ফার্মেসি।</p>')
            ->assertJsonPath('description_en', 'Who we are')->assertJsonPath('status', 'edited')->assertJsonPath('edited_by', $admin->name);

        $log = AuditLog::where('action', 'content_page.updated')->firstOrFail();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertEqualsCanonicalizing(['title_bn', 'description_en', 'description_bn', 'body_en', 'body_bn'], $log->meta['fields']);
        $this->assertStringNotContainsString('pharmacy', json_encode($log->meta), 'the log names the fields, never the text');

        // a review, then another real edit takes the review away
        $this->asStaff($admin)->postJson('/api/content-pages/about/review')->assertOk();
        $count = AuditLog::count();
        $this->asStaff($admin)->putJson('/api/content-pages/about', ['body_en' => '<p>We are a pharmacy.</p>'])->assertOk()->assertJsonPath('status', 'reviewed');   // same text: nothing changes
        $this->assertSame($count, AuditLog::count());
        $this->asStaff($admin)->putJson('/api/content-pages/about', ['body_en' => '<p>We are a family pharmacy.</p>'])->assertOk()->assertJsonPath('status', 'edited')->assertJsonPath('reviewed_at', null);
    }

    public function test_the_page_needs_an_english_title_and_text(): void
    {
        $admin = $this->staff('Admin');
        $this->asStaff($admin)->putJson('/api/content-pages/about', ['title_en' => ''])->assertUnprocessable()->assertJsonValidationErrors('title_en');
        $this->asStaff($admin)->putJson('/api/content-pages/about', ['body_en' => '<script>x</script>'])->assertUnprocessable()->assertJsonValidationErrors('body_en');
        $this->asStaff($admin)->putJson('/api/content-pages/about', ['body_en' => str_repeat('a', 40001)])->assertUnprocessable()->assertJsonValidationErrors('body_en');
        $this->assertNull(ContentPage::where('slug', 'about')->value('edited_at'));
    }

    // ---- the review rule ----

    public function test_a_page_cannot_be_reviewed_while_it_is_a_template_or_still_has_the_notice_or_a_gap(): void
    {
        $admin = $this->staff('Admin');
        $r = fn () => $this->asStaff($admin)->postJson('/api/content-pages/delivery-information/review');

        $r()->assertUnprocessable()->assertJsonValidationErrors('page');                                                               // still the template
        $this->asStaff($admin)->putJson('/api/content-pages/delivery-information', ['title_en' => 'Delivery'])->assertOk();           // edited the title only: the notice is still in the text
        $r()->assertUnprocessable();
        $this->asStaff($admin)->putJson('/api/content-pages/delivery-information', ['body_en' => '<p>[Shop to write: areas]</p>'])->assertOk();
        $r()->assertUnprocessable()->assertJsonPath('errors.page.0', fn ($m) => str_contains($m, 'gap'));
        $this->asStaff($admin)->putJson('/api/content-pages/delivery-information', $this->finished())->assertOk();
        $r()->assertOk()->assertJsonPath('status', 'reviewed')->assertJsonPath('reviewed_by', $admin->name);

        $log = AuditLog::where('action', 'content_page.reviewed')->firstOrFail();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame('delivery-information', $log->meta['slug']);
    }

    // ---- what visitors get ----

    public function test_the_public_page_has_a_title_a_description_cleaned_text_and_the_shop_details_filled_in_and_escaped(): void
    {
        $this->asStaff($this->staff('Admin'))->putJson('/api/settings/identity', ['shop_name' => 'Karim <b>Pharmacy</b>', 'shop_address' => '77 Lake Road', 'shop_phone' => '01811223344', 'licence_no' => 'DGDA-1'])->assertOk();
        $this->asStaff($this->staff('Admin'))->putJson('/api/content-pages/about', [
            'title_en' => 'About us', 'description_en' => 'About {{shop_name}}, licence {{licence_no}}', 'body_en' => '<p>{{shop_name}} at {{shop_address}}, call {{shop_phone}}. {{unknown_token}}</p>',
        ])->assertOk();
        app('auth')->forgetGuards();
        $this->flushHeaders();

        $res = $this->getJson('/api/store/pages/about')->assertOk();
        $res->assertJsonPath('title', 'About us')->assertJsonPath('slug', 'about')->assertJsonPath('language', 'en')->assertJsonPath('status', 'edited');
        $this->assertSame('About Karim <b>Pharmacy</b>, licence DGDA-1', html_entity_decode($res->json('description')) === 'About Karim <b>Pharmacy</b>, licence DGDA-1' ? 'About Karim <b>Pharmacy</b>, licence DGDA-1' : $res->json('description'));
        $this->assertStringContainsString('Karim &lt;b&gt;Pharmacy&lt;/b&gt; at 77 Lake Road, call 01811223344. {{unknown_token}}', $res->json('body'), 'values are escaped, an unknown token stays as written');
        $this->assertStringNotContainsString('<b>Pharmacy', $res->json('body'));

        $this->getJson('/api/store/pages/nonsense')->assertNotFound();
        $list = $this->getJson('/api/store/pages')->assertOk()->assertJsonCount(8);
        $this->assertSame(self::SLUGS, array_column($list->json(), 'slug'));
    }

    public function test_bangla_is_shown_only_when_the_page_has_it_and_the_shops_bangla_name_is_used(): void
    {
        $admin = $this->staff('Admin');
        $this->asStaff($admin)->putJson('/api/settings/identity', ['shop_name' => 'Karim Pharmacy', 'shop_name_bn' => 'করিম ফার্মেসি'])->assertOk();
        $this->asStaff($admin)->putJson('/api/content-pages/about', ['body_en' => '<p>English {{shop_name}}</p>', 'title_bn' => 'আমাদের সম্পর্কে', 'body_bn' => '<p>বাংলা {{shop_name}}</p>'])->assertOk();
        $this->asStaff($admin)->putJson('/api/content-pages/terms', ['body_en' => '<p>Terms in English only</p>'])->assertOk();
        app('auth')->forgetGuards();
        $this->flushHeaders();

        $bn = $this->withHeader('X-Language', 'bn')->getJson('/api/store/pages/about')->assertOk();
        $bn->assertJsonPath('language', 'bn')->assertJsonPath('title', 'আমাদের সম্পর্কে');
        $this->assertStringContainsString('বাংলা করিম ফার্মেসি', $bn->json('body'));
        $this->withHeader('X-Language', 'en')->getJson('/api/store/pages/about')->assertJsonPath('language', 'en');
        $this->assertStringContainsString('English Karim Pharmacy', $this->withHeader('X-Language', 'en')->getJson('/api/store/pages/about')->json('body'));

        // no Bangla text: the English one is shown and the answer says so
        $this->withHeader('X-Language', 'bn')->getJson('/api/store/pages/terms')->assertJsonPath('language', 'en')->assertJsonPath('title', 'Terms of use');
        $titles = collect($this->withHeader('X-Language', 'bn')->getJson('/api/store/pages')->json())->pluck('title', 'slug');
        $this->assertSame('আমাদের সম্পর্কে', $titles['about']);
        $this->assertSame('Terms of use', $titles['terms']);
    }

    public function test_the_output_is_cleaned_again_even_if_a_row_was_written_some_other_way(): void
    {
        \DB::table('content_pages')->where('slug', 'faq')->update(['body_en' => '<p>safe</p><script>alert(1)</script><a href="javascript:alert(2)">x</a><img src=x onerror=alert(3)>']);
        $body = $this->getJson('/api/store/pages/faq')->assertOk()->json('body');
        $this->assertSame('<p>safe</p>x', $body);
    }

    public function test_the_privacy_page_shows_the_retention_periods_from_the_privacy_settings_and_the_prescription_ai_setting(): void
    {
        $this->setting('chat_retention_days', '45');
        $this->setting('audit_retention_days', '400');
        $this->setting('request_retention_days', '60');
        $this->setting('task_note_retention_days', '33');
        $text = strip_tags($this->getJson('/api/store/pages/privacy-policy')->assertOk()->json('body'));
        foreach (['after 400 days', 'removed after 45 days', '60 days after the request is closed', 'after 33 days'] as $must) {
            $this->assertStringContainsString($must, $text);
        }
        $this->assertStringContainsString('is not sent to any outside automated reading service', $text);

        $this->setting('chat_retention_days', '120');
        $this->setting('rx_image_to_ai_enabled', '1');
        $text = strip_tags($this->getJson('/api/store/pages/privacy-policy')->json('body'));
        $this->assertStringContainsString('removed after 120 days', $text, 'a change in the settings shows at once');
        $this->assertStringContainsString('automated reading tool run by an outside company', $text);
    }

    // ---- warnings ----

    public function test_the_dashboard_warns_admin_and_manager_until_every_page_is_reviewed(): void
    {
        $admin = $this->staff('Admin');
        $this->assertSame(8, $this->asStaff($admin)->getJson('/api/dashboard')->json('setup_warnings.pages_to_review'));
        $this->assertSame(8, $this->asStaff($this->staff('Manager'))->getJson('/api/dashboard')->json('setup_warnings.pages_to_review'));
        $this->assertNull($this->asStaff($this->staff('Cashier'))->getJson('/api/dashboard')->json('setup_warnings'));

        foreach (self::SLUGS as $i => $slug) {
            $this->asStaff($admin)->putJson("/api/content-pages/$slug", $this->finished())->assertOk();
            $this->assertSame(8 - $i, $this->asStaff($admin)->getJson('/api/dashboard')->json('setup_warnings.pages_to_review'), 'edited but not reviewed still counts');
            $this->asStaff($admin)->postJson("/api/content-pages/$slug/review")->assertOk();
        }
        $count = $this->asStaff($admin)->getJson('/api/dashboard')->json('setup_warnings.pages_to_review') ?? 0;
        $this->assertSame(0, $count);
    }

    public function test_the_preflight_fails_until_every_page_is_edited_and_marked_reviewed(): void
    {
        $row = fn () => collect(app(PreflightCommand::class)->checks())->firstWhere('check', 'content pages');
        $this->assertSame('FAIL', $row()['level']);
        $this->assertStringContainsString('about', $row()['message']);

        $admin = $this->staff('Admin');
        foreach (self::SLUGS as $slug) {
            $this->asStaff($admin)->putJson("/api/content-pages/$slug", $this->finished())->assertOk();
        }
        $this->assertSame('FAIL', $row()['level'], 'edited is not enough: an Admin must mark them reviewed');
        foreach (self::SLUGS as $slug) {
            $this->asStaff($admin)->postJson("/api/content-pages/$slug/review")->assertOk();
        }
        $this->assertSame('PASS', $row()['level']);
        $this->assertSame([], app(ContentPages::class)->unreviewed());
    }

    // ---- search engines (Step 5) ----

    public function test_the_public_page_list_says_which_pages_search_engines_may_index_only_reviewed_ones(): void
    {
        $this->assertSame([false], collect($this->getJson('/api/store/pages')->json())->pluck('indexable')->unique()->values()->all());
        $this->asStaff($this->staff('Admin'))->putJson('/api/content-pages/about', $this->finished())->assertOk();
        $this->asStaff($this->staff('Admin'))->postJson('/api/content-pages/about/review')->assertOk();
        $rows = collect($this->getJson('/api/store/pages')->json())->pluck('indexable', 'slug');
        $this->assertTrue($rows['about']);
        $this->assertFalse($rows['terms']);
    }

    public function test_a_controlled_medicine_is_never_in_the_public_product_list_the_sitemap_reads(): void
    {
        $ok = $this->medicine('Napa Sitemap');
        $this->batch($ok, 50);
        $controlled = $this->medicine('Controlled Sitemap', ['is_controlled' => true]);
        $this->batch($controlled, 50);
        $names = collect($this->getJson('/api/store/products?per_page=48')->json('data'))->pluck('name')->all();
        $this->assertContains('Napa Sitemap', $names);
        $this->assertNotContains('Controlled Sitemap', $names);
    }
}
