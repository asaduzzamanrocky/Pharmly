<?php

namespace App\Services\Store;

use App\Models\Order;
use App\Services\BusinessSettings;
use App\Support\Money;
use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * The invoice of an online order as a PDF (A4), following the receipt rules of the POS:
 * the title is "TAX INVOICE" only when the shop turned `tax_invoice_enabled` on (otherwise "RECEIPT"), the seller's name, address,
 * BIN and drug licence are printed, VAT is shown per line and per rate, and the order remembers its own VAT mode.
 * The delivery charge is its OWN line below the goods, outside the goods VAT (it is not part of the VAT breakdown).
 * The PDF font has no taka sign, so money is labelled BDT, and Bangla text needs a Bangla font that the PDF does not embed:
 * the invoice is printed in English.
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
            'seller' => ['name' => $s['shop_name'], 'address' => $s['shop_address'], 'phone' => $s['shop_phone'], 'bin' => $s['bin'], 'licence' => $s['licence_no']],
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

    public function html(Order $order): string
    {
        $d = $this->data($order);
        $e = fn ($s) => $this->e($s);
        $m = fn ($v) => $this->money($v);

        $rows = '';
        foreach ($d['lines'] as $l) {
            $rows .= '<tr><td>'.$e($l['name']).'</td><td class="r">'.$l['qty'].' '.$e($l['unit']).'</td><td class="r">'.$m($l['pack_price']).'</td><td class="r">'.$e($l['vat_rate']).'%</td><td class="r">'.$m($l['vat']).'</td><td class="r">'.$m($l['total']).'</td></tr>';
        }
        $vat = '';
        foreach ($d['vat_by_rate'] as $rate => $x) {
            $vat .= '<tr><td>VAT '.$e((string) (float) $rate).'% on '.$m($x['net']).'</td><td class="r">'.$m($x['vat']).'</td></tr>';
        }
        $seller = $d['seller'];
        $addr = $d['address'] ? $e(implode(', ', $d['address'])) : 'Store pickup';

        return '<html><head><meta charset="utf-8"><style>
            body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; color: #111; }
            h1 { font-size: 17px; margin: 0 0 2px; } .t { font-size: 14px; font-weight: bold; text-align: right; }
            table { width: 100%; border-collapse: collapse; } th { background: #eee; font-size: 9px; text-align: left; }
            th, td { border-bottom: 1px solid #ccc; padding: 4px 5px; vertical-align: top; } .r { text-align: right; }
            .b td { font-weight: bold; background: #f6f6f6; } .m { color: #555; font-size: 9px; } .box { margin: 8px 0; }
        </style></head><body>
            <table><tr><td style="border:0"><h1>'.$e($seller['name']).'</h1>
                <div class="m">'.$e($seller['address']).($seller['phone'] ? ' &middot; Phone '.$e($seller['phone']) : '').'</div>
                <div class="m">'.($seller['bin'] ? 'BIN '.$e($seller['bin']) : '').($seller['licence'] ? ' &middot; Drug licence '.$e($seller['licence']) : '').'</div></td>
                <td style="border:0" class="t">'.$e($d['title']).'<div class="m" style="font-weight:normal">Order '.$e($d['order_no']).'<br>'.$e($d['date']).' (Asia/Dhaka)</div></td></tr></table>
            <div class="box"><b>Customer:</b> '.$e((string) $d['customer']['name']).' '.$e((string) $d['customer']['phone']).'<br><b>Deliver to:</b> '.$addr
            .($d['zone'] ? '<br><b>Delivery zone:</b> '.$e($d['zone']['name']).($d['zone']['eta'] ? ' ('.$e($d['zone']['eta']).')' : '') : '').'</div>
            <table><thead><tr><th>Item</th><th class="r">Qty</th><th class="r">Price per pack</th><th class="r">VAT %</th><th class="r">VAT</th><th class="r">Total</th></tr></thead><tbody>'.$rows.'</tbody></table>
            <table style="width:55%;margin-left:45%;margin-top:8px">
                <tr><td>Goods (excl. VAT)</td><td class="r">'.$m($d['goods_net']).'</td></tr>'.$vat.'
                <tr><td>Goods total'.($d['prices_include_vat'] ? ' (prices include VAT)' : ' (VAT added to the prices)').'</td><td class="r">'.$m($d['goods_total']).'</td></tr>
                <tr><td>Delivery charge <span class="m">(separate line, not part of the goods VAT)</span></td><td class="r">'.$m($d['delivery_charge']).'</td></tr>
                <tr class="b"><td>TOTAL (BDT)</td><td class="r">'.$m($d['total']).'</td></tr>
            </table>
            <p class="m">Payment: '.$e(strtoupper($d['payment']['method'])).' &middot; '.$e(str_replace('_', ' ', $d['payment']['status'])).($d['payment']['reference'] ? ' ('.$e($d['payment']['reference']).')' : '')
            .($d['cash_to_collect'] > 0 ? '<br><b>Cash to collect on delivery: BDT '.$m($d['cash_to_collect']).'</b>' : '').'</p>
            <p class="m">All amounts are in BDT.</p>
        </body></html>';
    }

    /** The PDF as a binary string. */
    public function pdf(Order $order): string
    {
        $options = new Options;
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($this->html($order));
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }
}
