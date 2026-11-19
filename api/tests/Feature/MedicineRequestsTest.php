<?php

namespace Tests\Feature;

use App\Agents\AgentRegistry;
use App\Models\AgentTask;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Generic;
use App\Models\MedicineRequest;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PurchaseOrder;
use App\Services\Messaging\MessageProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Concerns\MakesStoreData;
use Tests\TestCase;

class MedicineRequestsTest extends TestCase
{
    use MakesStoreData;
    use RefreshDatabase;

    private string $token;

    private $account;

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('x');
        [$this->token, $this->account] = $this->registerCustomer();
    }

    private function request(array $body, ?string $token = null)
    {
        return $this->as($token ?? $this->token)->postJson('/api/store/requests', $body);
    }

    public function test_a_verified_customer_can_request_an_out_of_stock_medicine_and_nothing_is_reserved_or_charged(): void
    {
        $m = $this->medicine('Napa');
        $stockBefore = Batch::count();

        $this->request(['medicine_id' => $m->id, 'quantity' => 3, 'note' => 'for my mother'])->assertCreated()
            ->assertJsonPath('status', 'new')->assertJsonPath('name', 'Napa')->assertJsonPath('quantity', 3);

        $this->assertSame($stockBefore, Batch::count());
        $this->assertSame(0, Order::count());
        $this->assertSame(0, Payment::count());
        $this->assertDatabaseHas('medicine_requests', ['medicine_id' => $m->id, 'phone' => $this->account->phone, 'status' => 'new']);
        $this->as($this->token)->getJson('/api/store/requests')->assertOk()->assertJsonCount(1);
    }

    public function test_the_phone_must_be_verified_and_a_guest_is_refused(): void
    {
        $m = $this->medicine('Napa');
        $res = $this->postJson('/api/store/auth/register', ['name' => 'New Person', 'phone' => '01812345678', 'password' => 'secret-pass-1'])->assertCreated();

        $this->request(['medicine_id' => $m->id], $res->json('token'))->assertForbidden()->assertJsonPath('code', 'phone_not_verified');

        app('auth')->forgetGuards();
        $this->flushHeaders();
        $this->postJson('/api/store/requests', ['medicine_id' => $m->id])->assertUnauthorized();
        $this->assertSame(0, MedicineRequest::count());
    }

    public function test_an_in_stock_medicine_cannot_be_requested_but_expired_stock_does_not_count(): void
    {
        $stocked = $this->medicine('Stocked');
        $this->batch($stocked, 50);
        $expired = $this->medicine('ExpiredOnly');
        $this->batch($expired, 50, -1);

        $this->request(['medicine_id' => $stocked->id])->assertUnprocessable()->assertJsonValidationErrors('medicine_id');
        $this->request(['medicine_id' => $expired->id])->assertCreated();
    }

    public function test_controlled_medicines_can_never_be_requested_by_id_or_by_typing_the_name(): void
    {
        $generic = Generic::create(['name' => 'Diazepam']);
        $c = $this->medicine('Seduxen', ['is_controlled' => true, 'requires_prescription' => true, 'generic_id' => $generic->id]);

        $this->request(['medicine_id' => $c->id])->assertUnprocessable()->assertJsonPath('errors.medicine_id.0', fn ($m) => str_contains($m, 'store only'));
        $this->request(['name' => 'seduxen'])->assertUnprocessable();
        $this->request(['name' => ' DIAZEPAM '])->assertUnprocessable();   // the generic of a controlled medicine
        $this->assertSame(0, MedicineRequest::count());
    }

    public function test_free_text_for_a_medicine_not_in_the_catalogue_and_a_name_that_is_in_it(): void
    {
        $this->request(['name' => 'Rare Syrup X', 'strength' => '5 mg/5 ml', 'dosage_form' => 'Syrup', 'quantity' => 2])->assertCreated()
            ->assertJsonPath('name', 'Rare Syrup X')->assertJsonPath('medicine_id', null);
        $this->request([])->assertUnprocessable();                                       // a name or a medicine is needed

        $m = $this->medicine('Napa');
        $this->request(['name' => 'napa'])->assertCreated()->assertJsonPath('medicine_id', $m->id);   // linked to the catalogue
    }

    public function test_a_duplicate_for_the_same_phone_and_medicine_is_refused_until_the_first_one_is_closed(): void
    {
        $m = $this->medicine('Napa');
        $first = $this->request(['medicine_id' => $m->id])->assertCreated()->json('id');

        $this->request(['medicine_id' => $m->id])->assertUnprocessable();
        $this->request(['name' => 'Rare Syrup X'])->assertCreated();
        $this->request(['name' => 'rare syrup x'])->assertUnprocessable();                // free text: same name, same phone

        [$otherToken] = $this->registerCustomer('01911112222', 'Karim');
        $this->request(['medicine_id' => $m->id], $otherToken)->assertCreated();          // another phone is fine

        $this->as($this->token)->postJson("/api/store/requests/$first/cancel")->assertOk()->assertJsonPath('status', 'cancelled');
        $this->request(['medicine_id' => $m->id])->assertCreated();                       // cancelled: a new one is allowed
        $this->as($otherToken)->postJson("/api/store/requests/$first/cancel")->assertNotFound();   // not someone else's
    }

    public function test_requests_are_rate_limited_per_phone_and_per_address(): void
    {
        $meds = collect(range(1, 14))->map(fn ($i) => $this->medicine("Med $i"));

        // per phone: 5 an hour
        foreach ($meds->take(5) as $m) {
            $this->request(['medicine_id' => $m->id])->assertCreated();
        }
        $this->request(['medicine_id' => $meds[5]->id])->assertStatus(429);

        // per address: 10 an hour across accounts (the first account already used 6 of them)
        [$t2] = $this->registerCustomer('01922223333', 'Second');
        foreach ($meds->slice(6, 4) as $m) {
            $this->request(['medicine_id' => $m->id], $t2)->assertCreated();
        }
        $this->request(['medicine_id' => $meds[10]->id], $t2)->assertStatus(429);
    }

    public function test_receiving_stock_flags_the_waiting_requests_available_and_leaves_closed_ones(): void
    {
        $m = $this->medicine('Napa');
        $waiting = $this->request(['medicine_id' => $m->id])->assertCreated()->json('id');
        [$t2] = $this->registerCustomer('01933334444', 'Closed one');
        $closed = $this->request(['medicine_id' => $m->id], $t2)->json('id');
        $this->as($t2)->postJson("/api/store/requests/$closed/cancel")->assertOk();
        $this->medicine('Other');
        $other = $this->medicine('Other2');
        $otherReq = $this->request(['medicine_id' => $other->id])->json('id');

        $this->batch($m, 100);

        $this->assertSame('available', MedicineRequest::find($waiting)->status);
        $this->assertNotNull(MedicineRequest::find($waiting)->available_at);
        $this->assertSame('cancelled', MedicineRequest::find($closed)->status);
        $this->assertSame('new', MedicineRequest::find($otherReq)->status);
        $this->assertSame(100, (int) Batch::where('medicine_id', $m->id)->sum('qty_available'));   // nothing was taken from the stock
    }

    public function test_an_expired_batch_does_not_flag_requests(): void
    {
        $m = $this->medicine('Napa');
        $id = $this->request(['medicine_id' => $m->id])->json('id');
        $this->batch($m, 100, -3);

        $this->assertSame('new', MedicineRequest::find($id)->status);
    }

    public function test_staff_lists_filters_updates_and_the_audit_records_the_change(): void
    {
        $a = $this->medicine('Napa');
        $b = $this->medicine('Ace');
        $r1 = $this->request(['medicine_id' => $a->id])->json('id');
        $this->request(['medicine_id' => $b->id])->assertCreated();
        $this->request(['name' => 'Rare Syrup X'])->assertCreated();
        $pharmacist = $this->staff('Pharmacist');

        foreach (['Cashier', 'Delivery'] as $role) {
            $this->asStaff($this->staff($role))->getJson('/api/medicine-requests')->assertForbidden();
        }
        foreach (['Admin', 'Manager', 'Pharmacist'] as $role) {
            $this->asStaff($this->staff($role))->getJson('/api/medicine-requests')->assertOk()->assertJsonPath('total', 3);
        }

        $this->asStaff($pharmacist)->getJson('/api/medicine-requests?medicine_id='.$a->id)->assertJsonPath('total', 1);
        $this->asStaff($pharmacist)->getJson('/api/medicine-requests?search=rare')->assertJsonPath('total', 1);
        $this->asStaff($pharmacist)->getJson('/api/medicine-requests?status=contacted')->assertJsonPath('total', 0);
        $this->asStaff($pharmacist)->getJson('/api/medicine-requests?from=2000-01-01&to=2000-01-02')->assertJsonPath('total', 0);

        $this->asStaff($pharmacist)->putJson("/api/medicine-requests/$r1", ['status' => 'contacted', 'assigned_to' => $pharmacist->id, 'staff_note' => 'called'])
            ->assertOk()->assertJsonPath('status', 'contacted')->assertJsonPath('assigned_to.id', $pharmacist->id);
        $this->assertNotNull(MedicineRequest::find($r1)->contacted_at);
        $this->asStaff($pharmacist)->putJson("/api/medicine-requests/$r1", ['status' => 'bogus'])->assertUnprocessable();
        $this->asStaff($this->staff('Cashier'))->putJson("/api/medicine-requests/$r1", ['status' => 'fulfilled'])->assertForbidden();

        $log = AuditLog::where('action', 'medicine_request.updated')->first();
        $this->assertSame($pharmacist->id, $log->user_id);
        $this->assertSame(['old' => 'new', 'new' => 'contacted'], $log->meta['changes']['status']);

        $this->asStaff($pharmacist)->putJson("/api/medicine-requests/$r1", ['status' => 'fulfilled'])->assertOk();
        $this->assertNotNull(MedicineRequest::find($r1)->fulfilled_at);
    }

    public function test_the_pharmacist_can_message_only_an_available_request_through_the_message_provider(): void
    {
        $fake = new class implements MessageProvider
        {
            public array $sent = [];

            public function send(string $phone, string $message): void
            {
                $this->sent[] = [$phone, $message];
            }
        };
        $this->app->instance(MessageProvider::class, $fake);

        $m = $this->medicine('Napa');
        $id = $this->request(['medicine_id' => $m->id])->json('id');
        $pharmacist = $this->staff('Pharmacist');

        $this->asStaff($pharmacist)->postJson("/api/medicine-requests/$id/notify")->assertUnprocessable();   // not available yet
        $this->assertSame([], $fake->sent);

        $this->batch($m, 50);                                                                                // stock arrives
        $this->asStaff($pharmacist)->postJson("/api/medicine-requests/$id/notify")->assertOk()->assertJsonPath('status', 'available');
        $this->assertCount(1, $fake->sent);
        $this->assertSame($this->account->phone, $fake->sent[0][0]);
        $this->assertStringContainsString('Napa', $fake->sent[0][1]);
        $this->assertNotNull(MedicineRequest::find($id)->notified_at);

        $log = AuditLog::where('action', 'medicine_request.notified')->first();
        $this->assertStringNotContainsString($this->account->phone, json_encode($log->toArray()));
        $this->asStaff($this->staff('Cashier'))->postJson("/api/medicine-requests/$id/notify")->assertForbidden();
    }

    public function test_the_demand_lists_the_most_requested_missing_medicines(): void
    {
        $a = $this->medicine('Napa');
        $b = $this->medicine('Ace');
        $this->request(['medicine_id' => $a->id, 'quantity' => 2])->assertCreated();
        [$t2] = $this->registerCustomer('01955556666', 'Two');
        [$t3] = $this->registerCustomer('01966667777', 'Three');
        $this->request(['medicine_id' => $a->id, 'quantity' => 5], $t2)->assertCreated();
        $this->request(['medicine_id' => $b->id], $t3)->assertCreated();
        $this->request(['name' => 'Rare Syrup X'], $t3)->assertCreated();
        $this->request(['name' => 'rare syrup x'], $t2)->assertCreated();

        $res = $this->asStaff($this->staff('Manager'))->getJson('/api/medicine-requests/summary')->assertOk();
        $demand = collect($res->json('demand'));
        $this->assertSame('Napa', $demand[0]['name']);
        $this->assertSame(2, $demand[0]['requests']);
        $this->assertSame(7, $demand[0]['quantity']);
        $this->assertSame(2, $demand->firstWhere('name', 'Rare Syrup X')['requests'] ?? $demand->firstWhere('name', 'rare syrup x')['requests']);
        $this->assertSame(5, $res->json('counts.new'));

        $this->batch($a, 10);   // Napa arrives: its requests are still open (available), so still demand until fulfilled
        $this->assertContains('Napa', array_column($this->asStaff($this->staff('Manager'))->getJson('/api/medicine-requests/summary')->json('demand'), 'name'));
    }

    public function test_the_dashboard_and_the_reorder_agent_show_the_most_requested_missing_medicines(): void
    {
        $a = $this->medicine('Napa');
        $this->request(['medicine_id' => $a->id, 'quantity' => 4])->assertCreated();
        [$t2] = $this->registerCustomer('01977778888', 'Two');
        $this->request(['medicine_id' => $a->id], $t2)->assertCreated();

        $d = $this->asStaff($this->staff('Pharmacist'))->getJson('/api/dashboard')->assertOk();
        $this->assertSame(2, $d->json('requests.new'));
        $this->assertSame('Napa', $d->json('requests.top_missing.0.name'));
        $this->assertSame(2, $d->json('requests.top_missing.0.requests'));
        $this->assertNull($this->asStaff($this->staff('Cashier'))->getJson('/api/dashboard')->json('requests'));
        $this->assertNull($this->asStaff($this->staff('Delivery'))->getJson('/api/dashboard')->json('requests'));

        $made = app(AgentRegistry::class)->get('reorder')->run();
        $this->assertGreaterThan(0, $made);
        $task = AgentTask::where('agent', 'reorder')->where('dedupe_key', 'reorder:requested')->firstOrFail();
        $this->assertSame('info', $task->type);
        $this->assertStringContainsString('Napa: 2 requests', implode(' ', $task->proposal['display']));
        $this->assertSame(0, PurchaseOrder::count());   // a suggestion only: nothing is ordered
    }
}
