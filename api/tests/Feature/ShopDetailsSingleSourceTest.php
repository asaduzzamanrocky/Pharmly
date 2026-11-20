<?php

namespace Tests\Feature;

use App\Console\Commands\PreflightCommand;
use App\Models\Order;
use App\Services\Messaging\MessageProvider;
use App\Services\ShopIdentity;
use App\Services\Store\OrderInvoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

/** The shop's own details are entered once, in Shop identity, and every document and check reads them from there. */
class ShopDetailsSingleSourceTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    private const DETAILS = [
        'shop_name' => 'Karim Family Pharmacy', 'shop_address' => '77 Lake Road, Khulna', 'shop_phone' => '01811223344', 'bin' => '000555666-0101', 'licence_no' => 'DGDA-KH-2026-5',
    ];

    private function enter(): void
    {
        $this->asStaff($this->staff('Admin'))->putJson('/api/settings/identity', self::DETAILS + ['shop_name_bn' => 'করিম ফার্মেসি'])->assertOk();
    }

    public function test_the_values_entered_in_shop_identity_are_what_the_receipt_the_invoice_the_storefront_and_the_preflight_use(): void
    {
        // before: the preflight complains about the empty BIN and licence
        $levels = fn () => collect(app(PreflightCommand::class)->checks())->mapWithKeys(fn ($r) => [$r['check'] => $r['level']])->all();
        $this->assertSame('FAIL', $levels()['BIN']);
        $this->assertSame('FAIL', $levels()['DGDA licence']);

        $this->enter();

        // the receipt reads /api/settings/business (every selling role)
        $receipt = $this->asStaff($this->staff('Cashier'))->getJson('/api/settings/business')->assertOk()->json();
        foreach (self::DETAILS as $key => $value) {
            $this->assertSame($value, $receipt[$key], "receipt data: $key");
        }
        $this->assertSame('করিম ফার্মেসি', $receipt['shop_name_bn']);

        // the preflight (BIN and licence) read Shop identity
        $this->assertSame('PASS', $levels()['BIN']);
        $this->assertSame('PASS', $levels()['DGDA licence']);

        // the storefront footer data
        $pub = $this->getJson('/api/store/settings')->assertOk();
        $pub->assertJsonPath('shop_name', 'Karim Family Pharmacy')->assertJsonPath('shop_address', '77 Lake Road, Khulna')->assertJsonPath('shop_phone', '01811223344')->assertJsonPath('licence_no', 'DGDA-KH-2026-5');

        // the invoice, in both languages
        [$token] = $this->registerCustomer();
        $m = $this->medicine('Napa', ['selling_price' => '2.00']);
        $this->batch($m, 50);
        $id = $this->as($token)->postJson('/api/store/orders', $this->checkout($m, ['delivery_option' => 'pickup']))->assertCreated()->json('order.id');
        $inv = app(OrderInvoice::class);
        foreach (['en', 'bn'] as $lang) {
            $html = $inv->html(Order::findOrFail($id), $lang);
            foreach (['77 Lake Road, Khulna', '01811223344', '000555666-0101', 'DGDA-KH-2026-5'] as $needle) {
                $this->assertStringContainsString($needle, $html, "invoice ($lang): $needle");
            }
        }
        $this->assertStringContainsString('Karim Family Pharmacy', $inv->html(Order::findOrFail($id), 'en'));
        $this->assertStringContainsString('করিম ফার্মেসি', $inv->html(Order::findOrFail($id), 'bn'));
    }

    public function test_a_change_in_shop_identity_reaches_the_documents_at_once_and_the_old_page_cannot_undo_it(): void
    {
        $this->enter();
        $this->asStaff($this->staff('Admin'))->putJson('/api/settings/identity', ['shop_name' => 'Karim Family Pharmacy', 'bin' => '000777888-0101'])->assertOk();
        // the old page tries to put the old values back: nothing happens
        $this->asStaff($this->staff('Admin'))->putJson('/api/settings/business', ['vat_rate' => 5, 'shop_name' => 'Old', 'bin' => '000555666-0101'])->assertOk();

        $this->assertSame('000777888-0101', app(ShopIdentity::class)->core()['bin']);
        $this->assertSame('Karim Family Pharmacy', app(ShopIdentity::class)->core()['name']);
        $this->assertSame('000777888-0101', $this->asStaff($this->staff('Cashier'))->getJson('/api/settings/business')->json('bin'));
    }

    public function test_the_shop_name_in_messages_comes_from_shop_identity(): void
    {
        $fake = new class implements MessageProvider
        {
            public array $sent = [];

            public function send(string $phone, string $message): void
            {
                $this->sent[] = $message;
            }
        };
        $this->app->instance(MessageProvider::class, $fake);
        $this->enter();
        [$token] = $this->registerCustomer();
        $m = $this->medicine('Napa');
        $id = $this->as($token)->postJson('/api/store/requests', ['medicine_id' => $m->id])->json('id');
        $this->batch($m, 50);
        $this->asStaff($this->staff('Pharmacist'))->postJson("/api/medicine-requests/$id/notify")->assertOk();
        $this->assertStringStartsWith('Karim Family Pharmacy: Napa is now available', end($fake->sent));   // the last message (the first was the sign-up code)
    }

    public function test_the_migration_carries_saved_values_over_unchanged_and_converts_old_hours(): void
    {
        foreach (self::DETAILS as $k => $v) {
            $this->setting($k, $v);
        }
        $legacy = ['sat' => ['mode' => 'hours', 'open' => '09:00', 'close' => '21:00'], 'sun' => ['mode' => '24h'], 'mon' => ['mode' => 'closed'], 'tue' => ['mode' => 'hours', 'open' => '22:00', 'close' => '02:00']];
        $this->setting('opening_hours', json_encode($legacy));
        $before = \DB::table('settings')->whereIn('key', array_keys(self::DETAILS))->orderBy('key')->pluck('value', 'key')->all();

        $migration = require database_path('migrations/2026_12_11_000001_shop_identity_carry_over.php');
        $migration->up();
        $migration->up();    // running it again changes nothing

        $after = \DB::table('settings')->whereIn('key', array_keys(self::DETAILS))->orderBy('key')->pluck('value', 'key')->all();
        $this->assertSame($before, $after, 'nothing lost, nothing changed');
        $core = app(ShopIdentity::class)->core();
        $this->assertSame([self::DETAILS['shop_name'], self::DETAILS['shop_address'], self::DETAILS['shop_phone'], self::DETAILS['bin'], self::DETAILS['licence_no']], [$core['name'], $core['address'], $core['phone'], $core['bin'], $core['licence']]);

        $hours = json_decode((string) \DB::table('settings')->where('key', 'opening_hours')->value('value'), true);
        $this->assertSame(['mode' => 'hours', 'ranges' => [['open' => '09:00', 'close' => '21:00']]], $hours['sat']);
        $this->assertSame(['mode' => '24h'], $hours['sun']);
        $this->assertSame(['mode' => 'closed'], $hours['mon']);
        $this->assertSame(['mode' => 'hours', 'ranges' => [['open' => '22:00', 'close' => '02:00']]], $hours['tue'], 'a night shift keeps its meaning');
    }

    public function test_the_migration_on_an_empty_install_changes_nothing(): void
    {
        $migration = require database_path('migrations/2026_12_11_000001_shop_identity_carry_over.php');
        $migration->up();
        $this->assertSame(0, \DB::table('settings')->whereIn('key', ['shop_name', 'bin', 'licence_no', 'opening_hours'])->count());
    }
}
