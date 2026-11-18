<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Medicine;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

/** Purchase orders, goods received, supplier returns, supplier dues and payments. */
class PurchasingTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    private Supplier $supplier;

    private Medicine $med;

    protected function setUp(): void
    {
        parent::setUp();
        $this->supplier = Supplier::create(['name' => 'Square Distributors', 'phone' => '01700000000']);
        $this->med = $this->medicine('Napafix', ['units_per_strip' => 10, 'strips_per_box' => 10]);
    }

    private function as(string $role): User
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        $u = User::factory()->create();
        $u->assignRole($role);
        $this->actingAs($u);

        return $u;
    }

    private function expiry(int $days = 365): string
    {
        return Carbon::parse(Batch::today())->addDays($days)->toDateString();
    }

    private function po(?array $items = null, array $extra = [])
    {
        return $this->postJson('/api/purchase-orders', array_merge([
            'supplier_id' => $this->supplier->id,
            'order_date' => Batch::today(),
            'items' => $items ?? [['medicine_id' => $this->med->id, 'purchase_unit' => 'box', 'quantity' => 2, 'pack_cost' => '80.00']],
        ], $extra));
    }

    private function grn(array $items, array $extra = [])
    {
        return $this->postJson('/api/goods-receipts', array_merge([
            'supplier_id' => $this->supplier->id,
            'received_date' => Batch::today(),
            'items' => $items,
        ], $extra));
    }

    private function line(string $batchNo, int $qty = 1, string $unit = 'box', string $cost = '80.00', array $extra = []): array
    {
        return array_merge([
            'medicine_id' => $this->med->id, 'batch_no' => $batchNo, 'expiry_date' => $this->expiry(),
            'purchase_unit' => $unit, 'quantity' => $qty, 'pack_cost' => $cost,
        ], $extra);
    }

    // ---- purchase orders ----

    public function test_po_lines_are_converted_to_the_smallest_unit_and_cost_per_unit(): void
    {
        $this->as('Manager');
        $r = $this->po()->assertCreated();
        $r->assertJsonPath('status', 'draft')->assertJsonPath('total', '160.00')
            ->assertJsonPath('items.0.base_qty', 200)->assertJsonPath('items.0.unit_cost', '0.8000');
    }

    public function test_po_rejects_a_strip_on_a_medicine_without_strips_and_duplicate_lines(): void
    {
        $this->as('Manager');
        $loose = $this->medicine('Syrupix', ['dosage_form' => 'Syrup', 'units_per_strip' => 1, 'strips_per_box' => 1]);
        $this->po([['medicine_id' => $loose->id, 'purchase_unit' => 'strip', 'quantity' => 1, 'pack_cost' => '5']])->assertUnprocessable();
        $line = ['medicine_id' => $this->med->id, 'purchase_unit' => 'box', 'quantity' => 1, 'pack_cost' => '5'];
        $this->po([$line, $line])->assertUnprocessable();
    }

    public function test_only_a_draft_can_be_edited_and_the_lifecycle_is_enforced(): void
    {
        $this->as('Manager');
        $id = $this->po()->json('id');
        $this->putJson("/api/purchase-orders/$id", ['supplier_id' => $this->supplier->id, 'order_date' => Batch::today(), 'items' => [['medicine_id' => $this->med->id, 'purchase_unit' => 'box', 'quantity' => 3, 'pack_cost' => '80']]])
            ->assertOk()->assertJsonPath('total', '240.00');
        $this->postJson("/api/purchase-orders/$id/send")->assertOk()->assertJsonPath('status', 'sent');
        $this->putJson("/api/purchase-orders/$id", ['supplier_id' => $this->supplier->id, 'order_date' => Batch::today(), 'items' => [['medicine_id' => $this->med->id, 'purchase_unit' => 'box', 'quantity' => 1, 'pack_cost' => '80']]])->assertUnprocessable();
        $this->postJson("/api/purchase-orders/$id/cancel")->assertOk()->assertJsonPath('status', 'cancelled');
        $this->postJson("/api/purchase-orders/$id/send")->assertUnprocessable();
        $this->assertSame(0, Batch::count(), 'a purchase order never creates stock');
    }

    public function test_po_permissions(): void
    {
        $this->getJson('/api/purchase-orders')->assertUnauthorized();
        $this->as('Manager');
        $id = $this->po()->json('id');
        foreach (['Cashier', 'Delivery'] as $role) {
            $this->as($role);
            $this->getJson('/api/purchase-orders')->assertForbidden();
        }
        $this->as('Pharmacist');
        $this->getJson('/api/purchase-orders')->assertOk();
        $this->getJson("/api/purchase-orders/$id")->assertOk();
        $this->po()->assertForbidden();
        $this->postJson("/api/purchase-orders/$id/send")->assertForbidden();
    }

    // ---- goods received ----

    public function test_receiving_creates_batches_movements_and_an_exact_total(): void
    {
        $user = $this->as('Manager');
        $r = $this->grn([$this->line('GR-1', 2, 'box', '80.00'), $this->line('GR-2', 5, 'strip', '9.5')])->assertCreated();
        $r->assertJsonPath('total', '207.50');
        $this->assertMatchesRegularExpression('/^GRN-/', $r->json('grn_no'));
        $this->assertSame(200, (int) Batch::where('batch_no', 'GR-1')->value('qty_available'));
        $this->assertSame(50, (int) Batch::where('batch_no', 'GR-2')->value('qty_available'));
        $this->assertEqualsWithDelta(0.95, (float) Batch::where('batch_no', 'GR-2')->value('purchase_price'), 0.00001);
        $this->assertSame(2, StockMovement::where('type', StockMovement::PURCHASE)->where('user_id', $user->id)->count());
    }

    public function test_receiving_against_a_po_tracks_partial_and_full_receipt(): void
    {
        $this->as('Manager');
        $po = $this->po()->json();
        $this->postJson("/api/purchase-orders/{$po['id']}/send")->assertOk();
        $itemId = $po['items'][0]['id'];

        $this->grn([$this->line('P-1', 1, 'box', '80.00', ['purchase_order_item_id' => $itemId])], ['purchase_order_id' => $po['id']])->assertCreated();
        $this->getJson("/api/purchase-orders/{$po['id']}")->assertJsonPath('status', 'partially_received')->assertJsonPath('items.0.received_base_qty', 100);

        $this->grn([$this->line('P-2', 2, 'box', '80.00', ['purchase_order_item_id' => $itemId])], ['purchase_order_id' => $po['id']])->assertUnprocessable();   // over-receiving
        $this->grn([$this->line('P-3', 1, 'box', '80.00', ['purchase_order_item_id' => $itemId])], ['purchase_order_id' => $po['id']])->assertCreated();
        $this->getJson("/api/purchase-orders/{$po['id']}")->assertJsonPath('status', 'received');
        $this->grn([$this->line('P-4', 1, 'box', '80.00', ['purchase_order_item_id' => $itemId])], ['purchase_order_id' => $po['id']])->assertUnprocessable();   // already received
    }

    public function test_a_draft_po_and_the_wrong_supplier_are_refused(): void
    {
        $this->as('Manager');
        $po = $this->po()->json();
        $this->grn([$this->line('D-1', 1, 'box', '80', ['purchase_order_item_id' => $po['items'][0]['id']])], ['purchase_order_id' => $po['id']])->assertUnprocessable();
        $this->postJson("/api/purchase-orders/{$po['id']}/send")->assertOk();
        $other = Supplier::create(['name' => 'Other Ltd']);
        $this->grn([$this->line('D-2', 1, 'box', '80', ['purchase_order_item_id' => $po['items'][0]['id']])], ['purchase_order_id' => $po['id'], 'supplier_id' => $other->id])->assertUnprocessable();
        $this->assertSame(0, Batch::count());
    }

    public function test_expired_or_today_expiry_and_duplicate_batch_numbers_are_refused_with_nothing_saved(): void
    {
        $this->as('Manager');
        $this->grn([$this->line('E-1', 1, 'box', '80', ['expiry_date' => Batch::today()])])->assertUnprocessable();
        $this->grn([$this->line('E-2', 1, 'box', '80', ['expiry_date' => Carbon::parse(Batch::today())->subDay()->toDateString()])])->assertUnprocessable();
        $this->grn([$this->line('E-3'), $this->line('E-3')])->assertUnprocessable();   // same batch twice in one request
        $this->assertSame(0, Batch::count());

        $this->grn([$this->line('E-4')])->assertCreated();
        $this->grn([$this->line('E-5'), $this->line('E-4')])->assertUnprocessable();   // already exists: the whole receipt rolls back
        $this->assertSame(1, Batch::count());
    }

    public function test_goods_receipt_permissions(): void
    {
        $this->as('Cashier');
        $this->getJson('/api/goods-receipts')->assertForbidden();
        $this->as('Pharmacist');
        $this->getJson('/api/goods-receipts')->assertOk();
        $this->grn([$this->line('X-1')])->assertForbidden();
    }

    // ---- supplier returns ----

    private function delivered(string $no = 'R-1', int $qty = 2): Batch
    {
        $this->as('Manager');
        $this->grn([$this->line($no, $qty, 'box', '80.00')])->assertCreated();

        return Batch::where('batch_no', $no)->firstOrFail();
    }

    public function test_supplier_return_reduces_stock_and_credits_the_cost(): void
    {
        $batch = $this->delivered();   // 200 units at 0.80
        $this->postJson('/api/supplier-returns', ['supplier_id' => $this->supplier->id, 'batch_id' => $batch->id, 'purchase_unit' => 'strip', 'quantity' => 5, 'reason' => 'Damaged'])
            ->assertCreated();
        $this->assertSame(150, (int) $batch->fresh()->qty_available);
        $this->assertDatabaseHas('stock_movements', ['batch_id' => $batch->id, 'type' => 'supplier_return', 'quantity' => -50]);
        $this->getJson("/api/supplier-dues/{$this->supplier->id}")->assertOk()->assertJsonPath('balance', '120.00');   // 160 - 40 credit
    }

    public function test_supplier_return_edge_cases(): void
    {
        $batch = $this->delivered();
        $base = ['supplier_id' => $this->supplier->id, 'batch_id' => $batch->id, 'purchase_unit' => 'box', 'quantity' => 3, 'reason' => 'Damaged'];
        $this->postJson('/api/supplier-returns', $base)->assertUnprocessable();   // more than is left
        $this->postJson('/api/supplier-returns', array_merge($base, ['quantity' => 1, 'reason' => '']))->assertUnprocessable();
        $other = Supplier::create(['name' => 'Other Ltd']);
        $this->postJson('/api/supplier-returns', array_merge($base, ['quantity' => 1, 'supplier_id' => $other->id]))->assertUnprocessable();
        $this->assertSame(200, (int) $batch->fresh()->qty_available);

        $this->postJson('/api/supplier-returns', array_merge($base, ['quantity' => 1, 'credit_amount' => '50.00']))->assertCreated();
        $this->getJson("/api/supplier-dues/{$this->supplier->id}")->assertJsonPath('balance', '110.00');   // typed credit wins
    }

    public function test_supplier_return_permissions(): void
    {
        $batch = $this->delivered();
        $this->as('Pharmacist');
        $this->getJson('/api/supplier-returns')->assertOk();
        $this->postJson('/api/supplier-returns', ['supplier_id' => $this->supplier->id, 'batch_id' => $batch->id, 'purchase_unit' => 'unit', 'quantity' => 1, 'reason' => 'abc'])->assertForbidden();
        $this->as('Cashier');
        $this->getJson('/api/supplier-returns')->assertForbidden();
    }

    // ---- supplier dues and payments ----

    public function test_balance_is_receipts_minus_credits_minus_payments_and_cannot_be_overpaid(): void
    {
        $this->delivered('D-1', 2);   // owes 160
        $this->grn([$this->line('D-2', 1, 'box', '75.50')])->assertCreated();   // owes 235.50
        $pay = fn ($amount, $extra = []) => $this->postJson('/api/supplier-payments', array_merge(['supplier_id' => $this->supplier->id, 'amount' => $amount, 'method' => 'cash', 'paid_date' => Batch::today()], $extra));

        $pay('100.00')->assertCreated()->assertJsonPath('balance', '135.50');
        $pay('135.51')->assertUnprocessable();
        $pay('35.50', ['method' => 'bank'])->assertUnprocessable();   // reference needed
        $pay('35.50', ['method' => 'bank', 'reference' => 'CHQ-1'])->assertCreated();
        $pay('100.00')->assertCreated()->assertJsonPath('balance', '0.00');
        $pay('1.00')->assertUnprocessable();
        $pay('1.00', ['paid_date' => Carbon::parse(Batch::today())->addDay()->toDateString()])->assertUnprocessable();
        $this->getJson('/api/supplier-dues')->assertOk();
    }

    public function test_supplier_dues_permissions(): void
    {
        $this->delivered();
        $this->as('Pharmacist');
        $this->getJson('/api/supplier-dues')->assertOk();
        $this->postJson('/api/supplier-payments', ['supplier_id' => $this->supplier->id, 'amount' => '1', 'method' => 'cash', 'paid_date' => Batch::today()])->assertForbidden();
        $this->as('Delivery');
        $this->getJson('/api/supplier-dues')->assertForbidden();
    }
}
