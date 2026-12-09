<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\RegistrationRequest;
use App\Models\User;
use App\Support\Account\AccountEmail;
use App\Support\Account\AccountRegistration;
use App\Support\Account\AuthenticationAttempts;
use App\Support\Cabinets\Cabinets;
use App\Support\Cabinets\SecurityEventType;
use App\Support\Security\SecurityEventRecorder;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;
use Throwable;

class AuthController extends Controller
{
    public function register(RegistrationRequest $request, AccountRegistration $registration, AuthenticationAttempts $attempts): JsonResponse
    {
        return $this->registerAccount($request, $registration, $attempts, issueToken: true);
    }

    public function sessionRegister(RegistrationRequest $request, AccountRegistration $registration, AuthenticationAttempts $attempts): JsonResponse
    {
        $this->requireBrowserSession($request);

        return $this->registerAccount($request, $registration, $attempts, issueToken: false);
    }

    public function login(Request $request, SecurityEventRecorder $security, AuthenticationAttempts $attempts): JsonResponse
    {
        return $this->loginAccount($request, $security, $attempts, issueToken: true);
    }

    public function sessionLogin(Request $request, SecurityEventRecorder $security, AuthenticationAttempts $attempts): JsonResponse
    {
        $this->requireBrowserSession($request);

        return $this->loginAccount($request, $security, $attempts, issueToken: false);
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

    private function registerAccount(RegistrationRequest $request, AccountRegistration $registration, AuthenticationAttempts $attempts, bool $issueToken): JsonResponse
    {
        $data = $request->validated();
        $attempts->take('register', $data['email'], perSource: 12, perAccount: 3);
        $user = $registration->create($data, $request->isEmployerRegistration());
        $this->startSession($request, $user);

        try {
            event(new Registered($user));
        } catch (Throwable $failure) {
            // The account remains usable and can request another verification message.
            logger()->warning('Registration verification notification failed.', ['type' => $failure::class]);
        }

        return $this->payload($user, $issueToken, 201);
    }

    private function loginAccount(Request $request, SecurityEventRecorder $security, AuthenticationAttempts $attempts, bool $issueToken): JsonResponse
    {
        $credentials = $request->validate([
            'email' => 'required|string|email|max:255',
            'password' => 'required|string|max:1024',
        ]);
        $email = $credentials['email'];
        $attempts->take('login', $email, perSource: 30, perAccount: 5);
        $user = AccountEmail::query($email)->first();
        $passwordMatches = $user
            ? Hash::check($credentials['password'], $user->password)
            : $this->consumePasswordHashingTime();

        if (! $user || ! $passwordMatches) {
            $security->record(SecurityEventType::LoginFailed, $user, $email, [
                'reason' => $user ? 'bad_password' : 'unknown_email',
            ]);
            if ($attempts->atAccountLimit('login', $email, 5)) {
                $security->record(SecurityEventType::Lockout, $user, $email);
            }

            throw ValidationException::withMessages([
                'email' => ['The provided credentials do not match our records.'],
            ]);
        }

        if ($user->isBlocked()) {
            $security->record(SecurityEventType::LoginFailed, $user, $email, ['reason' => 'account_suspended']);

            return response()->json(['message' => 'This account is suspended.'], 403);
        }

        $attempts->clearAccount('login', $email);
        $this->startSession($request, $user);

        User::withoutTimestamps(fn () => $user->forceFill(['last_login_at' => now()])->save());
        $security->record(SecurityEventType::LoginSucceeded, $user, $email);

        return $this->payload($user, $issueToken);
    }

    private function payload(User $user, bool $issueToken, int $status = 200): JsonResponse
    {
        $data = ['user' => Cabinets::userPayload($user->load(['company', 'skills']))];
        if ($issueToken) {
            $data['token'] = $user->createToken('auth_token')->plainTextToken;
        }

        return response()->json($data, $status)->header('Cache-Control', 'no-store');
    }

    private function consumePasswordHashingTime(): false
    {
        Hash::make(Str::random(32));

        return false;
    }

    private function requireBrowserSession(Request $request): void
    {
        abort_unless($request->hasSession(), 419, 'Start a browser session before signing in.');
    }

    private function startSession(Request $request, User $user): void
    {
        if (! $request->hasSession()) {
            return;
        }

        $guard = Auth::guard('web');
        $guard->login($user);
        $request->session()->regenerate();
        $request->session()->put('password_hash_web', $guard->hashPasswordForCookie($user->getAuthPassword()));
    }
}
