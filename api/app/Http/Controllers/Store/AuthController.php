<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Sale;
use App\Models\StoreAccount;
use App\Services\CustomerDueService;
use App\Services\Store\OtpService;
use App\Support\Lang;
use App\Support\Money;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Online store accounts: phone + password, token login on the separate "customer" guard.
 *
 * An account is created UNVERIFIED and is never attached to a shop customer just because the phone
 * number matches. Only after the phone is verified with a one-time code (OtpService) is it linked to
 * the shop customer with that number, which is when in-store history becomes visible to it.
 */
class AuthController extends Controller
{
    private const PHONE_RULE = '/^01[3-9]\d{8}$/';

    public function __construct(private OtpService $otp) {}

    private function present(StoreAccount $a): array
    {
        return [
            'id' => $a->id,
            'name' => $a->name,
            'phone' => $a->phone,
            'phone_verified' => $a->isVerified(),
            'linked_to_shop_customer' => $a->customer_id !== null,
            'language' => $a->language ?? 'en',
        ];
    }

    /** Ask for a code, but a "too many codes" refusal must not stop sign-up itself. */
    private function sendQuietly(string $phone, string $purpose): ?string
    {
        try {
            $this->otp->issue($phone, $purpose);

            return null;
        } catch (ValidationException $e) {
            return collect($e->errors())->flatten()->first();
        } catch (ThrottleRequestsException $e) {
            // the SMS cost limits (per phone / per address): sign-up itself still works, the code can be asked for again later
            return $e->getMessage();
        }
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

        $account = StoreAccount::where('phone', $data['phone'])->first();

        if ($account?->isVerified()) {
            throw ValidationException::withMessages(['phone' => __('An account with this phone number already exists. Please log in.')]);
        }

        if ($account) {
            // An earlier sign-up with this number never proved it owns the phone. A new sign-up replaces it
            // (so nobody can block a number by registering it first) and any old login stops working.
            $account->tokens()->delete();
            $account->forceFill(['name' => $data['name']]);
            $account->password = $data['password'];
            $account->language = app()->getLocale();
            $account->save();
        } else {
            $account = new StoreAccount(['name' => $data['name'], 'phone' => $data['phone'], 'language' => app()->getLocale()]);
            $account->password = $data['password'];
            $account->save();
        }

        $this->sendQuietly($account->phone, 'verify');

        return response()->json([
            'token' => $account->createToken('storefront')->plainTextToken,
            'customer' => $this->present($account),
        ], 201);
    }

    /** POST /api/store/auth/login */
    public function login(Request $request): JsonResponse
    {
        $request->merge(['phone' => Customer::normalizePhone($request->input('phone'))]);
        $data = $request->validate(['phone' => ['required', 'string'], 'password' => ['required', 'string']]);

        $account = StoreAccount::where('phone', $data['phone'])->first();

        if (! $account || ! Hash::check($data['password'], $account->password)) {
            throw ValidationException::withMessages(['phone' => __('The phone number or password is not correct.')]);
        }

        return response()->json([
            'token' => $account->createToken('storefront')->plainTextToken,
            'customer' => $this->present($account),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => __('Logged out.')]);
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

    /** PUT /api/store/me/language {language: en|bn} - the language of the SMS and messages sent to this customer. */
    public function setLanguage(Request $request): JsonResponse
    {
        $data = $request->validate(['language' => ['required', 'in:'.implode(',', Lang::SUPPORTED)]]);
        $request->user()->forceFill(['language' => $data['language']])->save();

        return response()->json($this->present($request->user()->fresh()));
    }

    /** POST /api/store/auth/otp/send - send a verification code to the account's own phone. */
    public function sendCode(Request $request): JsonResponse
    {
        $account = $request->user();

        if ($account->isVerified()) {
            return response()->json(['message' => __('This phone number is already verified.'), 'account' => $this->present($account)]);
        }

        $this->otp->issue($account->phone, 'verify');

        return response()->json(['message' => 'A code was sent to your phone. It is valid for '.OtpService::TTL_MINUTES.' minutes.']);
    }

    /** POST /api/store/auth/otp/verify {code} - proves the phone, then links the shop customer if there is one. */
    public function verifyCode(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        $account = $request->user();

        if (! $account->isVerified()) {
            if (! $this->otp->verify($account->phone, 'verify', $data['code'])) {
                throw ValidationException::withMessages(['code' => __('That code is wrong or has expired. Ask for a new one.')]);
            }
            $account->markVerified();
        }

        return response()->json($this->present($account->fresh()));
    }

    /** POST /api/store/auth/password/forgot {phone} - always answers the same, so it cannot be used to find accounts. */
    public function forgotPassword(Request $request): JsonResponse
    {
        $request->merge(['phone' => Customer::normalizePhone($request->input('phone'))]);
        $data = $request->validate(['phone' => ['required', 'string', 'regex:'.self::PHONE_RULE]]);

        if (StoreAccount::where('phone', $data['phone'])->exists()) {
            $this->sendQuietly($data['phone'], 'reset');
        }

        return response()->json(['message' => __('If an account exists for this number, a code was sent to it.')]);
    }

    /** POST /api/store/auth/password/reset {phone, code, password} - the code proves the owner; all old logins end. */
    public function resetPassword(Request $request): JsonResponse
    {
        $request->merge(['phone' => Customer::normalizePhone($request->input('phone'))]);
        $data = $request->validate([
            'phone' => ['required', 'string', 'regex:'.self::PHONE_RULE],
            'code' => ['required', 'digits:6'],
            'password' => ['required', 'string', 'min:8', 'max:100'],
        ]);

        $account = StoreAccount::where('phone', $data['phone'])->first();

        // Same answer for "no such account" and "wrong code", so the endpoint does not reveal which numbers exist.
        if (! $account || ! $this->otp->verify($account->phone, 'reset', $data['code'])) {
            throw ValidationException::withMessages(['code' => __('That code is wrong or has expired. Ask for a new one.')]);
        }

        $account->password = $data['password'];
        $account->save();
        $account->tokens()->delete();
        $account->markVerified();      // receiving the code proves the phone is theirs

        return response()->json(['message' => __('Your password was changed. Please log in.')]);
    }

    /** GET /api/store/me/history - in-store purchases, only once the account is linked to a shop customer. */
    public function history(Request $request, CustomerDueService $dues): JsonResponse
    {
        $account = $request->user();

        if (! $account->customer_id) {
            return response()->json(['linked' => false, 'purchases' => [], 'dues' => null]);
        }

        $sales = Sale::where('customer_id', $account->customer_id)->withCount('items')->latest('id')->limit(50)->get();

        $balance = $dues->balance($account->customer_id);

        return response()->json([
            'linked' => true,
            // What the customer owes the shop (baki khata). Negative = the shop owes the customer.
            'dues' => [
                'balance' => Money::fromPaisa($balance),
                'entries' => collect($dues->ledger($account->customer_id))->reverse()->take(30)->map(fn ($e) => [
                    'at' => $e['at'], 'type' => $e['type'], 'amount' => $e['amount'], 'note' => $e['note'], 'invoice_no' => $e['invoice_no'], 'balance' => $e['balance'],
                ])->values(),
            ],
            'purchases' => $sales->map(fn (Sale $s) => [
                'invoice_no' => $s->invoice_no,
                'date' => $s->created_at->toIso8601String(),
                'total' => $s->total,
                'status' => $s->status,
            ])->values(),
        ]);
    }
}
