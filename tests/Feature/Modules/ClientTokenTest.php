<?php

namespace Tests\Feature\Modules;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class ClientTokenTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_authenticates_through_v1_and_revokes_only_its_own_token(): void
    {
        $user = $this->seeker(['password' => Hash::make('client-test-password')]);
        $sibling = $user->createToken('Another client');
        $response = $this->postJson('/api/v1/account/tokens', [
            'email' => $user->email,
            'password' => 'client-test-password',
            'device_name' => 'Desktop fixture',
        ])->assertCreated()->assertJsonPath('data.token_type', 'Bearer');
        self::assertStringContainsString('no-store', $response->headers->get('Cache-Control', ''));
        $token = $response->json('data.token');
        $record = $user->tokens()->where('name', 'Desktop fixture')->sole();
        self::assertSame(hash('sha256', explode('|', $token, 2)[1]), $record->token);
        self::assertSame($record->expires_at->toISOString(), $response->json('data.expires_at'));
        self::assertTrue($record->expires_at->isFuture());

        $this->withToken($token)->getJson('/api/v1/account/me')->assertOk()->assertJsonPath('data.id', $user->id);
        $this->withToken($token)->getJson('/api/v1/candidate/applications')->assertOk()->assertJsonCount(0, 'data');
        $this->withToken($token)->getJson('/api/v1/admin/dashboard')->assertForbidden();
        $this->withToken($token)->deleteJson('/api/v1/account/tokens/current')->assertNoContent();
        $this->assertModelMissing($record);
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/v1/account/me')->assertUnauthorized();
        Auth::forgetGuards();
        $this->withToken($sibling->plainTextToken)->getJson('/api/v1/account/me')->assertOk();
    }

    public function test_issue_validates_label_credentials_and_account_status(): void
    {
        $user = $this->seeker(['password' => Hash::make('client-test-password')]);
        $credentials = ['email' => $user->email, 'password' => 'client-test-password'];
        $this->postJson('/api/v1/account/tokens', $credentials)->assertUnprocessable()
            ->assertJsonValidationErrors('device_name');
        $this->postJson('/api/v1/account/tokens', [...$credentials, 'password' => 'wrong', 'device_name' => 'Device'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $user->forceFill(['blocked_at' => now()])->save();
        $this->postJson('/api/v1/account/tokens', [...$credentials, 'device_name' => 'Device'])->assertForbidden()
            ->assertExactJson(['message' => 'This account is suspended.']);
        self::assertFalse($user->tokens()->exists());
    }

    public function test_expired_clients_cannot_authenticate(): void
    {
        $user = $this->seeker();
        $token = $user->createToken('Expired', expiresAt: now()->subSecond());

        $this->withToken($token->plainTextToken)->getJson('/api/v1/account/me')->assertUnauthorized();
    }
}
