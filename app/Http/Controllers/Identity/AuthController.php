<?php

namespace App\Http\Controllers\Identity;

use App\Actions\Identity\AuthenticateCredentials;
use App\Actions\Identity\RegisterUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\Identity\LoginRequest;
use App\Http\Requests\Identity\RegistrationRequest;
use App\Http\Resources\Identity\AuthenticationResource;
use App\Http\Resources\Identity\LegacyAccountResource;
use App\Http\Resources\Support\MessageResource;
use App\Models\Users\User;
use App\Queries\Identity\AccountDetails;
use App\Services\Identity\AccessTokens;
use App\Services\Identity\BrowserSessions;
use App\Services\Identity\Cabinets;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class AuthController extends Controller
{
    public function __construct(
        private readonly AccountDetails $accounts, private readonly AccessTokens $tokens, private readonly BrowserSessions $sessions,
    ) {}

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

        return (new MessageResource(__('identity.logged_out')))->response();
    }

    public function user(Request $request): JsonResponse
    {
        return $this->account($request->user())->response();
    }

    private function registerAccount(RegistrationRequest $request, RegisterUser $registration, bool $issueToken): JsonResponse
    {
        $result = $registration($request->registration(), $request->ip());
        $this->startSession($request, $result->user);

        return $this->payload($result->user, $issueToken, 201, $result->verificationFailed);
    }

    private function loginAccount(LoginRequest $request, AuthenticateCredentials $authenticate, bool $issueToken): JsonResponse
    {
        $credentials = $request->validated();
        $user = $authenticate->handle($credentials['email'], $credentials['password'], $request->ip(), $credentials['two_factor_code'] ?? null);
        $this->startSession($request, $user);

        return $this->payload($user, $issueToken);
    }

    private function payload(User $user, bool $issueToken, int $status = 200, bool $verificationFailed = false): JsonResponse
    {
        return (new AuthenticationResource($this->account($user), $issueToken ? $this->tokens->legacy($user) : null, $verificationFailed))
            ->response()->setStatusCode($status)->header('Cache-Control', 'no-store');
    }

    private function account(User $user): LegacyAccountResource
    {
        return new LegacyAccountResource($this->accounts->legacy($user), Cabinets::abilitiesFor($user));
    }

    private function requireBrowserSession(Request $request): void
    {
        abort_unless($request->hasSession(), 419, __('identity.browser_session_required'));
    }

    private function startSession(Request $request, User $user): void
    {
        if ($request->hasSession()) {
            $this->sessions->start($request->session(), $user);
        }
    }
}
