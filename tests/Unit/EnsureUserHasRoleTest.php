<?php

namespace Tests\Unit;

use App\Http\Middleware\Identity\EnsureUserHasRole;
use App\Models\Users\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Tests\TestCase;

class EnsureUserHasRoleTest extends TestCase
{
    private function handle(?User $user, string $role): \Symfony\Component\HttpFoundation\Response
    {
        $request = Request::create('/api/anything');
        $request->setUserResolver(fn () => $user);

        return (new EnsureUserHasRole)->handle($request, fn () => new Response('passed'), $role);
    }

    public function test_it_passes_users_with_the_role(): void
    {
        $response = $this->handle((new User)->forceFill(['role' => 'employer']), 'employer');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('passed', $response->getContent());
    }

    public function test_it_rejects_other_roles_and_guests_with_403_json(): void
    {
        foreach ([(new User)->forceFill(['role' => 'seeker']), null] as $user) {
            $response = $this->handle($user, 'employer');

            $this->assertSame(403, $response->getStatusCode());
            $this->assertSame(['message' => 'This action is only available to employers.'], json_decode($response->getContent(), true));
        }

        $this->assertSame(403, $this->handle((new User)->forceFill(['role' => 'employer']), 'seeker')->getStatusCode());
    }
}
