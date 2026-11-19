<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\StoreAccount;
use App\Services\Store\OrderInvoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\FakesBangla;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

/**
 * The online-order PDF invoice in Bangla: the words come from lang/bn.json (fixtures here), the PDF embeds a Bangla font, and medicine names,
 * numbers and amounts are exactly the same as in English. The fixture Bangla below exists only in this test.
 */
class BanglaInvoiceTest extends TestCase
{
    use FakesBangla;
    use MakesStoreData;
    use RefreshDatabase;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bangla([
            'RECEIPT' => 'রসিদ', 'Item' => 'পণ্য', 'Customer' => 'ক্রেতা', 'Order' => 'অর্ডার', 'Total' => 'মোট', 'Store pickup' => 'দোকান থেকে সংগ্রহ',
            'strip' => 'স্ট্রিপ', 'Payment' => 'পেমেন্ট', 'Drug licence' => 'ড্রাগ লাইসেন্স', 'Deliver to' => 'ডেলিভারির ঠিকানা', 'unpaid' => 'অপরিশোধিত',
            'TOTAL (BDT)' => 'সর্বমোট (BDT)', 'All amounts are in BDT.' => 'সব অঙ্ক BDT-তে।', 'Goods (excl. VAT)' => 'পণ্য (ভ্যাট ছাড়া)',
        ]);
    }

    private function order(): Order
    {
        [$this->token] = $this->registerCustomer();
        $this->setting('shop_name', 'Rahman Pharmacy');
        $this->setting('licence_no', 'DGDA-777');
        $m = $this->medicine('Napa Extra', ['strength' => '500 mg', 'selling_price' => '2.00', 'units_per_strip' => 10, 'tax_rate' => 5]);
        $this->batch($m, 500);
        $id = $this->as($this->token)->postJson('/api/store/orders', $this->checkout($m, ['delivery_option' => 'pickup'], 2))->assertCreated()->json('order.id');

        return Order::findOrFail($id);
    }

    public function test_the_invoice_is_english_by_default_and_bangla_when_asked_or_when_the_customer_saved_bangla(): void
    {
        $order = $this->order();
        $inv = app(OrderInvoice::class);

        $en = $inv->html($order);
        $this->assertStringContainsString('RECEIPT', $en);
        $this->assertStringContainsString('Store pickup', $en);
        $this->assertStringContainsString('<body data-language="en">', $en);

        $bn = $inv->html($order, 'bn');
        $this->assertStringContainsString('রসিদ', $bn);
        $this->assertStringContainsString('দোকান থেকে সংগ্রহ', $bn);
        $this->assertStringContainsString('<body data-language="bn">', $bn);
        $this->assertStringNotContainsString('Store pickup', $bn);
        $this->assertStringContainsString('Delivery charge', $bn, 'a text with no Bangla line yet stays English');

        StoreAccount::query()->update(['language' => 'bn']);
        $this->assertStringContainsString('রসিদ', $inv->html($order->fresh()));   // the customer's saved language, no ?lang=
        $this->assertSame('en', app()->getLocale(), 'the language of the running process is put back');
    }

    public function test_medicine_names_numbers_and_amounts_are_the_same_in_both_languages(): void
    {
        $order = $this->order();
        $inv = app(OrderInvoice::class);
        $en = $inv->html($order, 'en');
        $bn = $inv->html($order, 'bn');

        foreach (['Napa Extra 500 mg', $order->order_no, 'DGDA-777', 'Rahman Pharmacy', '5%'] as $keep) {
            $this->assertStringContainsString($keep, $en, $keep);
            $this->assertStringContainsString($keep, $bn, $keep);
        }
        preg_match_all('/\d[\d,]*\.\d{2}/', $en, $a);
        preg_match_all('/\d[\d,]*\.\d{2}/', $bn, $b);
        $this->assertNotEmpty($a[0]);
        $this->assertSame($a[0], $b[0], 'every amount is identical, digits stay 0-9');
    }

    public function test_the_pdf_embeds_the_bangla_font_only_when_bangla_is_used(): void
    {
        $order = $this->order();
        $inv = app(OrderInvoice::class);

        $en = $inv->pdf($order, 'en');
        $bn = $inv->pdf($order, 'bn');
        if (getenv('KEEP_INVOICE_PDF')) {   // for looking at the result by eye
            file_put_contents(getenv('KEEP_INVOICE_PDF'), $bn);
        }
        $this->assertStringStartsWith('%PDF', $en);
        $this->assertStringStartsWith('%PDF', $bn);
        $this->assertStringNotContainsString('HindSiliguri', $en);
        $this->assertStringContainsString('HindSiliguri', $bn, 'the Bangla font is embedded in the PDF');
        $this->assertStringContainsString('DejaVuSans', $en, 'English keeps its own font');
    }

    public function test_staff_can_ask_for_the_language_and_the_customer_downloads_in_their_own(): void
    {
        $order = $this->order();
        $manager = $this->staff('Manager');

        $res = $this->asStaff($manager)->get("/api/online-orders/{$order->id}/invoice?lang=bn")->assertOk();
        $this->assertStringContainsString('HindSiliguri', $res->getContent());
        $res = $this->asStaff($manager)->get("/api/online-orders/{$order->id}/invoice")->assertOk();
        $this->assertStringNotContainsString('HindSiliguri', $res->getContent());

        StoreAccount::query()->update(['language' => 'bn']);
        $res = $this->as($this->token)->get("/api/store/orders/{$order->order_no}/invoice")->assertOk();
        $this->assertStringContainsString('HindSiliguri', $res->getContent());
    }

    public function test_bangla_numerals_only_when_the_shop_setting_asks_for_them(): void
    {
        $order = $this->order();
        $inv = app(OrderInvoice::class);

        $this->assertStringContainsString('40.00', $inv->html($order, 'bn'), 'default: the digits we use today');
        $this->assertStringNotContainsString('৪', $inv->html($order, 'bn'));

        $this->asStaff($this->staff('Admin'))->putJson('/api/settings/business', [
            'shop_name' => 'Rahman Pharmacy', 'vat_rate' => 0, 'bangla_digits' => true,
        ])->assertOk()->assertJsonPath('bangla_digits', '1');
        $bn = $inv->html($order, 'bn');
        $this->assertStringContainsString('৪০.০০', $bn);
        $this->assertStringNotContainsString('40.00', $bn);
        foreach (['Napa Extra 500 mg', $order->order_no, 'DGDA-777'] as $keep) {
            $this->assertStringContainsString($keep, $bn, "$keep keeps its digits even with Bangla numerals on");
        }
        $this->assertStringContainsString('font-size: 10px', $bn, 'numbers inside the style block are not touched');
        $this->assertStringContainsString('40.00', $inv->html($order, 'en'), 'English invoices keep 0-9');
        $this->assertTrue($this->getJson('/api/store/settings')->json('bangla_digits'));
    }
}
