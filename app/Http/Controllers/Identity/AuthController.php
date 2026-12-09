<?php

namespace App\Http\Controllers\Identity;

use App\Actions\Identity\AuthenticateCredentials;
use App\Actions\Identity\RegisterUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\Identity\LoginRequest;
use App\Http\Requests\Identity\RegistrationRequest;
use App\Http\Resources\Identity\LegacyAccountResource;
use App\Models\Users\User;
use App\Queries\Identity\AccountDetails;
use App\Services\Identity\AccessTokens;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class AuthController extends Controller
{
    public function __construct(private readonly AccountDetails $accounts, private readonly AccessTokens $tokens) {}

    public function register(RegistrationRequest $request, RegisterUser $registration): JsonResponse
    {
        return $this->registerAccount($request, $registration, issueToken: true);
    }

    public function sessionRegister(RegistrationRequest $request, RegisterUser $registration): JsonResponse
    {
        $this->requireBrowserSession($request);

        return $this->registerAccount($request, $registration, issueToken: false);
    }

    public function login(LoginRequest $request, AuthenticateCredentials $authenticate): JsonResponse
    {
        return $this->loginAccount($request, $authenticate, issueToken: true);
    }

    public function sessionLogin(LoginRequest $request, AuthenticateCredentials $authenticate): JsonResponse
    {
        $this->requireBrowserSession($request);

        return $this->loginAccount($request, $authenticate, issueToken: false);
    }

    public function logout(Request $request): JsonResponse
    {
        $this->tokens->logout($request->user());

        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['message' => __('identity.logged_out')]);
    }

    public function user(Request $request): JsonResponse
    {
        return response()->json($this->account($request, $request->user()));
    }

    private function registerAccount(RegistrationRequest $request, RegisterUser $registration, bool $issueToken): JsonResponse
    {
        $user = $registration($request->registration(), $request->ip());
        $this->startSession($request, $user);

        return $this->payload($request, $user, $issueToken, 201);
    }

    private function loginAccount(LoginRequest $request, AuthenticateCredentials $authenticate, bool $issueToken): JsonResponse
    {
        $credentials = $request->validated();
        $user = $authenticate->handle($credentials['email'], $credentials['password'], $request->ip());
        $this->startSession($request, $user);

        return $this->payload($request, $user, $issueToken);
    }

    private function payload(Request $request, User $user, bool $issueToken, int $status = 200): JsonResponse
    {
        $data = ['user' => $this->account($request, $user)];
        if ($issueToken) {
            $data['token'] = $this->tokens->legacy($user);
        }

        return response()->json($data, $status)->header('Cache-Control', 'no-store');
    }

    private function account(Request $request, User $user): array
    {
        return (new LegacyAccountResource($this->accounts->legacy($user)))->resolve($request);
    }

    private function requireBrowserSession(Request $request): void
    {
        abort_unless($request->hasSession(), 419, __('identity.browser_session_required'));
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
