<?php

namespace Tests\Feature\Identity;

use App\Models\Users\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

final class TwoFactorAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private const PREFIX = '/api/v1/auth';

    private const PASSWORD = 'a long passphrase for testing';

    public function test_browser_enrollment_and_login_use_a_single_use_second_factor(): void
    {
        $this->freezeTime();
        $user = $this->seeker(['password' => Hash::make(self::PASSWORD)]);
        $credentials = ['email' => $user->email, 'password' => self::PASSWORD];
        $user->createToken('existing client', ['account:read']);

        $this->getJson(self::PREFIX.'/two-factor')->assertUnauthorized();
        $this->withHeaders($this->spaHeaders())->postJson(self::PREFIX.'/login', $credentials)->assertOk();
        $this->postJson(self::PREFIX.'/two-factor/setup', ['password' => 'different password'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $secret = $this->postJson(self::PREFIX.'/two-factor/setup', ['password' => self::PASSWORD])
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json('data.secret');
        $this->getJson(self::PREFIX.'/two-factor')->assertOk()->assertJsonPath('data.enabled', false);

        $oldCode = $this->otp($secret);
        $confirmation = $this->postJson(self::PREFIX.'/two-factor/confirm', [
            'password' => self::PASSWORD, 'two_factor_code' => $oldCode,
        ])->assertOk()->assertJsonCount(8, 'data.recovery_codes');
        $this->keepBrowserSession($confirmation);
        $backup = $confirmation->json('data.recovery_codes');
        $this->assertDatabaseCount(PersonalAccessToken::class, 0);
        $this->assertNotSame($secret, User::query()->where('id', $user->id)->first(['two_factor_secret'])?->getRawOriginal('two_factor_secret'));
        $this->assertStringNotContainsString($backup[0], User::query()->where('id', $user->id)->first(['two_factor_recovery_codes'])?->getRawOriginal('two_factor_recovery_codes'));
        $this->getJson(self::PREFIX.'/two-factor')->assertOk()->assertJsonPath('data.enabled', true)
            ->assertJsonMissingPath('data.secret')->assertJsonMissingPath('data.recovery_codes');
        $this->getJson(self::PREFIX.'/me')->assertOk()->assertJsonMissingPath('two_factor_secret');
        $this->postJson(self::PREFIX.'/logout')->assertOk();

        $this->postJson(self::PREFIX.'/login', $credentials)->assertUnprocessable()->assertJsonValidationErrors('two_factor_code');
        $this->assertGuest('web');
        $this->postJson(self::PREFIX.'/login', [...$credentials, 'two_factor_code' => $oldCode])
            ->assertUnprocessable()->assertJsonValidationErrors('two_factor_code');
        $this->travel(30)->seconds();
        $code = $this->otp($secret);
        $this->keepBrowserSession($this->postJson(self::PREFIX.'/login', [...$credentials, 'two_factor_code' => $code])->assertOk()
            ->assertJsonPath('user.id', $user->id)->assertJsonMissingPath('token'));
        $this->postJson(self::PREFIX.'/logout')->assertOk();
        $this->postJson(self::PREFIX.'/login', [...$credentials, 'two_factor_code' => $code])
            ->assertUnprocessable()->assertJsonValidationErrors('two_factor_code');
        $this->keepBrowserSession($this->postJson(self::PREFIX.'/login', [...$credentials, 'two_factor_code' => $backup[0]])->assertOk());
        $this->postJson(self::PREFIX.'/logout')->assertOk();
        $this->postJson(self::PREFIX.'/login', [...$credentials, 'two_factor_code' => $backup[0]])
            ->assertUnprocessable()->assertJsonValidationErrors('two_factor_code');
    }

    public function test_password_based_api_tokens_require_the_second_factor_and_backup_codes_can_be_replaced(): void
    {
        $this->freezeTime();
        $user = $this->seeker(['password' => Hash::make(self::PASSWORD)]);
        $credentials = ['email' => $user->email, 'password' => self::PASSWORD];
        $this->withHeaders($this->spaHeaders())->postJson(self::PREFIX.'/login', $credentials)->assertOk();
        $secret = $this->postJson(self::PREFIX.'/two-factor/setup', ['password' => self::PASSWORD])->assertOk()->json('data.secret');
        $confirmation = $this->postJson(self::PREFIX.'/two-factor/confirm', [
            'password' => self::PASSWORD, 'two_factor_code' => $this->otp($secret),
        ])->assertOk();
        $this->keepBrowserSession($confirmation);
        $backup = $confirmation->json('data.recovery_codes');
        $replacement = $this->postJson(self::PREFIX.'/two-factor/recovery-codes', [
            'password' => self::PASSWORD, 'two_factor_code' => $backup[0],
        ])->assertOk()->assertJsonCount(8, 'data.recovery_codes')->json('data.recovery_codes');
        $this->postJson(self::PREFIX.'/logout')->assertOk();

        $device = [...$credentials, 'device_name' => 'Fixture client'];
        $this->postJson(self::PREFIX.'/tokens', $device)->assertUnprocessable()->assertJsonValidationErrors('two_factor_code');
        $this->postJson('/api/v1/account/tokens', [...$device, 'two_factor_code' => $backup[1]])
            ->assertUnprocessable()->assertJsonValidationErrors('two_factor_code');
        $this->postJson('/api/login', $credentials)->assertUnprocessable()->assertJsonValidationErrors('two_factor_code');
        $this->assertDatabaseCount(PersonalAccessToken::class, 0);
        $token = $this->postJson(self::PREFIX.'/tokens', [...$device, 'two_factor_code' => $replacement[1]])
            ->assertCreated()->json('data.token');
        $this->forgetAuthentication();
        $this->flushHeaders();
        $this->withToken($token)->getJson(self::PREFIX.'/me')->assertOk()->assertJsonPath('data.id', $user->id);
        $this->forgetAuthentication();
        $this->withToken($token)->postJson(self::PREFIX.'/two-factor/setup', ['password' => self::PASSWORD])->assertForbidden();
    }

    public function test_password_reset_leaves_two_factor_required_and_attempts_are_limited(): void
    {
        $this->freezeTime();
        $user = $this->seeker(['password' => Hash::make(self::PASSWORD)]);
        $secret = (new Google2FA)->generateSecretKey();
        $user->forceFill([
            'two_factor_secret' => $secret, 'two_factor_version' => Str::random(32), 'two_factor_confirmed_at' => now(),
        ])->save();
        $token = Password::createToken($user);
        $password = 'a different long passphrase';
        $this->withHeaders($this->spaHeaders())->postJson(self::PREFIX.'/reset-password', [
            'email' => $user->email, 'token' => $token, 'password' => $password, 'password_confirmation' => $password,
        ])->assertOk();
        $this->assertTrue($user->fresh()->twoFactorEnabled());

        $credentials = ['email' => $user->email, 'password' => $password];
        foreach (range(1, 5) as $attempt) {
            $this->postJson(self::PREFIX.'/login', [...$credentials, 'two_factor_code' => 'invalid-code'])
                ->assertUnprocessable()->assertJsonValidationErrors('two_factor_code');
        }
        $this->postJson(self::PREFIX.'/login', [...$credentials, 'two_factor_code' => $this->otp($secret)])
            ->assertTooManyRequests()->assertHeader('Retry-After');
        $this->assertGuest('web');

        $this->travel(121)->seconds();
        $this->postJson(self::PREFIX.'/login', $credentials)->assertUnprocessable()->assertJsonValidationErrors('two_factor_code');
        $this->postJson(self::PREFIX.'/login', [...$credentials, 'two_factor_code' => $this->otp($secret)])->assertOk();
    }

    private function otp(string $secret): string
    {
        return (new Google2FA)->oathTotp($secret, intdiv(now()->timestamp, 30));
    }

    private function keepBrowserSession(TestResponse $response): void
    {
        $cookie = config('session.cookie');
        $this->withCredentials()->withCookie($cookie, $response->getCookie($cookie)->getValue());
        $this->forgetAuthentication();
    }
}
