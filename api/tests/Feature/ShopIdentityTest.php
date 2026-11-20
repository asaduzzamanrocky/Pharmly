<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Order;
use App\Services\Store\OrderInvoice;
use App\Support\BdPhone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

/** Step 1 of the shop basics: names, contact details, hours, social links, logo and favicon. Admin only, audited, validated. */
class ShopIdentityTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    private function good(array $extra = []): array
    {
        $day = ['mode' => 'hours', 'open' => '09:00', 'close' => '21:00'];

        return array_merge([
            'shop_name' => 'Rahman Pharmacy', 'shop_name_bn' => 'রহমান ফার্মেসি', 'shop_phone' => '+8801712345678', 'whatsapp' => '017 1234-5678',
            'shop_email' => 'hello@rahman-pharmacy.example', 'shop_address' => '12 Road, Dhaka', 'map_url' => 'https://maps.google.com/?q=rahman+pharmacy',
            'licence_no' => 'DGDA-777', 'social_facebook' => 'https://www.facebook.com/rahmanpharmacy', 'social_instagram' => 'https://instagram.com/rahman',
            'opening_hours' => ['sat' => $day, 'sun' => $day, 'mon' => $day, 'tue' => $day, 'wed' => $day, 'thu' => $day, 'fri' => ['mode' => 'closed']],
        ], $extra);
    }

    private function admin()
    {
        return $this->staff('Admin');
    }

    // ---- who may do it ----

    public function test_only_an_admin_can_read_or_change_the_identity_and_a_guest_cannot(): void
    {
        $this->getJson('/api/settings/identity')->assertUnauthorized();
        foreach (['Manager', 'Pharmacist', 'Cashier', 'Delivery'] as $role) {
            $u = $this->staff($role);
            $this->asStaff($u)->getJson('/api/settings/identity')->assertForbidden();
            $this->asStaff($u)->putJson('/api/settings/identity', $this->good())->assertForbidden();
            $this->asStaff($u)->post('/api/settings/identity/logo', ['file' => UploadedFile::fake()->image('a.png')], ['Accept' => 'application/json'])->assertForbidden();
        }
        $this->assertSame('', $this->settingValue('shop_name_bn'), 'nothing was changed');
    }

    private function settingValue(string $key): string
    {
        return (string) \DB::table('settings')->where('key', $key)->value('value');
    }

    // ---- saving, normalising, auditing ----

    public function test_an_admin_saves_the_identity_numbers_are_stored_in_the_national_form_and_the_change_is_audited_with_old_and_new(): void
    {
        $admin = $this->admin();
        $this->setting('shop_phone', '01911111111');
        $res = $this->asStaff($admin)->putJson('/api/settings/identity', $this->good())->assertOk();

        $res->assertJsonPath('shop_name', 'Rahman Pharmacy')->assertJsonPath('shop_name_bn', 'রহমান ফার্মেসি')
            ->assertJsonPath('shop_phone', '01712345678')->assertJsonPath('whatsapp', '01712345678')->assertJsonPath('opening_hours.mon.ranges.0.open', '09:00')
            ->assertJsonPath('opening_hours.fri.mode', 'closed')->assertJsonPath('missing', []);

        $log = AuditLog::where('action', 'settings.changed')->latest('id')->firstOrFail();
        $this->assertSame($admin->id, $log->user_id);
        $changes = $log->meta['changes'] ?? $log->context['changes'] ?? null;
        $this->assertNotNull($changes, 'the audit entry has the changes');
        $this->assertSame(['old' => '01911111111', 'new' => '01712345678'], $changes['shop_phone']);
        $this->assertSame('Rahman Pharmacy', $changes['shop_name']['new']);

        // saving the same thing again changes nothing and writes no new entry
        $count = AuditLog::count();
        $this->asStaff($admin)->putJson('/api/settings/identity', $this->good())->assertOk();
        $this->assertSame($count, AuditLog::count());
    }

    public function test_the_phone_and_whatsapp_formats_are_checked(): void
    {
        $admin = $this->admin();
        foreach (['12345', 'abc', '01212345678', '+8801112345', '0171234567890'] as $bad) {
            $this->asStaff($admin)->putJson('/api/settings/identity', $this->good(['shop_phone' => $bad]))->assertUnprocessable()->assertJsonValidationErrors('shop_phone');
        }
        foreach (['01712345678', '+880 1712-345678', '8801812345678', '02 9876543', '0312-345678'] as $ok) {
            $this->asStaff($admin)->putJson('/api/settings/identity', $this->good(['shop_phone' => $ok]))->assertOk();
        }
        // WhatsApp must be a MOBILE number
        $this->asStaff($admin)->putJson('/api/settings/identity', $this->good(['whatsapp' => '02 9876543']))->assertUnprocessable()->assertJsonValidationErrors('whatsapp');
        $this->asStaff($admin)->putJson('/api/settings/identity', $this->good(['whatsapp' => '']))->assertOk()->assertJsonPath('whatsapp', '');

        $this->assertSame('01712345678', BdPhone::normalize('+880-171-2345678'));
        $this->assertSame('tel:+8801712345678', BdPhone::telHref('01712345678'));
        $this->assertSame('https://wa.me/8801712345678', BdPhone::whatsappHref('01712345678'));
        $this->assertNull(BdPhone::telHref(null));
    }

    public function test_email_links_and_hours_are_validated(): void
    {
        $admin = $this->admin();
        $bad = [
            'shop_email' => ['not-an-email', 'a@b'],
            'map_url' => ['http://maps.example/x', 'javascript:alert(1)', 'https://user:pw@evil.example/x', 'maps.google.com/x'],
            'social_facebook' => ['https://evil.example/facebook.com', 'https://notfacebook.com/x', 'http://facebook.com/x'],
            'social_instagram' => ['https://facebook.com/x'],
            'bin' => ['abc', '123'],
        ];
        foreach ($bad as $field => $values) {
            foreach ($values as $v) {
                $this->asStaff($admin)->putJson('/api/settings/identity', $this->good([$field => $v]))->assertUnprocessable()->assertJsonValidationErrors($field);
            }
        }
        $this->asStaff($admin)->putJson('/api/settings/identity', $this->good(['shop_name' => 'A']))->assertUnprocessable()->assertJsonValidationErrors('shop_name');

        $day = ['mode' => 'hours', 'ranges' => [['open' => '09:00', 'close' => '21:00']]];
        foreach ([
            ['mode' => 'hours', 'ranges' => [['open' => '9am', 'close' => '5pm']]], ['mode' => 'hours', 'ranges' => [['open' => '09:00']]], ['mode' => 'banana'],
            ['mode' => 'hours', 'ranges' => [['open' => '09:00', 'close' => '09:00']]],                                  // the same time: use 24 hours
            ['mode' => 'hours', 'ranges' => []],
            ['mode' => 'hours', 'ranges' => [['open' => '08:00', 'close' => '10:00'], ['open' => '11:00', 'close' => '12:00'], ['open' => '13:00', 'close' => '14:00']]],   // three ranges
        ] as $wrong) {
            $this->asStaff($admin)->putJson('/api/settings/identity', $this->good(['opening_hours' => ['sat' => $wrong, 'sun' => $day]]))->assertUnprocessable()->assertJsonValidationErrors('opening_hours.sat');
        }
        // 24 hours, and a day left out counts as closed
        $res = $this->asStaff($admin)->putJson('/api/settings/identity', $this->good(['opening_hours' => ['sat' => ['mode' => '24h']]]))->assertOk();
        $res->assertJsonPath('opening_hours.sat.mode', '24h')->assertJsonPath('opening_hours.sun.mode', 'closed');
    }

    public function test_a_day_can_have_two_ranges_and_a_close_before_the_open_means_after_midnight(): void
    {
        $admin = $this->admin();
        $res = $this->asStaff($admin)->putJson('/api/settings/identity', $this->good(['opening_hours' => [
            'sat' => ['mode' => 'hours', 'ranges' => [['open' => '17:00', 'close' => '21:00'], ['open' => '09:00', 'close' => '14:00']]],   // given in the wrong order: saved sorted
            'sun' => ['mode' => 'hours', 'ranges' => [['open' => '22:00', 'close' => '02:00']]],                                           // 10 PM until 2 AM next day
            'mon' => ['mode' => 'hours', 'ranges' => [['open' => '09:00', 'close' => '14:00'], ['open' => '17:00', 'close' => '02:00']]],  // two ranges, the second past midnight
            'tue' => ['mode' => 'closed'],
        ]]))->assertOk();
        $res->assertJsonPath('opening_hours.sat.ranges.0.open', '09:00')->assertJsonPath('opening_hours.sat.ranges.1.close', '21:00')
            ->assertJsonPath('opening_hours.sun.ranges.0.close', '02:00')->assertJsonPath('opening_hours.mon.ranges.1.open', '17:00');
        $this->getJson('/api/store/settings')->assertOk()->assertJsonPath('opening_hours.sun.ranges.0.open', '22:00')->assertJsonPath('timezone', 'Asia/Dhaka');

        // the older single-range shape is still understood
        $this->setting('opening_hours', json_encode(['wed' => ['mode' => 'hours', 'open' => '08:00', 'close' => '12:00']]));
        $this->getJson('/api/store/settings')->assertJsonPath('opening_hours.wed.ranges.0.open', '08:00')->assertJsonPath('opening_hours.wed.mode', 'hours');
    }

    public function test_overlapping_ranges_and_a_night_that_runs_into_the_next_days_hours_are_refused(): void
    {
        $admin = $this->admin();
        $put = fn (array $hours) => $this->asStaff($admin)->putJson('/api/settings/identity', $this->good(['opening_hours' => $hours]));

        // two ranges on one day that overlap, also when one is past midnight
        $put(['sat' => ['mode' => 'hours', 'ranges' => [['open' => '09:00', 'close' => '15:00'], ['open' => '14:00', 'close' => '18:00']]]])->assertUnprocessable()->assertJsonValidationErrors('opening_hours.sat');
        $put(['sat' => ['mode' => 'hours', 'ranges' => [['open' => '09:00', 'close' => '03:00'], ['open' => '23:00', 'close' => '23:30']]]])->assertUnprocessable()->assertJsonValidationErrors('opening_hours.sat');
        // touching ranges are fine
        $put(['sat' => ['mode' => 'hours', 'ranges' => [['open' => '09:00', 'close' => '14:00'], ['open' => '14:00', 'close' => '18:00']]]])->assertOk();

        // Saturday night until 2 AM runs into Sunday, which opens at 1 AM: overlap
        $put([
            'sat' => ['mode' => 'hours', 'ranges' => [['open' => '22:00', 'close' => '02:00']]],
            'sun' => ['mode' => 'hours', 'ranges' => [['open' => '01:00', 'close' => '09:00']]],
        ])->assertUnprocessable()->assertJsonValidationErrors('opening_hours.sun');
        // Sunday opening at 2 AM or later is fine; a 24-hour Sunday after a night past midnight overlaps
        $put([
            'sat' => ['mode' => 'hours', 'ranges' => [['open' => '22:00', 'close' => '02:00']]],
            'sun' => ['mode' => 'hours', 'ranges' => [['open' => '02:00', 'close' => '09:00']]],
        ])->assertOk();
        $put(['sat' => ['mode' => 'hours', 'ranges' => [['open' => '22:00', 'close' => '02:00']]], 'sun' => ['mode' => '24h']])->assertUnprocessable()->assertJsonValidationErrors('opening_hours.sun');
        // the week wraps: Friday night into Saturday morning
        $put([
            'fri' => ['mode' => 'hours', 'ranges' => [['open' => '23:00', 'close' => '03:00']]],
            'sat' => ['mode' => 'hours', 'ranges' => [['open' => '02:00', 'close' => '09:00']]],
        ])->assertUnprocessable()->assertJsonValidationErrors('opening_hours.sat');
    }

    // ---- what the storefront sees ----

    public function test_the_public_settings_carry_the_identity_and_links_but_never_the_bin(): void
    {
        $this->asStaff($this->admin())->putJson('/api/settings/identity', $this->good(['bin' => '000123456-0101']))->assertOk();
        $res = $this->getJson('/api/store/settings')->assertOk();
        $res->assertJsonPath('shop_name', 'Rahman Pharmacy')->assertJsonPath('shop_name_bn', 'রহমান ফার্মেসি')->assertJsonPath('phone_tel', 'tel:+8801712345678')
            ->assertJsonPath('whatsapp_link', 'https://wa.me/8801712345678')->assertJsonPath('map_url', 'https://maps.google.com/?q=rahman+pharmacy')
            ->assertJsonPath('social.facebook', 'https://www.facebook.com/rahmanpharmacy')->assertJsonPath('opening_hours.sat.ranges.0.close', '21:00')
            ->assertJsonPath('hours_filled', true)->assertJsonPath('licence_no', 'DGDA-777')->assertJsonPath('logo_url', null);
        $this->assertStringNotContainsString('000123456-0101', $res->getContent());
        $this->assertArrayNotHasKey('social_tiktok', $res->json('social'), 'empty links are not listed');
    }

    // ---- logo and favicon ----

    public function test_a_logo_is_checked_by_content_resized_stored_privately_and_served_publicly(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $json = ['Accept' => 'application/json'];

        // not pictures, however they are named
        $fake = function (string $name, string $content) {
            $p = tempnam(sys_get_temp_dir(), 'lg');
            file_put_contents($p, $content);

            return new UploadedFile($p, $name, 'image/png', null, true);
        };
        $this->asStaff($admin)->post('/api/settings/identity/logo', ['file' => $fake('logo.png', '<?php echo 1; ?>')], $json)->assertUnprocessable();
        $this->asStaff($admin)->post('/api/settings/identity/logo', ['file' => $fake('logo.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')], $json)->assertUnprocessable();
        $this->asStaff($admin)->post('/api/settings/identity/logo', ['file' => UploadedFile::fake()->create('big.png', 3000, 'image/png')], $json)->assertUnprocessable();
        $this->asStaff($admin)->post('/api/settings/identity/logo', ['file' => UploadedFile::fake()->image('tiny.png', 8, 8)], $json)->assertUnprocessable();
        $this->asStaff($admin)->post('/api/settings/identity/banner', ['file' => UploadedFile::fake()->image('a.png')], $json)->assertNotFound();
        $this->assertSame([], Storage::disk('local')->allFiles());

        // a big picture is drawn again no larger than 600 x 300
        $this->asStaff($admin)->post('/api/settings/identity/logo', ['file' => UploadedFile::fake()->image('big.jpg', 2400, 1200)], $json)->assertCreated();
        $path = (string) \DB::table('settings')->where('key', 'logo_path')->value('value');
        $this->assertMatchesRegularExpression('#^branding/logo-[A-Za-z0-9]{40}\.png$#', $path, 'a generated name, never the uploaded one');
        [$w, $h] = getimagesizefromstring(Storage::disk('local')->get($path));
        $this->assertLessThanOrEqual(600, $w);
        $this->assertLessThanOrEqual(300, $h);

        // served to everyone, as a PNG, with a cache header; the URL is in the public settings
        app('auth')->forgetGuards();
        $this->flushHeaders();
        $res = $this->get('/api/store/branding/logo')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertStringContainsString('max-age', $res->headers->get('Cache-Control'));
        $this->assertStringStartsWith('/api/store/branding/logo?v=', $this->getJson('/api/store/settings')->json('logo_url'));
        $this->get('/api/store/branding/favicon')->assertNotFound();
        $this->get('/api/store/branding/secret')->assertNotFound();

        // a new logo replaces and deletes the old file; the change is audited
        $this->asStaff($admin)->post('/api/settings/identity/logo', ['file' => UploadedFile::fake()->image('new.png', 300, 100)], $json)->assertCreated();
        Storage::disk('local')->assertMissing($path);
        $this->assertCount(1, Storage::disk('local')->allFiles());
        $this->assertTrue(AuditLog::where('action', 'settings.changed')->get()->contains(fn ($l) => isset(($l->meta ?? $l->context ?? [])['changes']['logo_path'])));

        // favicon is limited to 128 x 128; delete removes the file
        $this->asStaff($admin)->post('/api/settings/identity/favicon', ['file' => UploadedFile::fake()->image('f.png', 512, 512)], $json)->assertCreated();
        $fav = (string) \DB::table('settings')->where('key', 'favicon_path')->value('value');
        [$fw, $fh] = getimagesizefromstring(Storage::disk('local')->get($fav));
        $this->assertSame([128, 128], [$fw, $fh]);
        $this->asStaff($admin)->deleteJson('/api/settings/identity/favicon')->assertOk();
        Storage::disk('local')->assertMissing($fav);
        app('auth')->forgetGuards();
        $this->flushHeaders();
        $this->get('/api/store/branding/favicon')->assertNotFound();
    }

    // ---- the dashboard warning ----

    public function test_the_dashboard_warns_admin_and_manager_until_name_phone_address_licence_and_hours_are_filled_in(): void
    {
        $admin = $this->admin();
        $d = $this->asStaff($admin)->getJson('/api/dashboard')->assertOk();
        $this->assertSame(['Shop name', 'Phone', 'Address', 'DGDA licence number', 'Opening hours'], $d->json('setup_warnings.missing'));
        $this->asStaff($this->staff('Manager'))->getJson('/api/dashboard')->assertOk()->assertJsonPath('setup_warnings.missing.0', 'Shop name');
        $this->assertNull($this->asStaff($this->staff('Cashier'))->getJson('/api/dashboard')->json('setup_warnings'));

        // one at a time
        $this->asStaff($admin)->putJson('/api/settings/identity', ['shop_name' => 'Rahman Pharmacy', 'shop_phone' => '01712345678'])->assertOk();
        $this->assertSame(['Address', 'DGDA licence number', 'Opening hours'], $this->asStaff($admin)->getJson('/api/dashboard')->json('setup_warnings.missing'));
        // every day closed is still "not filled in"
        $this->asStaff($admin)->putJson('/api/settings/identity', ['shop_name' => 'Rahman Pharmacy', 'shop_address' => '12 Road', 'licence_no' => 'DGDA-1', 'opening_hours' => ['sat' => ['mode' => 'closed']]])->assertOk();
        $this->assertSame(['Opening hours'], $this->asStaff($admin)->getJson('/api/dashboard')->json('setup_warnings.missing'));

        $this->asStaff($admin)->putJson('/api/settings/identity', $this->good())->assertOk();
        $this->assertSame([], $this->asStaff($admin)->getJson('/api/dashboard')->json('setup_warnings.missing'), 'nothing of the identity is missing (the content pages still warn separately)');
    }

    // ---- the invoice ----

    public function test_the_invoice_uses_the_bangla_shop_name_in_bangla_and_the_english_name_otherwise(): void
    {
        $this->asStaff($this->admin())->putJson('/api/settings/identity', $this->good())->assertOk();
        [$token] = $this->registerCustomer();
        $m = $this->medicine('Napa', ['selling_price' => '2.00']);
        $this->batch($m, 50);
        $id = $this->as($token)->postJson('/api/store/orders', $this->checkout($m, ['delivery_option' => 'pickup']))->assertCreated()->json('order.id');
        $inv = app(OrderInvoice::class);

        $en = $inv->html(Order::findOrFail($id), 'en');
        $bn = $inv->html(Order::findOrFail($id), 'bn');
        $this->assertStringContainsString('Rahman Pharmacy', $en);
        $this->assertStringNotContainsString('রহমান ফার্মেসি', $en);
        $this->assertStringContainsString('রহমান ফার্মেসি', $bn);
        $this->assertStringContainsString('hello@rahman-pharmacy.example', $en);

        // without a Bangla name the English one is used in Bangla too
        $this->setting('shop_name_bn', '');
        $this->assertStringContainsString('Rahman Pharmacy', $inv->html(Order::findOrFail($id), 'bn'));
    }
}
