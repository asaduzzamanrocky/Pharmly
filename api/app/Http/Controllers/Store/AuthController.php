<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Online store accounts: phone + password, token login on the separate "customer" guard.
 * OTP phone verification is added later through MessageProvider (fake driver by default).
 */
class AuthController extends Controller
{
    private const PHONE_RULE = '/^01[3-9]\d{8}$/';

    private function present(Customer $c): array
    {
        return ['id' => $c->id, 'name' => $c->name, 'phone' => $c->phone];
    }

    /** POST /api/store/auth/register */
    public function register(Request $request): JsonResponse
    {
        $request->merge(['phone' => Customer::normalizePhone($request->input('phone'))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'regex:'.self::PHONE_RULE],
            'password' => ['required', 'string', 'min:8', 'max:100'],
        ], ['phone.regex' => 'Enter a valid Bangladesh mobile number, e.g. 01712345678.']);

        $customer = Customer::where('phone', $data['phone'])->first();

        if ($customer?->password) {
            throw ValidationException::withMessages(['phone' => 'An account with this phone number already exists. Please log in.']);
        }

        // A customer who only ever shopped in person has a record without a password: the new
        // account attaches to it. Their in-store history is never shown in the store, and their
        // name is kept as the shop wrote it. Until OTP verification exists, this is the trade-off.
        if ($customer) {
            $customer->password = $data['password'];
            $customer->save();
        } else {
            $customer = new Customer(['name' => $data['name'], 'phone' => $data['phone']]);
            $customer->password = $data['password'];
            $customer->save();
        }

        return response()->json([
            'token' => $customer->createToken('storefront')->plainTextToken,
            'customer' => $this->present($customer),
        ], 201);
    }

    /** POST /api/store/auth/login */
    public function login(Request $request): JsonResponse
    {
        $request->merge(['phone' => Customer::normalizePhone($request->input('phone'))]);
        $data = $request->validate(['phone' => ['required', 'string'], 'password' => ['required', 'string']]);

        $customer = Customer::where('phone', $data['phone'])->first();

        if (! $customer || ! $customer->password || ! Hash::check($data['password'], $customer->password)) {
            throw ValidationException::withMessages(['phone' => 'The phone number or password is not correct.']);
        }

        return response()->json([
            'token' => $customer->createToken('storefront')->plainTextToken,
            'customer' => $this->present($customer),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logged out.']);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json($this->present($request->user()));
    }

    /** PUT /api/store/me - name only; the phone number is the login and stays as it is. */
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120']]);
        $request->user()->update($data);

        return response()->json($this->present($request->user()->fresh()));
    }
}
