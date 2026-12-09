<?php

namespace Tests\Unit\Cabinets;

use App\Http\Middleware\Identity\EnsureUserHasRole;
use App\Models\Users\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Tests\TestCase;

class RoleMiddlewareTest extends TestCase
{
    private function handle(?User $user, string $role): \Symfony\Component\HttpFoundation\Response
    {
        $request = Request::create('/api/anything');
        $request->setUserResolver(fn () => $user);

        return (new EnsureUserHasRole)->handle($request, fn () => new Response('passed'), $role);
    }

    private function user(string $role, bool $admin = false): User
    {
        return (new User)->forceFill(['role' => $role, 'is_admin' => $admin]);
    }

    public function test_it_matches_the_cabinet_of_the_user(): void
    {
        $this->assertSame(200, $this->handle($this->user('employer'), 'employer')->getStatusCode());
        $this->assertSame(200, $this->handle($this->user('seeker'), 'seeker')->getStatusCode());
        $this->assertSame(200, $this->handle($this->user('seeker'), 'candidate')->getStatusCode());
        $this->assertSame(200, $this->handle($this->user('employer', true), 'admin')->getStatusCode());
    }

    public function test_it_keeps_the_legacy_messages_and_uses_one_for_administrators(): void
    {
        $messages = [
            ['employer', 'This action is only available to employers.', $this->user('seeker')],
            ['seeker', 'This action is only available to seekers.', $this->user('employer')],
            ['candidate', 'This action is only available to candidates.', $this->user('employer')],
            ['admin', 'This action is only available to administrators.', $this->user('employer')],
            ['admin', 'This action is only available to administrators.', null],
        ];

        foreach ($messages as [$role, $message, $user]) {
            $response = $this->handle($user, $role);

            $this->assertSame(403, $response->getStatusCode());
            $this->assertSame(['message' => $message], json_decode($response->getContent(), true));
        }
    }

    public function test_administrators_hold_no_employer_or_candidate_powers_whatever_their_stored_role(): void
    {
        foreach (['seeker', 'employer'] as $storedRole) {
            foreach (['employer', 'seeker', 'candidate'] as $required) {
                $this->assertSame(403, $this->handle($this->user($storedRole, true), $required)->getStatusCode(), "{$storedRole} admin on role:{$required}");
            }
        }
    }
}
