<?php

namespace Tests\Feature;

use App\Models\Skills\Skill;
use App\Models\Users\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private function registration(array $overrides = []): array
    {
        return [
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
            'role' => 'seeker',
            'country_code' => 'LT',
            'preferred_locale' => 'en',
            'terms_accepted' => true,
            ...$overrides,
        ];
    }

    private function sessionCookie(TestResponse $response): string
    {
        $cookie = $response->getCookie(config('session.cookie'));
        $this->assertNotNull($cookie, 'the response did not set a session cookie');

        return $cookie->getValue();
    }

    public function test_register_creates_a_seeker_and_returns_the_user_with_a_working_token(): void
    {
        $response = $this->postJson('/api/register', $this->registration());

        $response->assertCreated()
            ->assertJsonStructure(['user' => ['id', 'name', 'email', 'role', 'company', 'skills'], 'token'])
            ->assertJsonPath('user.email', 'jane@example.com')
            ->assertJsonPath('user.role', 'seeker')
            ->assertJsonPath('user.company', null)
            ->assertJsonPath('user.skills', [])
            ->assertJsonMissingPath('user.password');

        $user = User::where('email', 'jane@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('secret-password', $user->password));
        $this->assertNull($user->company);

        $this->forgetAuthentication();
        $this->withToken($response->json('token'))
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('id', $user->id);
    }

    public function test_register_employer_creates_the_requested_company(): void
    {
        $response = $this->postJson('/api/register', $this->registration([
            'name' => 'Acme Boss', 'role' => 'employer', 'company_name' => 'Acme Company',
            'company_country_code' => 'LT', 'registration_number' => '12345', 'phone' => '+37060000123',
        ]));

        $response->assertCreated()
            ->assertJsonPath('user.role', 'employer')
            ->assertJsonPath('user.company.name', 'Acme Company');

        $user = User::where('email', 'jane@example.com')->firstOrFail();
        $this->assertNotNull($user->company);
        $this->assertStringStartsWith('acme-company-', $user->company->slug);
    }

    public function test_register_validates_input(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $this->postJson('/api/register', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['first_name', 'last_name', 'email', 'password', 'role', 'terms_accepted']);

        $this->postJson('/api/register', $this->registration([
            'email' => 'taken@example.com',
            'password_confirmation' => 'different-password',
            'role' => 'admin',
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password', 'role']);

        $this->postJson('/api/register', $this->registration(['password' => 'short', 'password_confirmation' => 'short']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password']);

        $this->assertDatabaseCount(User::class, 1);
    }

    public function test_regression_register_logs_the_spa_into_the_session(): void
    {
        $headers = $this->spaHeaders();

        $response = $this->withHeaders($headers)->postJson('/api/register', $this->registration());

        $response->assertCreated();
        $user = User::where('email', 'jane@example.com')->firstOrFail();
        $this->assertAuthenticatedAs($user, 'web');

        // The session cookie alone (no token) authenticates the next SPA request.
        $sessionId = $this->sessionCookie($response);
        $this->forgetAuthentication();
        $this->withHeaders($headers)
            ->withCredentials()
            ->withCookie(config('session.cookie'), $sessionId)
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('email', 'jane@example.com');
    }

    public function test_register_without_a_session_does_not_log_into_the_web_guard(): void
    {
        $this->postJson('/api/register', $this->registration())->assertCreated();

        $this->assertGuest('web');
    }

    public function test_login_returns_the_user_with_company_skills_and_token(): void
    {
        $user = $this->employer(['email' => 'boss@example.com', 'password' => 'password']);
        $skill = Skill::factory()->create(['name' => 'Hiring']);
        $user->skills()->attach($skill);

        $response = $this->postJson('/api/login', ['email' => 'boss@example.com', 'password' => 'password']);

        $response->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.company.id', $user->company->id)
            ->assertJsonPath('user.skills.0.name', 'Hiring');
        $this->assertNotEmpty($response->json('token'));
        $this->assertDatabaseCount(PersonalAccessToken::class, 1);
    }

    public function test_login_rejects_bad_credentials(): void
    {
        $this->seeker(['email' => 'seeker@example.com', 'password' => 'password']);

        $this->postJson('/api/login', ['email' => 'seeker@example.com', 'password' => 'wrong'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => 'The provided credentials do not match our records.']);

        $this->postJson('/api/login', ['email' => 'nobody@example.com', 'password' => 'password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        $this->postJson('/api/login', ['email' => 'not-an-email'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);

        $this->assertGuest('web');
        $this->assertDatabaseCount(PersonalAccessToken::class, 0);
    }

    public function test_regression_login_regenerates_the_session_id(): void
    {
        $user = $this->seeker(['email' => 'seeker@example.com', 'password' => 'password']);

        // An attacker-planted session (known id and CSRF token) exists before login.
        $planted = str_repeat('a', 40);
        $plantedToken = str_repeat('b', 40);
        $store = $this->app['session']->driver();
        $store->setId($planted);
        $store->start();
        $store->put('_token', $plantedToken);
        $store->save();
        $this->forgetAuthentication();

        $response = $this->withHeaders($this->spaHeaders())
            ->withCredentials()
            ->withCookie(config('session.cookie'), $planted)
            ->postJson('/api/login', ['email' => 'seeker@example.com', 'password' => 'password']);

        $response->assertOk();
        $this->assertAuthenticatedAs($user, 'web');

        $newId = $this->sessionCookie($response);
        $this->assertNotSame($planted, $newId, 'login kept the session id chosen before authentication');
        $this->assertSame(40, strlen($newId));

        $xsrf = $response->getCookie('XSRF-TOKEN');
        $this->assertNotNull($xsrf);
        $this->assertNotSame($plantedToken, $xsrf->getValue(), 'login kept the CSRF token of the planted session');
    }

    public function test_regression_user_endpoint_includes_skills_and_company(): void
    {
        $seeker = $this->seeker();
        $skills = Skill::factory()->count(2)->create();
        $seeker->skills()->attach($skills);

        Sanctum::actingAs($seeker);
        $this->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('id', $seeker->id)
            ->assertJsonPath('company', null)
            ->assertJsonCount(2, 'skills')
            ->assertJsonPath('skills.0.id', $skills[0]->id)
            ->assertJsonPath('skills.0.name', $skills[0]->name);

        $employer = $this->employer();
        Sanctum::actingAs($employer);
        $this->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('company.id', $employer->company->id)
            ->assertJsonPath('skills', []);
    }

    public function test_user_endpoint_requires_authentication(): void
    {
        $this->getJson('/api/user')->assertUnauthorized()->assertJson(['message' => 'Unauthenticated.']);
    }

    public function test_logout_with_a_token_deletes_that_token(): void
    {
        $user = $this->seeker();
        $token = $user->createToken('auth_token')->plainTextToken;
        $user->createToken('other_device');

        $this->withToken($token)
            ->postJson('/api/logout')
            ->assertOk()
            ->assertExactJson(['message' => 'Logged out successfully']);

        $this->assertDatabaseCount(PersonalAccessToken::class, 1);
        $this->assertDatabaseHas(PersonalAccessToken::class, ['name' => 'other_device']);

        $this->forgetAuthentication();
        $this->withToken($token)->getJson('/api/user')->assertUnauthorized();
    }

    public function test_logout_of_an_spa_session_invalidates_it(): void
    {
        $this->seeker(['email' => 'seeker@example.com', 'password' => 'password']);
        $headers = $this->spaHeaders();

        $login = $this->withHeaders($headers)
            ->postJson('/api/login', ['email' => 'seeker@example.com', 'password' => 'password'])
            ->assertOk();
        $sessionId = $this->sessionCookie($login);

        $this->forgetAuthentication();
        $logout = $this->withHeaders($headers)
            ->withCredentials()
            ->withCookie(config('session.cookie'), $sessionId)
            ->postJson('/api/logout')
            ->assertOk()
            ->assertJson(['message' => 'Logged out successfully']);
        $this->assertGuest('web');
        $this->assertNotSame($sessionId, $this->sessionCookie($logout), 'logout kept the old session id');

        // The token issued at login is untouched; only the session is ended.
        $this->assertDatabaseCount(PersonalAccessToken::class, 1);

        $this->forgetAuthentication();
        $this->withHeaders($headers)
            ->withCredentials()
            ->withCookie(config('session.cookie'), $sessionId)
            ->getJson('/api/user')
            ->assertUnauthorized();
    }

    public function test_logout_requires_authentication_even_without_a_json_accept_header(): void
    {
        $this->postJson('/api/logout')->assertUnauthorized();

        // A plain (non-JSON) API request must not try to redirect to a missing "login" route.
        $this->post('/api/logout')
            ->assertUnauthorized()
            ->assertJson(['message' => 'Unauthenticated.']);
    }
}
