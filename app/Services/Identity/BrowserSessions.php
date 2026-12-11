<?php

namespace App\Services\Identity;

use App\Exceptions\ApiProblem;
use App\Models\Users\DatabaseSession;
use App\Models\Users\User;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

final class BrowserSessions
{
    private const CREDENTIAL_VERSION = 'identity.two_factor.version';

    public function start(Session $session, User $user): void
    {
        $guard = Auth::guard('web');
        $guard->login($user);
        $session->regenerate();
        $session->put('password_hash_web', $guard->hashPasswordForCookie($user->getAuthPassword()));
        $session->put(self::CREDENTIAL_VERSION, $user->two_factor_version);
    }

    public function updateCredentialVersion(Session $session, User $user): void
    {
        Auth::guard('web')->setUser($user);
        $session->regenerate(true);
        $session->put(self::CREDENTIAL_VERSION, $user->two_factor_version);
    }

    public function isCurrent(Session $session, User $user): bool
    {
        return $user->two_factor_version === $session->get(self::CREDENTIAL_VERSION);
    }

    public function isAvailable(): bool
    {
        return config('session.driver') === 'database';
    }

    /** @return list<array{id: string, current: bool, user_agent: ?string, ip_address: ?string, last_activity_at: string}> */
    public function active(User $user, ?string $current): array
    {
        return $this->query($user)->where('last_activity', '>=', $this->activeSince())
            ->orderByDesc('last_activity')->limit(100)->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(fn (DatabaseSession $session) => [
                'id' => $this->handle($session->id),
                'current' => $current === $session->id,
                'user_agent' => $session->user_agent === null ? null : mb_substr($session->user_agent, 0, 300),
                'ip_address' => $session->ip_address,
                'last_activity_at' => gmdate(DATE_ATOM, $session->last_activity),
            ])->all();
    }

    public function revoke(User $user, ?string $current, string $handle): bool
    {
        $session = $this->query($user)->where('last_activity', '>=', $this->activeSince())->select('id')->cursor()
            ->first(fn (DatabaseSession $session) => hash_equals($this->handle($session->id), $handle));

        if ($session === null) {
            return false;
        }
        ApiProblem::when($session->id === $current, 409, 'identity.end_current_session');

        return $this->query($user)->where('id', $session->id)->delete() === 1;
    }

    public function revokeOthers(User $user, ?string $current): int
    {
        ApiProblem::when($current === null, 409, 'identity.current_browser_required');

        return $this->query($user)->where('id', '!=', $current)->delete();
    }

    /** @return array{credentials_revoked: int, sessions_ended: ?int} */
    public function revokeAll(User $user): array
    {
        $sessions = $this->isAvailable() ? $this->query($user)->delete() : null;

        return ['credentials_revoked' => $user->tokens()->delete(), 'sessions_ended' => $sessions];
    }

    /** @return Builder<DatabaseSession> */
    private function query(User $user): Builder
    {
        return DatabaseSession::on(config('session.connection'))->where('user_id', $user->id);
    }

    private function handle(string $id): string
    {
        return hash_hmac('sha256', 'jobboard:browser-session:'.$id, (string) config('app.key'));
    }

    private function activeSince(): int
    {
        return now()->subMinutes((int) config('session.lifetime', 120))->timestamp;
    }
}
