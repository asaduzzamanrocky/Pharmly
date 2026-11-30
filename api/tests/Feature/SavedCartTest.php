<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\StockMovement;
use App\Models\StoreCartItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

/** The saved cart of signed-in customers: sync and merge, their own only, shop rules applied on read, nothing reserved. */
class SavedCartTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    private function items(array ...$rows): array
    {
        return ['items' => array_map(fn ($r) => ['medicine_id' => $r[0], 'sale_unit' => $r[1], 'quantity' => $r[2]], $rows)];
    }

    public function test_only_a_signed_in_customer_has_a_cart_and_only_their_own(): void
    {
        $this->getJson('/api/store/me/cart')->assertUnauthorized();
        $this->putJson('/api/store/me/cart', ['items' => []])->assertUnauthorized();
        $this->asStaff($this->staff('Admin'))->getJson('/api/store/me/cart')->assertForbidden();     // staff are not customers

        $napa = $this->medicine('Napa');
        $this->batch($napa, 500);
        [$a] = $this->registerCustomer('01712345678', 'A');
        [$b] = $this->registerCustomer('01812345678', 'B');
        $this->as($a)->putJson('/api/store/me/cart', $this->items([$napa->id, 'strip', 2]))->assertOk()->assertJsonPath('lines.0.quantity', 2);
        $this->as($b)->getJson('/api/store/me/cart')->assertOk()->assertExactJson(['lines' => []]);
        $this->as($b)->deleteJson('/api/store/me/cart')->assertOk();
        $this->as($a)->getJson('/api/store/me/cart')->assertJsonPath('lines.0.medicine_id', $napa->id);
        $this->as($a)->deleteJson('/api/store/me/cart')->assertExactJson(['lines' => []]);
    }

    public function test_the_lines_come_back_with_todays_price_and_stock_limit_and_nothing_is_reserved(): void
    {
        $napa = $this->medicine('Napa', ['selling_price' => '2.00']);
        $this->batch($napa, 45);                       // 4 whole strips of 10
        [$t] = $this->registerCustomer();
        $stock = Batch::sum('qty_available');
        $moves = StockMovement::count();

        $line = $this->as($t)->putJson('/api/store/me/cart', $this->items([$napa->id, 'strip', 9]))->assertOk()->json('lines.0');
        $this->assertSame([9, '20.00', 4, true], [$line['quantity'], $line['price'], $line['max_qty'], $line['available']]);
        $napa->update(['selling_price' => '2.50']);
        $this->assertSame('25.00', $this->as($t)->getJson('/api/store/me/cart')->json('lines.0.price'), 'the price is worked out when read, never stored');
        $this->assertSame([$stock, $moves], [Batch::sum('qty_available'), StockMovement::count()]);
    }

    public function test_shop_rules_apply_when_it_is_read(): void
    {
        $out = $this->medicine('Out');
        $offline = $this->medicine('Offline');
        $this->batch($offline, 50);
        $rx = $this->medicine('Rx', ['requires_prescription' => true]);
        $this->batch($rx, 50);
        $controlled = $this->medicine('Ctl');
        $this->batch($controlled, 50);
        $noBox = $this->medicine('NoStrip', ['units_per_strip' => 1, 'strips_per_box' => 1]);
        [$t] = $this->registerCustomer();

        $ids = collect($this->as($t)->putJson('/api/store/me/cart', $this->items([$out->id, 'unit', 1], [$offline->id, 'unit', 1], [$rx->id, 'unit', 1], [$controlled->id, 'unit', 1], [$noBox->id, 'box', 1], [999999, 'unit', 1]))->assertOk()->json('lines'));
        $this->assertSame([$out->id, $offline->id, $rx->id, $controlled->id], $ids->pluck('medicine_id')->all(), 'a pack that is not sold and an unknown medicine are not kept');

        $offline->update(['is_online' => false]);
        $controlled->update(['is_controlled' => true]);
        $lines = collect($this->as($t)->getJson('/api/store/me/cart')->json('lines'))->keyBy('medicine_id');
        $this->assertFalse($lines[$out->id]['available']);
        $this->assertFalse($lines[$offline->id]['available']);
        $this->assertFalse($lines[$rx->id]['available'], 'online prescriptions are off by default');
        $this->assertArrayNotHasKey($controlled->id, $lines->all(), 'a medicine that became controlled leaves the cart');
        $this->assertSame(0, StoreCartItem::where('medicine_id', $controlled->id)->count());

        $this->setting('online_rx_enabled', '1');
        $this->assertTrue(collect($this->as($t)->getJson('/api/store/me/cart')->json('lines'))->firstWhere('medicine_id', $rx->id)['available']);
        $this->as($t)->putJson('/api/store/me/cart', $this->items([$controlled->id, 'unit', 1]))->assertOk()->assertExactJson(['lines' => []]);
    }

    public function test_signing_in_merges_the_browser_cart_without_doubling_and_old_lines_are_forgotten(): void
    {
        $a = $this->medicine('Alpha');
        $b = $this->medicine('Beta');
        $this->batch($a, 500);
        $this->batch($b, 500);
        [$t] = $this->registerCustomer();
        $this->as($t)->putJson('/api/store/me/cart', $this->items([$a->id, 'unit', 5]));

        $merged = $this->as($t)->postJson('/api/store/me/cart/merge', $this->items([$a->id, 'unit', 3], [$b->id, 'strip', 1]))->assertOk()->json('lines');
        $this->assertSame([[$a->id, 5], [$b->id, 1]], array_map(fn ($l) => [$l['medicine_id'], $l['quantity']], $merged));
        $again = $this->as($t)->postJson('/api/store/me/cart/merge', $this->items([$a->id, 'unit', 7], [$b->id, 'strip', 1]))->json('lines');
        $this->assertSame([7, 1], array_column($again, 'quantity'));

        $this->travel(91)->days();
        $this->as($t)->getJson('/api/store/me/cart')->assertExactJson(['lines' => []]);
        $this->assertSame(0, StoreCartItem::count());
    }

    public function test_bad_input_is_refused(): void
    {
        [$t] = $this->registerCustomer();
        $this->as($t)->putJson('/api/store/me/cart', [])->assertUnprocessable();
        $this->as($t)->putJson('/api/store/me/cart', ['items' => [['medicine_id' => 1, 'sale_unit' => 'pallet', 'quantity' => 1]]])->assertUnprocessable();
        $this->as($t)->putJson('/api/store/me/cart', ['items' => [['medicine_id' => 1, 'sale_unit' => 'unit', 'quantity' => 0]]])->assertUnprocessable();
        $this->as($t)->putJson('/api/store/me/cart', ['items' => array_fill(0, 51, ['medicine_id' => 1, 'sale_unit' => 'unit', 'quantity' => 1])])->assertUnprocessable();
    }
}
