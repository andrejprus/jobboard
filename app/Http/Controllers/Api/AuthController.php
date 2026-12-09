<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Support\Cabinets\Cabinets;
use App\Support\Cabinets\SecurityEventType;
use App\Support\Security\SecurityEventRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        if (! PlatformSetting::get('registration_enabled')) {
            return response()->json(['message' => 'Registration is currently closed.'], 403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8|confirmed',
            'role' => 'required|in:seeker,employer',
        ]);

        $user = DB::transaction(function () use ($validated) {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'role' => $validated['role'],
            ]);

            if ($user->isEmployer()) {
                $user->company()->create([
                    'name' => $user->name."'s Company",
                    'slug' => Str::slug($user->name."'s Company").'-'.Str::random(5),
                    'description' => 'Default company profile.',
                ]);
            }

            return $user;
        });

        $this->startSession($request, $user);

        return response()->json([
            'user' => Cabinets::userPayload($user->load(['company', 'skills'])),
            'token' => $user->createToken('auth_token')->plainTextToken,
        ], 201);
    }

    public function login(Request $request, SecurityEventRecorder $security): JsonResponse
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $user = User::where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            $security->record(SecurityEventType::LoginFailed, $user, $credentials['email'], [
                'reason' => $user ? 'bad_password' : 'unknown_email',
            ]);

            throw ValidationException::withMessages([
                'email' => ['The provided credentials do not match our records.'],
            ]);
        }

        // Checked only after the password matched, so suspended accounts cannot be discovered by guessing e-mails.
        if ($user->isBlocked()) {
            $security->record(SecurityEventType::LoginFailed, $user, $credentials['email'], ['reason' => 'account_suspended']);

            return response()->json(['message' => 'This account is suspended.'], 403);
        }

        $this->startSession($request, $user);

        User::withoutTimestamps(fn () => $user->forceFill(['last_login_at' => now()])->save());
        $security->record(SecurityEventType::LoginSucceeded, $user, $credentials['email']);

        return response()->json([
            'user' => Cabinets::userPayload($user->load(['company', 'skills'])),
            'token' => $user->createToken('auth_token')->plainTextToken,
        ]);
    }

    public function logout(Request $request, SecurityEventRecorder $security): JsonResponse
    {
        $security->record(SecurityEventType::Logout, $request->user());

        $token = $request->user()->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['message' => 'Logged out successfully']);
    }

    public function user(Request $request): JsonResponse
    {
        return response()->json(Cabinets::userPayload($request->user()->load(['company', 'skills'])));
    }

    /**
     * SPA requests (Sanctum stateful) carry a session: log the user into it and rotate
     * its id so a session id planted before login cannot be reused.
     */
    private function startSession(Request $request, User $user): void
    {
        if (! $request->hasSession()) {
            return;
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
    }
}
