<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ListsResources;
use App\Http\Controllers\Controller;
use App\Models\Customer;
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
            $request->query->set('search', preg_replace('/[\s\-().]/', '', $search));
        }

        return $this->listResponse(Customer::query()->withCount('sales'), $request, ['name', 'phone']);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Customer::class);

        $request->merge(['phone' => Customer::normalizePhone($request->input('phone'))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'regex:'.self::PHONE_RULE, 'unique:customers,phone'],
            'address' => ['nullable', 'string', 'max:255'],
        ], ['phone.regex' => 'Enter a valid phone number (digits only, 7 to 15 digits).']);

        return response()->json(Customer::create($data)->loadCount('sales'), 201);
    }

    public function show(Customer $customer): JsonResponse
    {
        $this->authorize('view', $customer);

        return response()->json($customer->loadCount('sales'));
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
        ], ['phone.regex' => 'Enter a valid phone number (digits only, 7 to 15 digits).']);

        $customer->update($data);

        return response()->json($customer->fresh()->loadCount('sales'));
    }

    public function destroy(Customer $customer): JsonResponse
    {
        $this->authorize('delete', $customer);

        if ($count = $customer->sales()->count()) {
            return response()->json([
                'message' => "This customer has {$count} sale(s) and cannot be deleted.",
            ], 422);
        }

        $customer->delete();

        return response()->json(['message' => 'Customer deleted successfully.']);
    }
}
