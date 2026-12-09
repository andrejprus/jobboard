<?php

namespace Tests\Feature\Account;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AccountWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private const PREFIX = '/api/v1/account';

    public function test_candidate_registration_requires_explicit_consent_and_creates_a_cookie_session_without_a_token(): void
    {
        Notification::fake();
        $payload = $this->registration();
        $headers = $this->spaHeaders();

        $this->withHeaders($headers)->postJson(self::PREFIX.'/register/candidate', [
            ...$payload, 'password' => 'too-short', 'password_confirmation' => 'too-short', 'terms_accepted' => false,
        ])->assertUnprocessable()->assertJsonValidationErrors(['password', 'terms_accepted']);

        $response = $this->withHeaders($headers)->postJson(self::PREFIX.'/register/candidate', $payload)
            ->assertCreated()->assertJsonPath('user.cabinet', 'candidate')->assertJsonMissingPath('token');

        $user = User::findOrFail($response->json('user.id'));
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertSame('Asta', $user->first_name);
        $this->assertSame('LT', $user->country_code);
        $this->assertNotNull($user->terms_accepted_at);
        $this->assertFalse($user->marketing_opt_in);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_employer_registration_creates_an_owned_company_and_requires_business_details(): void
    {
        Notification::fake();
        $headers = $this->spaHeaders();
        $payload = $this->registration();
        $this->withHeaders($headers)->postJson(self::PREFIX.'/register/employer', $payload)->assertUnprocessable()
            ->assertJsonValidationErrors(['company_name', 'company_country_code', 'registration_number', 'phone']);

        $response = $this->withHeaders($headers)->postJson(self::PREFIX.'/register/employer', [
            ...$payload,
            'company_name' => 'Fixture Works', 'company_country_code' => 'LT',
            'registration_number' => 'REG-01234', 'phone' => '+37060000000', 'marketing_opt_in' => true,
        ])->assertCreated()->assertJsonPath('user.cabinet', 'employer')->assertJsonPath('user.company.name', 'Fixture Works');

        $this->assertDatabaseHas('company_profiles', [
            'company_id' => $response->json('user.company.id'), 'registration_number' => 'REG-01234',
            'email' => 'asta@example.com', 'phone' => '+37060000000',
        ]);
        $this->assertDatabaseHas('users', ['id' => $response->json('user.id'), 'marketing_opt_in' => true]);
    }

    public function test_verification_link_requires_its_signature_and_confirms_only_the_named_account(): void
    {
        $user = User::factory()->unverified()->create();
        $other = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(30), [
            'id' => $user->id, 'hash' => sha1($user->email),
        ]);
        $this->get($url.'&changed=1')->assertForbidden();
        $this->assertNull($user->fresh()->email_verified_at);

        $this->get($url)->assertRedirect('/email/verified');
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertNull($other->fresh()->email_verified_at);
        $this->assertGuest('web');
    }

    public function test_recovery_is_generic_and_reset_revokes_browser_sessions_and_tokens(): void
    {
        Notification::fake();
        config(['session.driver' => 'database']);
        $user = $this->seeker(['email' => 'known@example.com']);
        $user->createToken('fixture');
        DB::table('sessions')->insert([
            'id' => str_repeat('s', 40), 'user_id' => $user->id, 'payload' => 'fixture', 'last_activity' => now()->timestamp,
        ]);

        $known = $this->postJson(self::PREFIX.'/forgot-password', ['email' => $user->email])->assertOk()->json();
        $this->postJson(self::PREFIX.'/forgot-password', ['email' => 'absent@example.com'])->assertOk()->assertExactJson($known);
        $token = Notification::sent($user, ResetPassword::class)->first()->token;
        $update = [
            'email' => $user->email, 'token' => $token, 'password' => 'a new long password',
            'password_confirmation' => 'a new long password',
        ];
        $this->postJson(self::PREFIX.'/reset-password', $update)->assertOk();
        $this->assertTrue(Hash::check($update['password'], $user->fresh()->password));
        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->postJson(self::PREFIX.'/reset-password', $update)->assertUnprocessable();
    }

    public function test_auth_attempts_are_limited_by_account_and_source(): void
    {
        $this->seeker(['email' => 'blocked-throttle@example.com']);
        $credentials = ['email' => 'blocked-throttle@example.com', 'password' => 'incorrect'];
        foreach (range(1, 5) as $attempt) {
            $this->postJson('/api/login', $credentials)->assertUnprocessable();
        }
        $this->postJson('/api/login', $credentials)->assertTooManyRequests()->assertHeader('Retry-After');
        $this->assertDatabaseHas('security_events', ['type' => 'lockout']);
    }

    public function test_a_session_can_be_revoked_only_by_its_account_without_exposing_session_ids(): void
    {
        config(['session.driver' => 'database']);
        $user = $this->seeker();
        $other = $this->seeker();
        $session = str_repeat('r', 40);
        DB::table('sessions')->insert([
            'id' => $session, 'user_id' => $user->id, 'payload' => 'fixture', 'last_activity' => now()->timestamp,
        ]);

        Sanctum::actingAs($user);
        $list = $this->getJson(self::PREFIX.'/sessions')->assertOk()->assertDontSee($session)->assertDontSee('payload');
        $handle = $list->json('data.sessions.0.id');
        $this->assertIsString($handle);

        Sanctum::actingAs($other);
        $this->deleteJson(self::PREFIX.'/sessions/'.$handle)->assertNotFound();
        $this->assertDatabaseHas('sessions', ['id' => $session]);

        Sanctum::actingAs($user);
        $this->deleteJson(self::PREFIX.'/sessions/'.$handle)->assertNoContent();
        $this->assertDatabaseMissing('sessions', ['id' => $session]);
    }

    private function registration(): array
    {
        return [
            'first_name' => 'Asta', 'last_name' => 'Jonaitė', 'email' => 'Asta@Example.com',
            'password' => 'long secure password', 'password_confirmation' => 'long secure password',
            'preferred_locale' => 'en', 'country_code' => 'lt', 'terms_accepted' => true,
        ];
    }
}
