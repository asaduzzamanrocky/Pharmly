<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Brand;
use App\Models\Generic;
use App\Models\Medicine;
use App\Services\AuditLogger;
use App\Services\BulkOnlineSale;
use App\Services\ControlledList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

class BulkOnlineSaleTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    private function seedCategory(): array
    {
        $cat = $this->category('Pain');
        $ids = [
            'plain1' => $this->medicine('Napa', ['category_id' => $cat->id, 'is_online' => false]),
            'plain2' => $this->medicine('Ace', ['category_id' => $cat->id, 'is_online' => false]),
            'rx' => $this->medicine('Amoxil', ['category_id' => $cat->id, 'is_online' => false, 'requires_prescription' => true]),
            'controlled' => $this->medicine('Diazepam', ['category_id' => $cat->id, 'is_online' => false, 'requires_prescription' => true, 'is_controlled' => true]),
            'inactive' => $this->medicine('Old', ['category_id' => $cat->id, 'is_online' => false, 'is_active' => false]),
            'already' => $this->medicine('Already', ['category_id' => $cat->id, 'is_online' => true]),
            'other' => $this->medicine('Elsewhere', ['is_online' => false]),
        ];

        return [$cat, $ids];
    }

    private function bulk(string $action, array $filter, ?int $expected = null, bool $preview = false)
    {
        $body = ['action' => $action] + $filter + ($preview ? ['preview' => true] : []) + ($expected !== null ? ['expected_count' => $expected] : []);

        return $this->postJson('/api/medicines/bulk-online', $body);
    }

    public function test_preview_counts_and_gives_the_reasons_and_changes_nothing(): void
    {
        [$cat, $m] = $this->seedCategory();
        $this->asStaff($this->staff('Admin'));

        $res = $this->bulk('on', ['category_id' => $cat->id], preview: true)->assertOk()
            ->assertJsonPath('matched', 6)->assertJsonPath('will_change', 2)
            ->assertJsonPath('skipped.controlled', 1)->assertJsonPath('skipped.prescription', 1)
            ->assertJsonPath('skipped.inactive', 1)->assertJsonPath('skipped.already_online', 1);
        $this->assertArrayHasKey('controlled', $res->json('reasons'));

        $this->assertFalse($m['plain1']->fresh()->is_online);
        $this->assertSame(0, AuditLog::where('action', 'like', 'medicines.bulk_online%')->count());   // a preview is not an action
    }

    public function test_switching_on_skips_prescription_inactive_and_controlled_and_touches_nothing_outside_the_filter(): void
    {
        [$cat, $m] = $this->seedCategory();
        $this->asStaff($this->staff('Admin'));

        $this->bulk('on', ['category_id' => $cat->id], expected: 2)->assertOk()
            ->assertJsonPath('changed', 2)->assertJsonPath('skipped.controlled', 1)->assertJsonPath('skipped.prescription', 1);

        $this->assertTrue($m['plain1']->fresh()->is_online);
        $this->assertTrue($m['plain2']->fresh()->is_online);
        $this->assertFalse($m['rx']->fresh()->is_online);
        $this->assertFalse($m['controlled']->fresh()->is_online);
        $this->assertFalse($m['inactive']->fresh()->is_online);
        $this->assertFalse($m['other']->fresh()->is_online);   // outside the category
    }

    public function test_a_controlled_medicine_is_refused_by_the_code_even_when_the_filter_names_it(): void
    {
        $controlled = $this->medicine('Diazepam', ['is_online' => false, 'requires_prescription' => true, 'is_controlled' => true]);
        $generic = Generic::create(['name' => 'Diazepam']);
        $controlled->update(['generic_id' => $generic->id]);

        // by the filter: it matches, but it is counted as skipped and never written
        $this->asStaff($this->staff('Admin'));
        $this->bulk('on', ['generic_id' => $generic->id], preview: true)->assertOk()->assertJsonPath('will_change', 0)->assertJsonPath('skipped.controlled', 1);
        $this->bulk('on', ['generic_id' => $generic->id], expected: 0)->assertOk()->assertJsonPath('changed', 0);
        $this->assertFalse($controlled->fresh()->is_online);

        // in the write itself: an id list containing a controlled medicine cannot switch it on
        $this->assertSame(0, Medicine::query()->whereKey($controlled->id)
            ->where('is_controlled', false)->where('requires_prescription', false)->where('is_active', true)
            ->update(['is_online' => true]));

        // and the service refuses a controlled medicine that somehow ended up online
        $controlled->forceFill(['is_online' => true])->save();
        $svc = new class(app(AuditLogger::class), app(ControlledList::class)) extends BulkOnlineSale
        {
            public function check(array $ids): void
            {
                $this->refuseIfControlledOnline($ids);
            }
        };
        $this->expectException(\LogicException::class);
        $svc->check([$controlled->id]);
    }

    public function test_switching_off_works_for_everything_that_is_online(): void
    {
        [$cat, $m] = $this->seedCategory();
        $m['rx']->update(['is_online' => true]);       // e.g. switched on one by one earlier
        $this->asStaff($this->staff('Admin'));

        $this->bulk('off', ['category_id' => $cat->id], preview: true)->assertOk()->assertJsonPath('will_change', 2)->assertJsonPath('skipped.already_offline', 4);
        $this->bulk('off', ['category_id' => $cat->id], expected: 2)->assertOk()->assertJsonPath('changed', 2);

        $this->assertFalse($m['already']->fresh()->is_online);
        $this->assertFalse($m['rx']->fresh()->is_online);
    }

    public function test_one_audit_entry_per_action_with_who_the_filter_and_the_count(): void
    {
        [$cat, $m] = $this->seedCategory();
        $admin = $this->staff('Admin');
        $this->asStaff($admin);
        $brand = Brand::create(['name' => 'Square']);
        $m['plain1']->update(['brand_id' => $brand->id]);

        $this->bulk('on', ['category_id' => $cat->id, 'brand_id' => $brand->id], expected: 1)->assertOk();
        $this->bulk('off', ['search' => 'Napa'], expected: 1)->assertOk();

        $rows = AuditLog::where('action', 'like', 'medicines.bulk_online%')->orderBy('id')->get();
        $this->assertCount(2, $rows);                       // one per action, not one per medicine
        $this->assertSame('medicines.bulk_online_on', $rows[0]->action);
        $this->assertSame($admin->id, $rows[0]->user_id);
        $this->assertSame(1, $rows[0]->meta['changed']);
        $this->assertSame($cat->id, $rows[0]->meta['filter']['category_id']);
        $this->assertSame($brand->id, $rows[0]->meta['filter']['brand_id']);
        $this->assertSame('medicines.bulk_online_off', $rows[1]->action);
        $this->assertSame('Napa', $rows[1]->meta['filter']['search']);
    }

    public function test_only_an_admin_can_use_it(): void
    {
        [$cat, $m] = $this->seedCategory();

        foreach (['Manager', 'Pharmacist', 'Cashier', 'Delivery'] as $role) {
            $this->asStaff($this->staff($role));
            $this->bulk('on', ['category_id' => $cat->id], preview: true)->assertForbidden();
            $this->bulk('on', ['category_id' => $cat->id], expected: 2)->assertForbidden();
        }
        app('auth')->forgetGuards();
        $this->flushHeaders();
        $this->bulk('on', ['category_id' => $cat->id], preview: true)->assertUnauthorized();

        $this->assertFalse($m['plain1']->fresh()->is_online);
        $this->assertSame(0, AuditLog::where('action', 'like', 'medicines.bulk_online%')->count());
    }

    public function test_a_filter_is_required_and_a_stale_preview_is_refused(): void
    {
        [$cat, $m] = $this->seedCategory();
        $this->asStaff($this->staff('Admin'));

        $this->bulk('on', [], preview: true)->assertUnprocessable();                 // never "everything"
        $this->bulk('on', ['category_id' => $cat->id])->assertUnprocessable();       // apply needs the previewed count
        $this->bulk('on', ['category_id' => $cat->id], expected: 99)->assertStatus(409);   // the count changed since the preview
        $this->assertFalse($m['plain1']->fresh()->is_online);
        $this->assertSame(0, AuditLog::where('action', 'like', 'medicines.bulk_online%')->count());
    }

    public function test_the_medicines_that_were_switched_on_show_in_the_store_as_orderable_when_in_stock(): void
    {
        [$cat, $m] = $this->seedCategory();
        $this->batch($m['plain1'], 100);
        $this->asStaff($this->staff('Admin'));
        $this->bulk('on', ['category_id' => $cat->id], expected: 2)->assertOk();

        app('auth')->forgetGuards();
        $this->flushHeaders();
        $by = collect($this->getJson('/api/store/products?search=Napa')->json('data'))->keyBy('name');
        $this->assertTrue($by['Napa']['can_order_online']);
    }
}
