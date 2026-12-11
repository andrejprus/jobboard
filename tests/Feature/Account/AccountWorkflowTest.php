<?php

namespace Tests\Feature\Account;

use App\Models\Companies\CompanyProfile;
use App\Models\ContentManagement\EditorialPublication;
use App\Models\Security\SecurityEvent;
use App\Models\Users\DatabaseSession;
use App\Models\Users\User;
use App\Notifications\Identity\ResetPasswordMail;
use App\Notifications\Identity\VerifyEmailMail;
use App\Support\Identity\AccountEmail;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AccountWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private const PREFIX = '/api/v1/account';

    public function test_email_lookup_preserves_exact_spelling_precedence_and_literal_characters(): void
    {
        $legacy = $this->seeker(['email' => 'Legacy%_User@Example.com']);
        $exact = $this->seeker(['email' => 'legacy%_user@example.com']);
        $this->seeker(['email' => 'legacyzzuser@example.com']);

        self::assertSame($exact->id, AccountEmail::query('legacy%_user@example.com')->first()->id);
        self::assertSame($legacy->id, AccountEmail::query('LEGACY%_USER@EXAMPLE.COM')->first()->id);
        self::assertSame(2, AccountEmail::query('Legacy%_User@example.com')->count());
        self::assertFalse(AccountEmail::query('legacy%user@example.com')->exists());
    }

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
        $this->assertDatabaseCount(PersonalAccessToken::class, 0);
        Notification::assertSentTo($user, VerifyEmailMail::class);
    }

    public function test_employer_registration_creates_an_owned_company_and_requires_business_details(): void
    {
        Notification::fake();
        $headers = $this->spaHeaders();
        $payload = $this->registration();
        $this->withHeaders($headers)->postJson(self::PREFIX.'/register/employer', $payload)->assertUnprocessable()
            ->assertJsonValidationErrors(['company_name', 'company_country']);

        $response = $this->withHeaders($headers)->postJson(self::PREFIX.'/register/employer', [
            ...$payload,
            'company_name' => 'Fixture Works', 'company_country' => 'LT',
            'company_registration_number' => 'REG-01234', 'phone' => '+37060000000', 'marketing_consent' => true,
            'work_email' => 'jobs@fixture-works.example',
        ])->assertCreated()->assertJsonPath('user.cabinet', 'employer')->assertJsonPath('user.company.name', 'Fixture Works')
            ->assertJsonPath('user.email', 'asta@example.com');

        $this->assertDatabaseHas(CompanyProfile::class, [
            'company_id' => $response->json('user.company.id'), 'registration_number' => 'REG-01234',
            'email' => 'jobs@fixture-works.example', 'phone' => '+37060000000',
        ]);
        $this->assertDatabaseHas(User::class, ['id' => $response->json('user.id'), 'marketing_opt_in' => true]);
    }

    public function test_employer_registration_can_omit_registration_number_and_work_email(): void
    {
        Notification::fake();
        $response = $this->withHeaders($this->spaHeaders())->postJson(self::PREFIX.'/register/employer', [
            ...$this->registration(), 'company_name' => 'New company', 'company_country' => 'LT',
        ])->assertCreated();

        $this->assertDatabaseHas(CompanyProfile::class, [
            'company_id' => $response->json('user.company.id'), 'registration_number' => null, 'email' => null, 'phone' => null,
        ]);
    }

    public function test_registration_stores_only_the_current_published_terms_and_allows_an_empty_candidate_country(): void
    {
        Notification::fake();
        $headers = $this->spaHeaders();
        $registration = $this->registration();
        unset($registration['country_code']);
        $route = '/api/v1/auth/register/candidate';
        EditorialPublication::query()->insert([
            'slug' => 'terms', 'locale' => 'en', 'title' => 'Fixture terms', 'body' => 'The first test revision.',
            'published_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $old = $this->getJson('/api/v1/public/content/terms?locale=en')->assertOk()->json('data.version');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', $old ?? '');
        $this->withHeaders($headers)->postJson($route, $registration)
            ->assertUnprocessable()->assertJsonValidationErrors('terms_accepted');

        EditorialPublication::query()->where(['slug' => 'terms', 'locale' => 'en'])->update(['body' => 'The second test revision.']);
        $this->withHeaders($headers)->postJson($route, [...$registration, 'terms_version' => $old])
            ->assertUnprocessable()->assertJsonValidationErrors('terms_accepted');
        $this->assertDatabaseCount(User::class, 0);

        $latest = $this->getJson('/api/v1/public/content/terms?locale=en')->assertOk()->json('data.version');
        $response = $this->withHeaders($headers)->postJson($route, [...$registration, 'terms_version' => $latest])->assertCreated();
        $this->assertDatabaseHas(User::class, [
            'id' => $response->json('user.id'), 'country_code' => null, 'terms_version' => $latest, 'marketing_opt_in' => false,
        ]);
    }

    public function test_configured_breach_check_rejects_a_compromised_passphrase(): void
    {
        config(['identity.check_compromised_passwords' => true]);
        $this->mock(UncompromisedVerifier::class)
            ->shouldReceive('verify')->once()->with(['value' => 'only words in this phrase', 'threshold' => 0])->andReturn(false);
        $this->withHeaders($this->spaHeaders())->postJson(self::PREFIX.'/register/candidate', [
            ...$this->registration(), 'password' => 'only words in this phrase', 'password_confirmation' => 'only words in this phrase',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertDatabaseCount(User::class, 0);
    }

    public function test_registration_rejects_case_insensitive_duplicate_emails_and_oversize_password_bytes(): void
    {
        Notification::fake();
        $this->seeker(['email' => 'asta@example.com']);
        $oversize = str_repeat('ž', 37);
        $this->withHeaders($this->spaHeaders())->postJson(self::PREFIX.'/register/candidate', [
            ...$this->registration(),
            'password' => $oversize,
            'password_confirmation' => $oversize,
        ])->assertUnprocessable()->assertJsonValidationErrors(['email', 'password']);

        $this->assertDatabaseCount(User::class, 1);
        Notification::assertNothingSent();
    }

    public function test_browser_login_preserves_existing_credentials_and_does_not_issue_a_bearer_token(): void
    {
        $user = $this->seeker(['email' => 'Existing@Example.com', 'password' => 'password']);
        $credentials = ['email' => 'existing@example.com', 'password' => 'password'];
        $this->postJson(self::PREFIX.'/login', $credentials)->assertStatus(419);
        $this->withHeaders($this->spaHeaders())->postJson(self::PREFIX.'/login', $credentials)
            ->assertOk()->assertJsonPath('user.id', $user->id)->assertJsonMissingPath('token');

        $this->assertAuthenticatedAs($user, 'web');
        $this->assertDatabaseCount(PersonalAccessToken::class, 0);

        $this->postJson(self::PREFIX.'/logout')->assertOk();
        $this->assertGuest('web');
    }

    public function test_verification_link_requires_its_signature_and_confirms_only_the_named_account(): void
    {
        $this->withoutVite();

        $user = User::factory()->unverified()->create();
        $other = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(30), [
            'id' => $user->id, 'hash' => sha1($user->email),
        ], absolute: false);
        $this->get($url.'&changed=1')->assertForbidden();
        $this->assertNull($user->fresh()->email_verified_at);

        $this->get('/email/verified')->assertOk()->assertDontSee('name="email-verification"', escape: false);
        $this->get($url)->assertRedirect('/email/verified')->assertSessionHas('identity_email_verified', true);
        $this->get('/email/verified')->assertOk()->assertSee('name="email-verification"', escape: false)->assertHeader('Referrer-Policy', 'no-referrer');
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
        DatabaseSession::query()->insert([
            'id' => str_repeat('s', 40), 'user_id' => $user->id, 'payload' => 'fixture', 'last_activity' => now()->timestamp,
        ]);

        $known = $this->postJson(self::PREFIX.'/forgot-password', ['email' => $user->email])->assertOk()->json();
        $this->postJson(self::PREFIX.'/forgot-password', ['email' => 'absent@example.com'])->assertOk()->assertExactJson($known);
        $notification = Notification::sent($user, ResetPasswordMail::class)->first();
        $token = $notification->token;
        $mail = $notification->toMail($user);
        $this->assertSame(
            rtrim(config('app.frontend_url'), '/').route('password.reset', ['token' => $token, 'email' => $user->email], absolute: false),
            $mail->actionUrl,
        );
        $update = [
            'email' => $user->email, 'token' => $token, 'password' => 'a new long password',
            'password_confirmation' => 'a new long password',
        ];
        $this->postJson(self::PREFIX.'/reset-password', $update)->assertOk();
        $this->assertTrue(Hash::check($update['password'], $user->fresh()->password));
        $this->assertDatabaseMissing(DatabaseSession::class, ['user_id' => $user->id]);
        $this->assertDatabaseCount(PersonalAccessToken::class, 0);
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
        $this->assertDatabaseHas(SecurityEvent::class, ['type' => 'lockout']);
    }

    public function test_one_source_cannot_bypass_the_login_limit_by_rotating_email_addresses(): void
    {
        foreach (range(1, 30) as $attempt) {
            $this->postJson('/api/login', ['email' => "absent-{$attempt}@example.com", 'password' => 'incorrect'])
                ->assertUnprocessable();
        }

        $this->postJson('/api/login', ['email' => 'next@example.com', 'password' => 'incorrect'])->assertTooManyRequests();
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.9'])
            ->postJson('/api/login', ['email' => 'next@example.com', 'password' => 'incorrect'])->assertUnprocessable();
    }

    public function test_a_session_can_be_revoked_only_by_its_account_without_exposing_session_ids(): void
    {
        config(['session.driver' => 'database']);
        $user = $this->seeker();
        $other = $this->seeker();
        $session = str_repeat('r', 40);
        DatabaseSession::query()->insert([
            'id' => $session, 'user_id' => $user->id, 'payload' => 'fixture', 'last_activity' => now()->timestamp,
        ]);

        Sanctum::actingAs($user);
        $list = $this->getJson(self::PREFIX.'/sessions')->assertOk()->assertDontSee($session)->assertDontSee('payload');
        $handle = $list->json('data.sessions.0.id');
        $this->assertIsString($handle);

        Sanctum::actingAs($other);
        $this->deleteJson(self::PREFIX.'/sessions/'.$handle)->assertNotFound();
        $this->assertDatabaseHas(DatabaseSession::class, ['id' => $session]);

        Sanctum::actingAs($user);
        $this->deleteJson(self::PREFIX.'/sessions/'.$handle)->assertNoContent();
        $this->assertDatabaseMissing(DatabaseSession::class, ['id' => $session]);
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
