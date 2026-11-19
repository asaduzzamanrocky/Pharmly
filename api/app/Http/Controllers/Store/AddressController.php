<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerAddress;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** A customer's saved delivery addresses. */
class AddressController extends Controller
{
    private function rules(): array
    {
        return [
            'label' => ['nullable', 'string', 'max:40'],
            'recipient_name' => ['required', 'string', 'max:120'],
            'recipient_phone' => ['required', 'string', 'regex:/^01[3-9]\d{8}$/'],
            'address_line' => ['required', 'string', 'max:255'],
            'area' => ['required', 'string', 'max:80'],
            'city' => ['required', 'string', 'max:80'],
            'district_id' => ['nullable', 'integer', 'exists:locations,id'],
            'area_id' => ['nullable', 'integer', 'exists:locations,id'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }

    private function own(Request $request, int $id): CustomerAddress
    {
        return $request->user()->addresses()->findOrFail($id);
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json($request->user()->addresses()->orderByDesc('is_default')->orderBy('id')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $request->merge(['recipient_phone' => Customer::normalizePhone($request->input('recipient_phone'))]);
        $data = $request->validate($this->rules(), ['recipient_phone.regex' => 'Enter a valid Bangladesh mobile number.']);

        $address = DB::transaction(function () use ($request, $data) {
            $customer = $request->user();
            $first = ! $customer->addresses()->exists();
            $default = $first || ($data['is_default'] ?? false);
            if ($default) {
                $customer->addresses()->update(['is_default' => false]);
            }

            return $customer->addresses()->create([...$data, 'is_default' => $default]);
        });

        return response()->json($address, 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $address = $this->own($request, $id);
        $request->merge(['recipient_phone' => Customer::normalizePhone($request->input('recipient_phone'))]);
        $data = $request->validate($this->rules(), ['recipient_phone.regex' => 'Enter a valid Bangladesh mobile number.']);

        DB::transaction(function () use ($request, $address, $data) {
            if ($data['is_default'] ?? false) {
                $request->user()->addresses()->where('id', '!=', $address->id)->update(['is_default' => false]);
            }
            $address->update($data);
        });

        return response()->json($address->fresh());
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $address = $this->own($request, $id);
        $address->delete();

        // Keep one default if any address is left.
        $customer = $request->user();
        if ($address->is_default && ($next = $customer->addresses()->first())) {
            $next->update(['is_default' => true]);
        }

        return response()->json(null, 204);
    }
}
