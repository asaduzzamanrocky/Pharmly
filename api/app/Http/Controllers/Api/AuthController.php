<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Support\Lang;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $guard = Auth::guard('web');

        if (! $guard->attempt($credentials)) {
            app(AuditLogger::class)->record('auth.login_failed', null, null, 'Failed staff login', ['email' => mb_strtolower($credentials['email'])], 'system');

            return response()->json([
                'message' => __('Invalid credentials.'),
            ], 422);
        }

        $user = $guard->user();

        if ($user->is_active === false) {
            $guard->logout();

            return response()->json(['message' => __('This account is switched off. Ask an Admin.')], 422);
        }
        $user->forceFill(['last_login_at' => now()])->save();

        $userData = [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'roles' => $user->getRoleNames()->toArray(),
            'must_change_password' => (bool) $user->must_change_password,
        ];

        if ($request->hasSession()) {
            $request->session()->regenerate();

            return response()->json(['user' => $userData]);
        }

        $token = $user->createToken('pharmaflow-api')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => $userData,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $accessToken = $request->user()->currentAccessToken();

        if ($accessToken instanceof PersonalAccessToken) {
            $accessToken->delete();
        }

        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json([
            'message' => __('Logged out successfully.'),
        ]);
    }

    /** POST /api/auth/password {current_password, password, password_confirmation} - change your own password. */
    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers(), 'different:current_password'],
        ]);

        $user = $request->user();
        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => __('The current password is not correct.')]);
        }

        $user->forceFill(['password' => Hash::make($data['password']), 'must_change_password' => false])->save();
        // Other devices must log in again with the new password.
        $user->tokens()->when($user->currentAccessToken()?->id ?? null, fn ($q, $id) => $q->where('id', '!=', $id))->delete();
        app(AuditLogger::class)->record('staff.password_changed', $user, $user, 'Changed their own password');

        return response()->json(['message' => __('Your password was changed.')]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load(['roles', 'branch:id,name']);

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'roles' => $user->getRoleNames()->toArray(),
            'language' => $user->language ?? 'en',
            'must_change_password' => (bool) $user->must_change_password,
            'branch' => $user->branch ? ['id' => $user->branch->id, 'name' => $user->branch->name] : null,
        ]);
    }

    /** PUT /api/user/language {language: en|bn} - the language of the texts the API sends this user (also remembered by the admin app). */
    public function setLanguage(Request $request): JsonResponse
    {
        $data = $request->validate(['language' => ['required', 'in:'.implode(',', Lang::SUPPORTED)]]);
        $request->user()->forceFill(['language' => $data['language']])->save();

        return response()->json(['language' => $data['language']]);
    }
}
