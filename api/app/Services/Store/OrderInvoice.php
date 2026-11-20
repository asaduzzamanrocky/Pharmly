<?php

namespace App\Services\Store;

use App\Models\Order;
use App\Services\BusinessSettings;
use App\Services\ShopIdentity;
use App\Support\Lang;
use App\Support\Money;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * The invoice of an online order as a PDF (A4), following the receipt rules of the POS:
 * the title is "TAX INVOICE" only when the shop turned `tax_invoice_enabled` on (otherwise "RECEIPT"), the seller's name, address,
 * BIN and drug licence are printed, VAT is shown per line and per rate, and the order remembers its own VAT mode.
 * The delivery charge is its OWN line below the goods, outside the goods VAT (it is not part of the VAT breakdown).
 * Language: English or Bangla (the customer's saved language, or ?lang= when staff print it). The PDF is made with mPDF, which shapes Bangla
 * conjuncts correctly, and embeds Hind Siliguri (Latin + Bangla, SIL Open Font License, resources/fonts) for Bangla invoices; English invoices use DejaVu Sans.
 * Medicine names, numbers, order numbers, phone numbers and amounts are never translated. Money is labelled BDT (the same in both languages).
 */
class OrderInvoice
{
    public function __construct(private BusinessSettings $settings) {}

    private function e(?string $s): string
    {
        return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    }

    private function money(int|string $v): string
    {
        return number_format(is_int($v) ? $v / 100 : (float) $v, 2, '.', ',');
    }

    /** The seller block: the shop's own details, from Shop identity. */
    private function seller(): array
    {
        $c = app(ShopIdentity::class)->core();

        return ['name' => $c['name'], 'name_bn' => $c['name_bn'], 'email' => $c['email'], 'address' => $c['address'], 'phone' => $c['phone'], 'bin' => $c['bin'], 'licence' => $c['licence']];
    }

    /** Everything the invoice prints, as plain data (also what the tests check). */
    public function data(Order $order): array
    {
        $order->loadMissing(['items', 'customer:id,name,phone', 'delivery']);
        $s = $this->settings->all();
        $tz = config('app.shop_timezone');
        $includeVat = (bool) $order->prices_include_vat;

        $lines = [];
        $byRate = [];
        foreach ($order->items as $i) {
            $net = Money::toPaisa($i->line_total);
            $tax = Money::toPaisa($i->tax_amount);
            $rate = number_format((float) $i->tax_rate, 2, '.', '');
            $lines[] = [
                'name' => $i->medicine_name, 'unit' => $i->sale_unit, 'qty' => (int) $i->quantity,
                // the price of one pack (what the customer reads): per smallest unit x pack size
                'pack_price' => Money::toPaisa($i->unit_price) * (int) $i->unit_size,
                'vat_rate' => $rate, 'vat' => $tax, 'net' => $net, 'total' => $net + $tax,
            ];
            $byRate[$rate]['net'] = ($byRate[$rate]['net'] ?? 0) + $net;
            $byRate[$rate]['vat'] = ($byRate[$rate]['vat'] ?? 0) + $tax;
        }
        ksort($byRate);

        $goodsNet = Money::toPaisa($order->subtotal);
        $goodsVat = Money::toPaisa($order->tax_total);
        $delivery = Money::toPaisa($order->delivery_fee);
        $total = Money::toPaisa($order->total);
        $cod = $order->payment_method === 'cod' && $order->payment_status !== 'paid';

        return [
            'title' => $s['tax_invoice_enabled'] === '1' ? 'TAX INVOICE' : 'RECEIPT',
            'seller' => $this->seller(),
            'order_no' => $order->order_no,
            'date' => $order->created_at->copy()->timezone($tz)->format('Y-m-d H:i'),
            'customer' => ['name' => $order->customer?->name, 'phone' => $order->customer?->phone],
            'delivery_option' => $order->delivery_option,
            'address' => $order->delivery_option === 'delivery' ? array_filter([
                $order->ship_name, $order->ship_phone, $order->ship_address, $order->ship_area, $order->ship_district ?: $order->ship_city, $order->ship_division,
            ]) : null,
            'zone' => $order->delivery_zone_name ? ['name' => $order->delivery_zone_name, 'eta' => $order->delivery_eta] : null,
            'prices_include_vat' => $includeVat,
            'lines' => $lines,
            'vat_by_rate' => $byRate,
            'goods_net' => $goodsNet, 'goods_vat' => $goodsVat, 'goods_total' => $goodsNet + $goodsVat,
            'delivery_charge' => $delivery,
            'total' => $total,
            'payment' => ['method' => $order->payment_method, 'status' => $order->payment_status, 'reference' => $order->payment_reference],
            'cash_to_collect' => $cod ? $total : 0,
            'status' => $order->status,
        ];
    }

    /** The language of the invoice: the one asked for, else the customer's saved online-account language, else English. */
    public function languageFor(Order $order, ?string $asked = null): string
    {
        if ($asked !== null && $asked !== '') {
            return Lang::normalize($asked);
        }

        return Lang::normalize($order->customer?->language);
    }

    /** Fixed words of the invoice that come from codes (units, payment status), as translatable texts. */
    private function word(string $code): string
    {
        return match ($code) {
            'unit' => __('pc'), 'strip' => __('strip'), 'box' => __('box'),
            'paid' => __('paid'), 'unpaid' => __('unpaid'), 'pending' => __('pending'), 'refund due' => __('refund due'), 'refunded' => __('refunded'),
            default => $code,
        };
    }

    public function html(Order $order, ?string $lang = null): string
    {
        $lang = $this->languageFor($order, $lang);

        $html = Lang::in((object) ['language' => $lang], fn () => $this->render($order, $lang));

        // Bangla numerals only when the shop turned them on (Settings > Business) and the invoice is in Bangla. Only text between tags changes.
        return $lang === 'bn' && $this->settings->all()['bangla_digits'] === '1' ? $this->banglaDigits($html) : $html;
    }

    /** 0-9 -> ০-৯ in the visible text (never inside tags or the style block). */
    public function banglaDigits(string $html): string
    {
        $parts = preg_split('/(<style.*?<\/style>|<span class="keep">.*?<\/span>|<[^>]*>)/s', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        foreach ($parts as $i => $part) {
            if ($i % 2 === 0) {
                $parts[$i] = strtr($part, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
            }
        }

        return implode('', $parts);
    }

    private function render(Order $order, string $lang): string
    {
        $d = $this->data($order);
        $e = fn ($s) => $this->e($s);
        $m = fn ($v) => $this->money($v);
        // Names, phone numbers, BIN, licence and order numbers keep their digits (0-9) even when Bangla numerals are on.
        $k = fn ($s) => '<span class="keep">'.$this->e($s).'</span>';

        $rows = '';
        foreach ($d['lines'] as $l) {
            $rows .= '<tr><td>'.$k($l['name']).'</td><td class="r">'.$l['qty'].' '.$e($this->word($l['unit'])).'</td><td class="r">'.$m($l['pack_price']).'</td><td class="r">'.$e($l['vat_rate']).'%</td><td class="r">'.$m($l['vat']).'</td><td class="r">'.$m($l['total']).'</td></tr>';
        }
        $vat = '';
        foreach ($d['vat_by_rate'] as $rate => $x) {
            $vat .= '<tr><td>'.$e(__('VAT :rate% on :amount', ['rate' => (string) (float) $rate, 'amount' => $m($x['net'])])).'</td><td class="r">'.$m($x['vat']).'</td></tr>';
        }
        $seller = $d['seller'];
        // the Bangla shop name when the invoice is in Bangla and the shop has entered one
        if ($lang === 'bn' && trim((string) $seller['name_bn']) !== '') {
            $seller['name'] = $seller['name_bn'];
        }
        $addr = $d['address'] ? $k(implode(', ', $d['address'])) : $e(__('Store pickup'));
        $title = $d['title'] === 'TAX INVOICE' ? __('TAX INVOICE') : __('RECEIPT');
        $status = $this->word(str_replace('_', ' ', $d['payment']['status']));

        return '<html><head><meta charset="utf-8"><style>
            body { font-family: '.($lang === 'bn' ? 'hindsiliguri' : 'dejavusans').', sans-serif; font-size: 10px; color: #111; }
            h1 { font-size: 17px; margin: 0 0 2px; } .t { font-size: 14px; font-weight: bold; text-align: right; }
            table { width: 100%; border-collapse: collapse; } th { background: #eee; font-size: 9px; text-align: left; }
            th, td { border-bottom: 1px solid #ccc; padding: 4px 5px; vertical-align: top; } .r { text-align: right; }
            .b td { font-weight: bold; background: #f6f6f6; } .m { color: #555; font-size: 9px; } .box { margin: 8px 0; }
        </style></head><body data-language="'.$lang.'">
            <table><tr><td style="border:0"><h1>'.$k($seller['name']).'</h1>
                <div class="m">'.$k($seller['address']).($seller['phone'] ? ' &middot; '.$e(__('Phone')).' '.$k($seller['phone']) : '').($seller['email'] ? ' &middot; '.$k($seller['email']) : '').'</div>
                <div class="m">'.($seller['bin'] ? $e(__('BIN')).' '.$k($seller['bin']) : '').($seller['licence'] ? ' &middot; '.$e(__('Drug licence')).' '.$k($seller['licence']) : '').'</div></td>
                <td style="border:0" class="t">'.$e($title).'<div class="m" style="font-weight:normal">'.$e(__('Order')).' '.$k($d['order_no']).'<br>'.$e($d['date']).' (Asia/Dhaka)</div></td></tr></table>
            <div class="box"><b>'.$e(__('Customer')).':</b> '.$k((string) $d['customer']['name']).' '.$k((string) $d['customer']['phone']).'<br><b>'.$e(__('Deliver to')).':</b> '.$addr
            .($d['zone'] ? '<br><b>'.$e(__('Delivery zone')).':</b> '.$e($d['zone']['name']).($d['zone']['eta'] ? ' ('.$e($d['zone']['eta']).')' : '') : '').'</div>
            <table><thead><tr><th>'.$e(__('Item')).'</th><th class="r">'.$e(__('Qty')).'</th><th class="r">'.$e(__('Price per pack')).'</th><th class="r">'.$e(__('VAT %')).'</th><th class="r">'.$e(__('VAT')).'</th><th class="r">'.$e(__('Total')).'</th></tr></thead><tbody>'.$rows.'</tbody></table>
            <table style="width:55%;margin-left:45%;margin-top:8px">
                <tr><td>'.$e(__('Goods (excl. VAT)')).'</td><td class="r">'.$m($d['goods_net']).'</td></tr>'.$vat.'
                <tr><td>'.$e($d['prices_include_vat'] ? __('Goods total (prices include VAT)') : __('Goods total (VAT added to the prices)')).'</td><td class="r">'.$m($d['goods_total']).'</td></tr>
                <tr><td>'.$e(__('Delivery charge')).' <span class="m">'.$e(__('(separate line, not part of the goods VAT)')).'</span></td><td class="r">'.$m($d['delivery_charge']).'</td></tr>
                <tr class="b"><td>'.$e(__('TOTAL (BDT)')).'</td><td class="r">'.$m($d['total']).'</td></tr>
            </table>
            <p class="m">'.$e(__('Payment')).': '.$e(strtoupper($d['payment']['method'])).' &middot; '.$e($status).($d['payment']['reference'] ? ' ('.$k($d['payment']['reference']).')' : '')
            .($d['cash_to_collect'] > 0 ? '<br><b>'.$e(__('Cash to collect on delivery')).': BDT '.$m($d['cash_to_collect']).'</b>' : '').'</p>
            <p class="m">'.$e(__('All amounts are in BDT.')).'</p>
        </body></html>';
    }

    /** The PDF as a binary string. */
    public function pdf(Order $order, ?string $lang = null): string
    {
        $lang = $this->languageFor($order, $lang);
        $defaults = (new ConfigVariables)->getDefaults();
        $fonts = (new FontVariables)->getDefaults();
        $tmp = storage_path('app/mpdf');
        if (! is_dir($tmp)) {
            mkdir($tmp, 0775, true);
        }

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'tempDir' => $tmp,
            'fontDir' => array_merge($defaults['fontDir'], [resource_path('fonts')]),
            // Hind Siliguri has Latin and Bangla letters and mPDF shapes it correctly (conjuncts, vowel signs, bold). Noto Sans Bengali was tried
            // first: mPDF cannot read its glyph tables. useOTL turns on the shaping that Bangla needs.
            'fontdata' => ['hindsiliguri' => ['R' => 'HindSiliguri-Regular.ttf', 'B' => 'HindSiliguri-Bold.ttf', 'useOTL' => 0xFF]] + $fonts['fontdata'],
            'default_font' => 'dejavusans',
        ]);
        $mpdf->SetTitle($order->order_no);
        $mpdf->WriteHTML($this->html($order, $lang));

        return $mpdf->Output('', Destination::STRING_RETURN);
    }
}
