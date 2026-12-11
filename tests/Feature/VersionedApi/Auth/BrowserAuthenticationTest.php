<?php

namespace Tests\Feature\VersionedApi\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

final class BrowserAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_browser_routes_use_a_real_spa_session_and_issue_no_bearer_token(): void
    {
        $user = $this->seeker(['password' => 'browser-fixture-password']);
        $credentials = ['email' => $user->email, 'password' => 'browser-fixture-password'];

        $this->postJson('/api/v1/auth/login', $credentials)->assertStatus(419);
        $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertStatus(419);
        $this->postJson('/api/v1/auth/reset-password')->assertStatus(419);

        $headers = $this->spaHeaders();
        $login = $this->withHeaders($headers)->postJson('/api/v1/auth/login', $credentials)
            ->assertOk()->assertJsonPath('user.id', $user->id)->assertJsonMissingPath('token');
        $this->assertDatabaseCount(PersonalAccessToken::class, 0);

        $this->forgetAuthentication();
        $this->withCredentials()->withCookie(config('session.cookie'), $login->getCookie(config('session.cookie'))->getValue());
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.id', $user->id);
        $this->postJson('/api/v1/auth/logout')->assertOk();
        $this->forgetAuthentication();
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_bearer_cannot_manage_browser_sessions_on_canonical_routes(): void
    {
        $user = $this->seeker();
        $token = $user->createToken('Existing fixture');
        $this->withToken($token->plainTextToken);

        $this->getJson('/api/v1/auth/sessions')->assertForbidden();
        $this->deleteJson('/api/v1/auth/sessions')->assertForbidden();
        $this->postJson('/api/v1/auth/verification/send')->assertForbidden();
        $this->postJson('/api/v1/auth/logout')->assertForbidden();
        $this->assertModelExists($token->accessToken);
    }
}
