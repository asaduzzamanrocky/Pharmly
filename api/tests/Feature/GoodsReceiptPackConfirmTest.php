<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\GoodsReceipt;
use App\Models\Medicine;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

/** Goods receipt: a medicine an import marked for pack-size review is confirmed or corrected before its batch is saved. */
class GoodsReceiptPackConfirmTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->supplier = Supplier::create(['name' => 'Acme Distributors', 'is_active' => true]);
    }

    private function flagged(string $name = 'Big100', int $units = 100, int $strips = 1, string $kind = 'maybe_box'): Medicine
    {
        $m = $this->medicine($name, ['units_per_strip' => $units, 'strips_per_box' => $strips]);
        DB::table('medicines')->where('id', $m->id)->update(['pack_review' => $kind]);

        return $m->fresh();
    }

    private function line(Medicine $m, array $extra = []): array
    {
        return array_merge([
            'medicine_id' => $m->id, 'batch_no' => 'B-'.uniqid(), 'expiry_date' => now()->addYear()->toDateString(),
            'purchase_unit' => 'unit', 'quantity' => 100, 'pack_cost' => 1,
        ], $extra);
    }

    private function receive(array $lines)
    {
        return $this->manager()->postJson('/api/goods-receipts', ['supplier_id' => $this->supplier->id, 'received_date' => now()->toDateString(), 'items' => $lines]);
    }

    private function manager()
    {
        return $this->asStaff($this->staff('Manager'));
    }

    // ---- the question ----

    public function test_pack_check_lists_only_marked_medicines_with_their_current_sizes_and_the_question(): void
    {
        $a = $this->flagged('Big100');
        $b = $this->flagged('Gappy', 1, 1, 'pack_gap');
        $plain = $this->medicine('Plain');

        $res = $this->manager()->postJson('/api/goods-receipts/pack-check', ['medicine_ids' => [$a->id, $b->id, $plain->id]])->assertOk();
        $rows = collect($res->json('needs_confirmation'))->keyBy('medicine_id');

        $this->assertCount(2, $rows);
        $this->assertFalse($rows->has($plain->id));
        $this->assertSame([100, 1, 'maybe_box'], [$rows[$a->id]['units_per_strip'], $rows[$a->id]['strips_per_box'], $rows[$a->id]['review']]);
        $this->assertSame('pack_gap', $rows[$b->id]['review']);
        $this->assertStringContainsString('How many tablets (units) in a strip? How many strips in a box?', $rows[$a->id]['question']);
        $this->assertFalse($rows[$a->id]['has_stock_movements']);

        $this->asStaff($this->staff('Cashier'))->postJson('/api/goods-receipts/pack-check', ['medicine_ids' => [$a->id]])->assertForbidden();
        $this->asStaff($this->staff('Pharmacist'))->postJson('/api/goods-receipts/pack-check', ['medicine_ids' => [$a->id]])->assertForbidden();
    }

    // ---- cancel: no answer, nothing saved ----

    public function test_without_a_confirmation_the_receipt_is_refused_and_nothing_is_saved(): void
    {
        $m = $this->flagged();

        $this->manager()->postJson('/api/goods-receipts', ['supplier_id' => $this->supplier->id, 'received_date' => now()->toDateString(), 'items' => [$this->line($m)]])
            ->assertUnprocessable()->assertJsonValidationErrors('items.0.pack_confirm');

        $this->assertSame(0, GoodsReceipt::count());
        $this->assertSame(0, Batch::withoutGlobalScopes()->count());
        $this->assertSame(0, DB::table('stock_movements')->count());
        $this->assertSame('maybe_box', DB::table('medicines')->where('id', $m->id)->value('pack_review'));   // still marked: the receiver cancelled
        $this->assertSame(0, AuditLog::where('action', 'like', 'medicine.pack%')->count());
    }

    // ---- confirm unchanged ----

    public function test_confirming_the_current_sizes_saves_the_batch_clears_the_marker_and_is_audited_without_a_change(): void
    {
        $m = $this->flagged();
        $admin = $this->staff('Admin');

        $this->asStaff($admin)->postJson('/api/goods-receipts', ['supplier_id' => $this->supplier->id, 'received_date' => now()->toDateString(),
            'items' => [$this->line($m, ['pack_confirm' => ['units_per_strip' => 100, 'strips_per_box' => 1]])]])->assertCreated();

        $fresh = DB::table('medicines')->where('id', $m->id)->first();
        $this->assertNull($fresh->pack_review);
        $this->assertNotNull($fresh->pack_reviewed_at);
        $this->assertSame([100, 1], [(int) $fresh->units_per_strip, (int) $fresh->strips_per_box]);
        $this->assertSame(100, (int) DB::table('batches')->where('medicine_id', $m->id)->sum('qty_available'));
        $this->assertSame(0, AuditLog::where('action', 'medicine.pack_changed')->count());
        $log = AuditLog::where('action', 'medicine.pack_confirmed')->firstOrFail();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame('goods receipt', $log->meta['via']);

        // confirmed once: the next receipt of the same medicine is never blocked or asked again
        $this->manager()->postJson('/api/goods-receipts/pack-check', ['medicine_ids' => [$m->id]])->assertOk()->assertJsonCount(0, 'needs_confirmation');
        $this->receive([$this->line($m)])->assertCreated();
    }

    // ---- correct ----

    public function test_correcting_the_sizes_uses_the_audited_path_and_the_line_uses_the_corrected_pack(): void
    {
        $m = $this->flagged('Big100', 100, 1);                                // read as one strip of 100: a "box" of it would be 100 units
        $admin = $this->staff('Admin');

        // the receiver says: 10 per strip, 5 strips per box (a box is 50). Two boxes = 100 units.
        $this->asStaff($admin)->postJson('/api/goods-receipts', ['supplier_id' => $this->supplier->id, 'received_date' => now()->toDateString(),
            'items' => [$this->line($m, ['purchase_unit' => 'box', 'quantity' => 2, 'pack_confirm' => ['units_per_strip' => 10, 'strips_per_box' => 5]])]])->assertCreated();

        $fresh = DB::table('medicines')->where('id', $m->id)->first();
        $this->assertSame([10, 5], [(int) $fresh->units_per_strip, (int) $fresh->strips_per_box]);
        $this->assertNull($fresh->pack_review);
        $this->assertSame(100, (int) DB::table('batches')->where('medicine_id', $m->id)->sum('qty_available'));   // 2 boxes x 50

        $log = AuditLog::where('action', 'medicine.pack_changed')->firstOrFail();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame(['old' => 100, 'new' => 10], $log->meta['changes']['units_per_strip']);
        $this->assertSame(['old' => 1, 'new' => 5], $log->meta['changes']['strips_per_box']);
        $this->assertSame('goods receipt', $log->meta['via']);
        $this->assertFalse($log->meta['had_stock_movements']);
    }

    public function test_bad_answers_are_refused(): void
    {
        $m = $this->flagged();
        foreach ([[0, 1], [10, 0], [100001, 1], ['x', 1]] as [$u, $s]) {
            $this->manager()->postJson('/api/goods-receipts', ['supplier_id' => $this->supplier->id, 'received_date' => now()->toDateString(),
                'items' => [$this->line($m, ['pack_confirm' => ['units_per_strip' => $u, 'strips_per_box' => $s]])]])->assertUnprocessable();
        }
        $this->assertSame(0, GoodsReceipt::count());
        $this->assertSame('maybe_box', DB::table('medicines')->where('id', $m->id)->value('pack_review'));
    }

    // ---- a medicine that already has stock ----

    public function test_a_medicine_with_existing_stock_shows_the_warning_and_needs_an_explicit_confirmation_to_change(): void
    {
        $m = $this->flagged('Big100', 100, 1);
        $this->batch($m, 540);                                                // existing stock and a stock movement
        $m = $m->fresh();

        $q = $this->manager()->postJson('/api/goods-receipts/pack-check', ['medicine_ids' => [$m->id]])->assertOk()->json('needs_confirmation.0');
        $this->assertTrue($q['has_stock_movements']);
        $this->assertSame(540, $q['stock_in_smallest_unit']);
        $this->assertSame('5 strips, 40 units', $q['stock_display_now']);

        $payload = fn (array $confirm) => ['supplier_id' => $this->supplier->id, 'received_date' => now()->toDateString(), 'items' => [$this->line($m, ['pack_confirm' => $confirm])]];

        // changing it without the explicit confirmation is refused, with the recalculated display in the message
        $res = $this->manager()->postJson('/api/goods-receipts', $payload(['units_per_strip' => 10, 'strips_per_box' => 10]))->assertUnprocessable();
        $msg = $res->json('errors')['items.0.pack_confirm'][0];
        $this->assertStringContainsString('already has stock movements', $msg);
        $this->assertStringContainsString('5 boxes, 4 strips', $msg);
        $this->assertStringContainsString('5 strips, 40 units', $msg);
        $this->assertSame(100, (int) DB::table('medicines')->where('id', $m->id)->value('units_per_strip'));
        $this->assertSame(0, GoodsReceipt::count());

        // with it, the sizes change and the stock quantity does not
        $this->manager()->postJson('/api/goods-receipts', $payload(['units_per_strip' => 10, 'strips_per_box' => 10, 'confirm_stock_change' => true]))->assertCreated();
        $this->assertSame(10, (int) DB::table('medicines')->where('id', $m->id)->value('units_per_strip'));
        $this->assertSame(540 + 100, (int) DB::table('batches')->where('medicine_id', $m->id)->sum('qty_available'));
        $log = AuditLog::where('action', 'medicine.pack_changed')->firstOrFail();
        $this->assertTrue($log->meta['had_stock_movements']);
        $this->assertSame(540, $log->meta['stock_in_smallest_unit']);
        $this->assertSame('5 strips, 40 units', $log->meta['stock_display_before']);
        $this->assertSame('5 boxes, 4 strips', $log->meta['stock_display_after']);
    }

    public function test_confirming_unchanged_sizes_of_a_medicine_with_stock_needs_no_extra_confirmation(): void
    {
        $m = $this->flagged();
        $this->batch($m, 300);

        $this->receive([$this->line($m->fresh(), ['pack_confirm' => ['units_per_strip' => 100, 'strips_per_box' => 1]])])->assertCreated();
        $this->assertNull(DB::table('medicines')->where('id', $m->id)->value('pack_review'));
        $this->assertSame(0, AuditLog::where('action', 'medicine.pack_changed')->count());
    }

    // ---- all or nothing ----

    public function test_the_pack_change_is_rolled_back_when_another_line_of_the_receipt_fails(): void
    {
        $a = $this->flagged('Big100');
        $b = $this->medicine('Other');
        $this->batch($b, 10);
        $dup = Batch::withoutGlobalScopes()->where('medicine_id', $b->id)->value('batch_no');

        $this->receive([
            $this->line($a, ['pack_confirm' => ['units_per_strip' => 10, 'strips_per_box' => 10]]),
            $this->line($b, ['batch_no' => $dup]),                                // fails: this batch number already exists
        ])->assertUnprocessable();

        $row = DB::table('medicines')->where('id', $a->id)->first();
        $this->assertSame([100, 1, 'maybe_box'], [(int) $row->units_per_strip, (int) $row->strips_per_box, $row->pack_review]);
        $this->assertSame(0, AuditLog::where('action', 'medicine.pack_changed')->count());
        $this->assertSame(0, GoodsReceipt::count());
    }

    public function test_medicines_that_are_not_marked_need_no_answer_and_the_same_medicine_twice_asks_once(): void
    {
        $plain = $this->medicine('Plain');
        $this->receive([$this->line($plain)])->assertCreated();

        $m = $this->flagged('Big100');
        $this->receive([
            $this->line($m, ['pack_confirm' => ['units_per_strip' => 100, 'strips_per_box' => 1]]),
            $this->line($m),                                                      // a second batch in the same receipt
        ])->assertCreated();
        $this->assertSame(2, Batch::withoutGlobalScopes()->where('medicine_id', $m->id)->count());
    }

    public function test_only_a_manager_or_admin_can_use_it_and_the_old_payload_without_confirmation_still_works_for_unmarked_medicines(): void
    {
        $m = $this->flagged();
        foreach (['Cashier', 'Pharmacist', 'Delivery'] as $role) {
            $this->asStaff($this->staff($role))->postJson('/api/goods-receipts', ['supplier_id' => $this->supplier->id, 'received_date' => now()->toDateString(),
                'items' => [$this->line($m, ['pack_confirm' => ['units_per_strip' => 100, 'strips_per_box' => 1]])]])->assertForbidden();
        }
        $this->assertSame('maybe_box', DB::table('medicines')->where('id', $m->id)->value('pack_review'));
    }
}
