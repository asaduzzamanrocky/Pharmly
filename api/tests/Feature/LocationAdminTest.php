<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Location;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

class LocationAdminTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    private function admin()
    {
        return $this->asStaff($this->staff('Admin'));
    }

    public function test_an_admin_renames_a_division_a_district_and_an_area_and_the_audit_has_old_and_new_names(): void
    {
        $division = Location::where('type', 'division')->where('name', 'Chattogram')->firstOrFail();
        $district = Location::where('type', 'district')->where('name', 'Cumilla')->firstOrFail();
        $area = Location::create(['type' => 'area', 'name' => 'Pahartali', 'name_key' => 'pahartali', 'parent_id' => $district->id]);
        $admin = $this->staff('Admin');

        $this->asStaff($admin)->putJson("/api/delivery/locations/{$division->id}", ['name' => 'Chittagong'])->assertOk()->assertJsonPath('name', 'Chittagong');
        $this->asStaff($admin)->putJson("/api/delivery/locations/{$district->id}", ['name' => 'Comilla', 'name_bn' => 'কুমিল্লা'])->assertOk()->assertJsonPath('name_bn', 'কুমিল্লা');
        $this->asStaff($admin)->putJson("/api/delivery/locations/{$area->id}", ['name' => 'Pahartoli'])->assertOk();

        $this->assertSame('Chittagong', $division->fresh()->name);
        $this->assertSame('chittagong', $division->fresh()->name_key);
        $rows = AuditLog::where('action', 'delivery.location_updated')->orderBy('id')->get();
        $this->assertCount(3, $rows);
        $this->assertSame($admin->id, $rows[0]->user_id);
        $this->assertSame(['old' => 'Chattogram', 'new' => 'Chittagong'], $rows[0]->meta['changes']['name']);
        $this->assertSame(['old' => 'Cumilla', 'new' => 'Comilla'], $rows[1]->meta['changes']['name']);
        $this->assertSame(['old' => 'Pahartali', 'new' => 'Pahartoli'], $rows[2]->meta['changes']['name']);

        // the store shows the corrected names
        app('auth')->forgetGuards();
        $this->flushHeaders();
        $this->assertContains('Chittagong', array_column($this->getJson('/api/store/locations')->json(), 'name'));
    }

    public function test_a_name_cannot_repeat_under_the_same_parent_or_be_empty(): void
    {
        $dhaka = Location::where('type', 'district')->where('name', 'Dhaka')->firstOrFail();
        $gazipur = Location::where('type', 'district')->where('name', 'Gazipur')->firstOrFail();
        $this->admin()->putJson("/api/delivery/locations/{$gazipur->id}", ['name' => ' DHAKA '])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->admin()->putJson("/api/delivery/locations/{$gazipur->id}", ['name' => '!!'])->assertUnprocessable();
        $this->assertSame('Gazipur', $gazipur->fresh()->name);
        $this->assertSame(0, AuditLog::where('action', 'delivery.location_updated')->count());

        // the same area name in two different districts is fine
        $a = Location::create(['type' => 'area', 'name' => 'Sadar', 'name_key' => 'sadar', 'parent_id' => $dhaka->id]);
        $b = Location::create(['type' => 'area', 'name' => 'Town', 'name_key' => 'town', 'parent_id' => $gazipur->id]);
        $this->admin()->putJson("/api/delivery/locations/{$b->id}", ['name' => 'Sadar'])->assertOk();
        $this->assertSame('Sadar', $a->fresh()->name);
    }

    public function test_only_an_admin_can_rename_or_export(): void
    {
        $district = Location::where('type', 'district')->firstOrFail();
        foreach (['Manager', 'Pharmacist', 'Cashier', 'Delivery'] as $role) {
            $u = $this->asStaff($this->staff($role));
            $u->putJson("/api/delivery/locations/{$district->id}", ['name' => 'Hacked'])->assertForbidden();
            $u->get('/api/delivery/locations/export')->assertForbidden();
        }
        $this->assertNotSame('Hacked', $district->fresh()->name);
    }

    public function test_the_location_list_exports_as_a_csv_for_review(): void
    {
        $dhaka = Location::where('type', 'district')->where('name', 'Dhaka')->firstOrFail();
        Location::create(['type' => 'area', 'name' => 'Dhanmondi', 'name_bn' => 'ধানমন্ডি', 'name_key' => 'dhanmondi', 'parent_id' => $dhaka->id, 'is_active' => false]);

        $res = $this->admin()->get('/api/delivery/locations/export')->assertOk();
        $csv = $res->streamedContent();
        $lines = array_values(array_filter(explode("\n", str_replace("\r", '', $csv))));

        $this->assertSame('type,division,district,area,name_bn,active', $lines[0]);
        $this->assertCount(1 + 8 + 64 + 1, $lines);                                 // header + divisions + districts + the one area
        $this->assertContains('district,Dhaka,Dhaka,,,yes', $lines);
        $this->assertContains('area,Dhaka,Dhaka,Dhanmondi,ধানমন্ডি,no', $lines);
        $this->assertContains('division,Sylhet,,,,yes', $lines);
        $this->assertStringContainsString('text/csv', $res->headers->get('Content-Type'));
    }
}
