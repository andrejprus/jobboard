<?php

namespace App\Support\Account;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class BrowserSessions
{
    public function isAvailable(): bool
    {
        return config('session.driver') === 'database';
    }

    /** @return list<array{id: string, current: bool, user_agent: ?string, ip_address: ?string, last_activity_at: string}> */
    public function active(User $user, Request $request): array
    {
        $current = $this->current($request);

        return $this->query($user)->where('last_activity', '>=', $this->activeSince())
            ->orderByDesc('last_activity')->limit(100)->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(fn (object $session) => [
                'id' => $this->handle($session->id),
                'current' => $current === $session->id,
                'user_agent' => $session->user_agent === null ? null : mb_substr($session->user_agent, 0, 300),
                'ip_address' => $session->ip_address,
                'last_activity_at' => gmdate(DATE_ATOM, $session->last_activity),
            ])->all();
    }

    public function revoke(User $user, Request $request, string $handle): bool
    {
        $current = $this->current($request);
        $session = $this->query($user)->where('last_activity', '>=', $this->activeSince())->select('id')->cursor()
            ->first(fn (object $session) => hash_equals($this->handle($session->id), $handle));

        if ($session === null) {
            return false;
        }
        abort_if($session->id === $current, 409, 'Use Log out to end the current session.');

        return $this->query($user)->where('id', $session->id)->delete() === 1;
    }

    public function revokeOthers(User $user, Request $request): int
    {
        $current = $this->current($request);
        abort_if($current === null, 409, 'Open this page in your current browser session.');

        return $this->query($user)->where('id', '!=', $current)->delete();
    }

    public function revokeAll(User $user): void
    {
        if ($this->isAvailable()) {
            $this->query($user)->delete();
        }
        $user->tokens()->delete();
    }

    private function query(User $user): Builder
    {
        return DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
            ->where('user_id', $user->id);
    }

    private function current(Request $request): ?string
    {
        return $request->hasSession() && $request->user('web')?->is($request->user()) ? $request->session()->getId() : null;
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
