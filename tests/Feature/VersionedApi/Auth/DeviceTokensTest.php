<?php

namespace Tests\Feature\VersionedApi\Auth;

use App\Enums\Identity\AdminLevel;
use App\Models\Users\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

final class DeviceTokensTest extends TestCase
{
    use RefreshDatabase;

    public function test_issuance_is_stateless_even_with_spa_origin_and_defaults_to_read_only(): void
    {
        $user = $this->seeker(['password' => 'device-fixture-password']);
        $issued = $this->withHeaders($this->spaHeaders())->issue($user)->assertCreated()
            ->assertCookieMissing(config('session.cookie'))->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.abilities', ['account:read', 'candidate:read']);
        $record = $user->tokens()->sole();
        self::assertSame(['account:read', 'candidate:read'], $record->abilities);
        self::assertSame($record->expires_at->toISOString(), $issued->json('data.expires_at'));
        self::assertTrue($record->expires_at->isFuture());
        self::assertStringContainsString('no-store', $issued->headers->get('Cache-Control', ''));
        self::assertSame(hash('sha256', explode('|', $issued->json('data.token'), 2)[1]), $record->token);

        $this->flushHeaders();
        $this->forgetAuthentication();
        $this->withToken($issued->json('data.token'));
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.id', $user->id);
        $this->getJson('/api/v1/candidate/applications')->assertOk();
        $this->putJson('/api/v1/candidate/favorites/1')->assertForbidden();
        $this->postJson('/api/profile/skills', ['skills' => []])->assertForbidden();
        $this->getJson('/api/v1/employer/jobs')->assertForbidden();
        $this->getJson('/api/v1/account/sessions')->assertForbidden();
        $this->deleteJson('/api/v1/auth/tokens/current')->assertNoContent();
        $this->assertModelMissing($record);
        $this->forgetAuthentication();
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_issuer_rejects_malformed_scopes_and_scopes_from_another_cabinet(): void
    {
        $user = $this->seeker(['password' => 'device-fixture-password']);

        foreach ([
            [['*'], 'abilities.0'],
            [['account:read', 'account:read'], 'abilities.0'],
            [['custom' => 'account:read'], 'abilities'],
            [[], 'abilities'],
        ] as [$abilities, $error]) {
            $this->issue($user, ['abilities' => $abilities])->assertUnprocessable()->assertJsonValidationErrors($error);
        }
        $this->issue($user, ['abilities' => ['candidate:read', 'employer:write']])->assertForbidden();
        $this->assertDatabaseCount(PersonalAccessToken::class, 0);
    }

    public function test_explicit_write_ability_allows_mutation_but_does_not_add_read_access(): void
    {
        $user = $this->seeker(['password' => 'device-fixture-password']);
        $issued = $this->issue($user, ['abilities' => ['candidate:write']])->assertCreated()
            ->assertJsonPath('data.abilities', ['candidate:write']);
        $this->forgetAuthentication();
        $this->withToken($issued->json('data.token'));
        $this->getJson('/api/user')->assertForbidden();
        $this->getJson('/api/v1/candidate/applications')->assertForbidden();
        $this->postJson('/api/profile/skills', ['skills' => []])->assertOk();
    }

    public function test_admin_scope_cannot_elevate_a_moderator_to_technical_administrator(): void
    {
        $user = $this->admin(AdminLevel::Moderator, ['password' => 'device-fixture-password']);
        $issued = $this->issue($user)->assertCreated()->assertJsonPath('data.abilities', ['account:read', 'admin:read']);

        $this->withToken($issued->json('data.token'))->getJson('/api/v1/admin/dashboard')->assertOk();
        $this->getJson('/api/v1/admin/monitoring')->assertForbidden();
    }

    public function test_scoped_device_token_expires_after_thirty_days(): void
    {
        $this->freezeSecond();
        $user = $this->seeker(['password' => 'device-fixture-password']);
        $issued = $this->issue($user)->assertCreated()
            ->assertJsonPath('data.expires_at', now()->addDays(30)->toISOString());
        $this->travel(31)->days();

        $this->withToken($issued->json('data.token'))->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_browser_can_list_and_revoke_only_own_tokens_without_secrets(): void
    {
        $user = $this->seeker(['password' => 'device-fixture-password']);
        $first = $user->createToken('First fixture', ['candidate:read']);
        $second = $user->createToken('Second fixture', ['account:read']);
        $another = $this->seeker()->createToken('Another account');

        $this->withHeaders($this->spaHeaders())->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'device-fixture-password',
        ])->assertOk();

        $listing = $this->getJson('/api/v1/auth/tokens?per_page=1')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $second->accessToken->id)
            ->assertJsonPath('data.0.name', 'Second fixture')
            ->assertJsonPath('data.0.abilities', ['account:read'])
            ->assertJsonMissingPath('data.0.token')->assertJsonMissingPath('data.0.tokenable_id');
        self::assertStringContainsString('no-store', $listing->headers->get('Cache-Control', ''));
        self::assertStringNotContainsString($second->accessToken->token, $listing->getContent());
        $this->getJson('/api/v1/auth/tokens?page=2&per_page=1')
            ->assertOk()->assertJsonPath('data.0.id', $first->accessToken->id);
        $this->getJson('/api/v1/auth/tokens?per_page=1000')->assertUnprocessable();
        $this->deleteJson('/api/v1/auth/tokens/'.$another->accessToken->id)->assertNotFound();
        $this->deleteJson('/api/v1/auth/tokens/current')->assertForbidden();
        $this->deleteJson('/api/v1/auth/tokens/'.$second->accessToken->id)->assertNoContent();
        $this->assertModelMissing($second->accessToken);
        $this->assertModelExists($first->accessToken);
        $this->assertModelExists($another->accessToken);
    }

    public function test_an_existing_wildcard_token_remains_compatible_on_legacy_routes(): void
    {
        $user = $this->seeker();
        $issued = $user->createToken('Previous client');
        $this->withToken($issued->plainTextToken);

        $this->getJson('/api/v1/account/me')->assertOk()->assertJsonPath('data.id', $user->id);
        $this->getJson('/api/v1/candidate/applications')->assertOk();
        $this->postJson('/api/profile/skills', ['skills' => []])->assertOk();
        $this->deleteJson('/api/v1/account/tokens/current')->assertNoContent();
    }

    private function issue(User $user, array $overrides = []): TestResponse
    {
        return $this->postJson('/api/v1/auth/tokens', [
            'email' => $user->email,
            'password' => 'device-fixture-password',
            'device_name' => 'Mobile fixture',
            ...$overrides,
        ]);
    }
}
