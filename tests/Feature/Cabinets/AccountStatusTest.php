<?php

namespace Tests\Feature\Cabinets;

use App\Models\Users\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AccountStatusTest extends TestCase
{
    use RefreshDatabase;

    private function block(User $user, string $reason = 'Spam'): void
    {
        $user->forceFill(['blocked_at' => now(), 'blocked_reason' => $reason])->save();
    }

    public function test_a_blocked_account_cannot_log_in(): void
    {
        $users = [
            $this->seeker(['email' => 'candidate@example.com', 'password' => 'password']),
            $this->employer(['email' => 'employer@example.com', 'password' => 'password']),
            $this->admin(attributes: ['email' => 'admin@example.com', 'password' => 'password']),
        ];

        foreach ($users as $user) {
            $this->block($user);

            $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])
                ->assertForbidden()
                ->assertExactJson(['message' => 'This account is suspended.']);
        }

        $this->assertGuest('web');
        $this->assertDatabaseCount(PersonalAccessToken::class, 0);
        $this->assertDatabaseMissing(User::class, ['last_login_at' => now()->toDateTimeString()]);
        $this->assertSame(0, User::whereNotNull('last_login_at')->count());
    }

    public function test_the_suspension_is_only_revealed_after_the_password_matched(): void
    {
        $user = $this->seeker(['email' => 'candidate@example.com', 'password' => 'password']);
        $this->block($user);

        $this->postJson('/api/login', ['email' => 'candidate@example.com', 'password' => 'wrong'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => 'The provided credentials do not match our records.']);
    }

    public function test_unblocking_restores_login_and_sets_last_login_at_without_touching_updated_at(): void
    {
        $user = $this->seeker(['email' => 'candidate@example.com', 'password' => 'password']);
        $this->block($user);
        $user->forceFill(['blocked_at' => null, 'blocked_reason' => null])->save();
        $updatedAt = $user->fresh()->updated_at;
        $this->travel(5)->minutes();

        $this->postJson('/api/login', ['email' => 'candidate@example.com', 'password' => 'password'])->assertOk();

        $fresh = $user->fresh();
        $this->assertEquals(now()->toDateTimeString(), $fresh->last_login_at->toDateTimeString());
        $this->assertEquals($updatedAt->toDateTimeString(), $fresh->updated_at->toDateTimeString());
    }

    public function test_requests_of_an_already_authenticated_blocked_user_are_rejected_and_the_token_is_revoked(): void
    {
        $user = $this->seeker();
        $token = $user->createToken('auth_token')->plainTextToken;
        $this->getJson('/api/user', ['Authorization' => "Bearer {$token}"])->assertOk();
        $this->block($user);

        $this->forgetAuthentication();
        $this->withToken($token)
            ->getJson('/api/user')
            ->assertForbidden()
            ->assertExactJson(['message' => 'This account is suspended.']);
        $this->assertDatabaseCount(PersonalAccessToken::class, 0);

        $this->forgetAuthentication();
        $this->withToken($token)->getJson('/api/user')->assertUnauthorized();
    }

    public function test_blocked_users_are_rejected_on_every_role_group(): void
    {
        foreach ([$this->seeker(), $this->employer(), $this->admin()] as $user) {
            $this->block($user);
            Sanctum::actingAs($user);

            foreach (['/api/user', '/api/conversations', '/api/employer/applications', '/api/seeker/applications'] as $uri) {
                $this->getJson($uri)->assertForbidden()->assertExactJson(['message' => 'This account is suspended.']);
            }
        }
    }

    public function test_an_spa_session_of_a_blocked_user_is_logged_out(): void
    {
        $user = $this->seeker(['email' => 'candidate@example.com', 'password' => 'password']);
        $headers = $this->spaHeaders();

        $login = $this->withHeaders($headers)
            ->postJson('/api/login', ['email' => 'candidate@example.com', 'password' => 'password'])
            ->assertOk();
        $cookie = $login->getCookie(config('session.cookie'))->getValue();

        $this->forgetAuthentication();
        $this->withHeaders($headers)->withCredentials()->withCookie(config('session.cookie'), $cookie)
            ->getJson('/api/user')->assertOk();

        $this->block($user);

        $this->forgetAuthentication();
        $blocked = $this->withHeaders($headers)->withCredentials()->withCookie(config('session.cookie'), $cookie)
            ->getJson('/api/user')
            ->assertForbidden()
            ->assertExactJson(['message' => 'This account is suspended.']);
        $this->assertGuest('web');

        // The session is gone: the same cookie no longer authenticates anything.
        $newCookie = $blocked->getCookie(config('session.cookie'))?->getValue();
        $this->assertNotSame($cookie, $newCookie);
        $this->forgetAuthentication();
        $this->withHeaders($headers)->withCredentials()->withCookie(config('session.cookie'), $cookie)
            ->getJson('/api/user')->assertUnauthorized();
    }
}
