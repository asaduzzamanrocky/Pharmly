<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ListsResources;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\AuditLogger;
use App\Services\CreditLimit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CustomerController extends Controller
{
    use ListsResources;

    private const PHONE_RULE = '/^\+?[0-9]{7,15}$/';

    public function __construct()
    {
        $this->middleware('auth:sanctum');
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Customer::class);

        // "017 1234" or "+880-17" should still find 01712345678: ignore spaces and dashes in a phone-like search.
        $search = (string) $request->query('search', '');
        if ($search !== '' && preg_match('/^[+\d\s\-().]+$/', $search)) {
            $request->query->set('search', Customer::phoneSearchTerm($search));
        }

        $response = $this->listResponse(Customer::query()->withCount('sales'), $request, ['name', 'phone']);
        $body = $response->getData(true);
        if (isset($body['data'])) {
            $body['data'] = array_map(fn ($row) => $this->withCredit($row), $body['data']);
        } else {
            $body = array_map(fn ($row) => $this->withCredit($row), $body);
        }

        return response()->json($body);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Customer::class);

        $request->merge(['phone' => Customer::normalizePhone($request->input('phone'))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'regex:'.self::PHONE_RULE, 'unique:customers,phone'],
            'address' => ['nullable', 'string', 'max:255'],
            'credit_limit' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100000000'],
        ], ['phone.regex' => 'Enter a valid phone number (digits only, 7 to 15 digits).']);

        $limit = $this->creditLimitFrom($request, $data);
        $customer = Customer::create($data);
        if ($limit !== null) {
            $customer->forceFill(['credit_limit' => $limit])->save();
            $this->auditLimit($request, $customer, '0.00', $customer->credit_limit);
        }

        return response()->json($this->withCredit($customer->fresh()->loadCount('sales')->toArray()), 201);
    }

    public function show(Customer $customer): JsonResponse
    {
        $this->authorize('view', $customer);

        return response()->json($this->withCredit($customer->loadCount('sales')->toArray()));
    }

    public function update(Request $request, Customer $customer): JsonResponse
    {
        $this->authorize('update', $customer);

        if ($request->has('phone')) {
            $request->merge(['phone' => Customer::normalizePhone($request->input('phone'))]);
        }

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'phone' => ['sometimes', 'string', 'regex:'.self::PHONE_RULE, Rule::unique('customers', 'phone')->ignore($customer->id)],
            'address' => ['nullable', 'string', 'max:255'],
            'credit_limit' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100000000'],
        ], ['phone.regex' => 'Enter a valid phone number (digits only, 7 to 15 digits).']);

        $limit = $this->creditLimitFrom($request, $data);
        $oldLimit = $customer->credit_limit;
        $customer->update($data);
        if ($limit !== null && (string) $limit !== (string) $oldLimit) {
            $customer->forceFill(['credit_limit' => $limit])->save();
            $this->auditLimit($request, $customer, $oldLimit, $customer->credit_limit);
        }

        return response()->json($this->withCredit($customer->fresh()->loadCount('sales')->toArray()));
    }

    public function destroy(Customer $customer): JsonResponse
    {
        $this->authorize('delete', $customer);

        if ($count = $customer->sales()->count()) {
            return response()->json([
                'message' => __('This customer has :count sale(s) and cannot be deleted.', ['count' => $count]),
            ], 422);
        }

        $customer->delete();

        return response()->json(['message' => __('Customer deleted successfully.')]);
    }

    /** The credit limit is an owner control: only an Admin may set it (everybody else gets 403). Returns the new limit or null when not sent. */
    private function creditLimitFrom(Request $request, array &$data): ?string
    {
        if (! array_key_exists('credit_limit', $data)) {
            return null;
        }
        abort_unless($request->user()->hasRole('Admin'), 403, 'Only an Admin can set the credit limit of a customer.');
        $limit = number_format((float) ($data['credit_limit'] ?? 0), 2, '.', '');
        unset($data['credit_limit']);

        return $limit;
    }

    /** Who changed it, and the old and the new limit. */
    private function auditLimit(Request $request, Customer $customer, mixed $old, mixed $new): void
    {
        app(AuditLogger::class)->record('customer.credit_limit_changed', $request->user(), $customer, "Credit limit of {$customer->name} changed",
            ['changes' => ['credit_limit' => ['old' => $old, 'new' => $new]], 'customer_id' => $customer->id]);
    }

    /** @param array<string,mixed> $row */
    private function withCredit(array $row): array
    {
        $customer = (new Customer)->forceFill(['id' => $row['id'], 'name' => $row['name'] ?? '', 'credit_limit' => $row['credit_limit'] ?? 0]);
        $customer->setAttribute('id', $row['id']);

        return $row + ['credit' => app(CreditLimit::class)->summary($customer)];
    }
}
