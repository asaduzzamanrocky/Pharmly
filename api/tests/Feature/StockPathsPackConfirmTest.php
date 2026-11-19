<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Medicine;
use App\Models\Order;
use App\Services\PackReview;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

/** Receive Stock (POST /batches) and positive adjustments ask the pack-size question like goods receipt; exempt paths keep working. */
class StockPathsPackConfirmTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    private function flagged(string $name = 'Big100', int $units = 100, int $strips = 1): Medicine
    {
        $m = $this->medicine($name, ['units_per_strip' => $units, 'strips_per_box' => $strips]);
        DB::table('medicines')->where('id', $m->id)->update(['pack_review' => 'maybe_box']);

        return $m->fresh();
    }

    private function body(Medicine $m, array $extra = []): array
    {
        return array_merge(['medicine_id' => $m->id, 'batch_no' => 'RS-'.uniqid(), 'expiry_date' => now()->addYear()->toDateString(), 'purchase_price' => 2, 'qty' => 100], $extra);
    }

    private function pharmacist()
    {
        return $this->asStaff($this->staff('Pharmacist'));
    }

    private function marker(Medicine $m): ?string
    {
        return DB::table('medicines')->where('id', $m->id)->value('pack_review');
    }

    // ---- Receive Stock: POST /batches ----

    public function test_receive_stock_refuses_a_marked_medicine_without_an_answer_and_saves_nothing(): void
    {
        $m = $this->flagged();

        $this->pharmacist()->postJson('/api/batches', $this->body($m))->assertUnprocessable()->assertJsonValidationErrors('pack_confirm');

        $this->assertSame(0, Batch::withoutGlobalScopes()->count());
        $this->assertSame(0, DB::table('stock_movements')->count());
        $this->assertSame('maybe_box', $this->marker($m));
    }

    public function test_receive_stock_confirm_unchanged_saves_the_batch_clears_the_marker_and_is_audited(): void
    {
        $m = $this->flagged();
        $pharmacist = $this->staff('Pharmacist');

        $this->asStaff($pharmacist)->postJson('/api/batches', $this->body($m, ['pack_confirm' => ['units_per_strip' => 100, 'strips_per_box' => 1]]))->assertCreated();

        $this->assertNull($this->marker($m));
        $this->assertSame(100, (int) DB::table('batches')->where('medicine_id', $m->id)->sum('qty_available'));
        $this->assertSame(0, AuditLog::where('action', 'medicine.pack_changed')->count());
        $log = AuditLog::where('action', 'medicine.pack_confirmed')->firstOrFail();
        $this->assertSame($pharmacist->id, $log->user_id);
        $this->assertSame('receive stock', $log->meta['via']);

        $this->pharmacist()->postJson('/api/batches', $this->body($m))->assertCreated();            // never asked again
    }

    public function test_receive_stock_correct_uses_the_shared_audited_method(): void
    {
        $m = $this->flagged();

        $this->pharmacist()->postJson('/api/batches', $this->body($m, ['pack_confirm' => ['units_per_strip' => 10, 'strips_per_box' => 10]]))->assertCreated();

        $row = DB::table('medicines')->where('id', $m->id)->first();
        $this->assertSame([10, 10, null], [(int) $row->units_per_strip, (int) $row->strips_per_box, $row->pack_review]);
        $log = AuditLog::where('action', 'medicine.pack_changed')->firstOrFail();
        $this->assertSame(['old' => 100, 'new' => 10], $log->meta['changes']['units_per_strip']);
        $this->assertSame('receive stock', $log->meta['via']);
    }

    public function test_receive_stock_for_a_medicine_with_stock_needs_the_explicit_confirmation_to_change(): void
    {
        $m = $this->flagged();
        $this->batch($m, 540);

        $res = $this->pharmacist()->postJson('/api/batches', $this->body($m, ['pack_confirm' => ['units_per_strip' => 10, 'strips_per_box' => 10]]))->assertUnprocessable();
        $this->assertStringContainsString('5 boxes, 4 strips', $res->json('errors')['pack_confirm'][0]);
        $this->assertSame(100, (int) DB::table('medicines')->where('id', $m->id)->value('units_per_strip'));

        $this->pharmacist()->postJson('/api/batches', $this->body($m, ['pack_confirm' => ['units_per_strip' => 10, 'strips_per_box' => 10, 'confirm_stock_change' => true]]))->assertCreated();
        $this->assertSame(640, (int) DB::table('batches')->where('medicine_id', $m->id)->sum('qty_available'));    // quantities never change by the pack answer
    }

    public function test_receive_stock_is_one_transaction_the_pack_change_is_undone_if_the_batch_cannot_be_saved(): void
    {
        $m = $this->flagged();
        $this->mock(StockService::class, fn ($mock) => $mock->shouldReceive('receive')->andThrow(new \RuntimeException('disk full')));

        $this->pharmacist()->postJson('/api/batches', $this->body($m, ['pack_confirm' => ['units_per_strip' => 10, 'strips_per_box' => 10]]))->assertStatus(500);

        $row = DB::table('medicines')->where('id', $m->id)->first();
        $this->assertSame([100, 1, 'maybe_box'], [(int) $row->units_per_strip, (int) $row->strips_per_box, $row->pack_review]);
        $this->assertSame(0, AuditLog::where('action', 'like', 'medicine.pack%')->count());
    }

    public function test_the_receive_stock_pack_check_and_its_roles(): void
    {
        $m = $this->flagged();
        $plain = $this->medicine('Plain');

        $rows = $this->pharmacist()->postJson('/api/batches/pack-check', ['medicine_ids' => [$m->id, $plain->id]])->assertOk()->json('needs_confirmation');
        $this->assertSame([$m->id], array_column($rows, 'medicine_id'));
        $this->assertSame([100, 1], [$rows[0]['units_per_strip'], $rows[0]['strips_per_box']]);
        $this->asStaff($this->staff('Cashier'))->postJson('/api/batches/pack-check', ['medicine_ids' => [$m->id]])->assertForbidden();
        $this->asStaff($this->staff('Cashier'))->postJson('/api/batches', $this->body($m, ['pack_confirm' => ['units_per_strip' => 100, 'strips_per_box' => 1]]))->assertForbidden();
        $this->assertSame('maybe_box', $this->marker($m));
    }

    public function test_an_unmarked_medicine_is_received_exactly_as_before(): void
    {
        $plain = $this->medicine('Plain');
        $this->pharmacist()->postJson('/api/batches', $this->body($plain))->assertCreated();
        $this->assertSame(0, AuditLog::where('action', 'like', 'medicine.pack%')->count());
    }

    // ---- positive stock adjustments ----

    public function test_an_increase_asks_the_question_and_uses_the_corrected_pack_a_decrease_never_asks(): void
    {
        $m = $this->flagged('Big100', 100, 1);
        $batch = $this->batch($m, 300);
        $admin = $this->staff('Admin');
        $payload = fn (array $e) => $e + ['batch_id' => $batch->id, 'direction' => 'increase', 'purchase_unit' => 'box', 'quantity' => 2, 'reason' => 'Stock found'];

        // a decrease is never asked about, even for a marked medicine
        $this->asStaff($admin)->postJson('/api/stock-adjustments', $payload(['direction' => 'decrease', 'purchase_unit' => 'unit', 'quantity' => 5]))->assertCreated();
        $this->assertSame('maybe_box', $this->marker($m));

        // an increase without an answer is refused and changes nothing
        $this->asStaff($admin)->postJson('/api/stock-adjustments', $payload([]))->assertUnprocessable()->assertJsonValidationErrors('pack_confirm');
        $this->assertSame(295, (int) Batch::withoutGlobalScopes()->find($batch->id)->qty_available);

        // with the corrected sizes (10 per strip, 5 strips per box = 50 per box) 2 boxes add 100 units
        $res = $this->asStaff($admin)->postJson('/api/stock-adjustments', $payload(['pack_confirm' => ['units_per_strip' => 10, 'strips_per_box' => 5, 'confirm_stock_change' => true]]))->assertCreated();
        $this->assertSame(395, $res->json('batch_qty_available'));
        $this->assertNull($this->marker($m));
        $log = AuditLog::where('action', 'medicine.pack_changed')->firstOrFail();
        $this->assertSame('stock adjustment', $log->meta['via']);
    }

    // ---- the safety net in the one place that adds stock ----

    public function test_stock_cannot_be_added_to_a_marked_medicine_by_a_path_that_did_not_ask(): void
    {
        $m = $this->flagged();
        $stock = app(StockService::class);
        $data = ['batch_no' => 'X1', 'expiry_date' => now()->addYear()->toDateString(), 'purchase_price' => 1, 'qty' => 10];

        $this->expectException(\LogicException::class);
        try {
            $stock->receive($m, $data);
        } finally {
            $this->assertSame(0, Batch::withoutGlobalScopes()->count());
        }
    }

    public function test_the_explicit_opt_out_exists_for_tests_and_dev_seeders_only(): void
    {
        $m = $this->flagged();
        $b = app(StockService::class)->receive($m, ['batch_no' => 'X2', 'expiry_date' => now()->addYear()->toDateString(), 'purchase_price' => 1, 'qty' => 10], null, null, null, skipPackCheck: true);
        $this->assertSame(10, (int) $b->qty_available);
        $this->assertSame('maybe_box', $this->marker($m));
    }

    // ---- an exempt path: a return restocks a pack that was already sold ----

    public function test_a_return_to_stock_keeps_working_for_a_marked_medicine_and_never_asks(): void
    {
        $m = $this->flagged();
        $batch = $this->batch($m, 100);
        $stock = app(StockService::class);
        $order = new Order;
        $order->id = 1;

        $stock->issueForSale($batch->fresh(), 30, $order, null);                                    // 30 were sold from this batch
        $this->assertSame(70, (int) Batch::withoutGlobalScopes()->find($batch->id)->qty_available);
        $stock->returnToBatch($batch->fresh(), 30, $order, null, 'Sales return');                    // and come back into the SAME batch

        $this->assertSame(100, (int) Batch::withoutGlobalScopes()->find($batch->id)->qty_available);
        $this->assertSame('maybe_box', $this->marker($m));                                          // no question, the marker is untouched
        $this->assertSame(0, AuditLog::where('action', 'like', 'medicine.pack%')->count());
        $this->assertSame('5 strips', PackReview::display(500, 100, 1));
    }
}
