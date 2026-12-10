<?php

namespace Tests\Feature\VersionedApi;

use App\Models\Jobs\JobListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ApiResponseContractTest extends TestCase
{
    private const MEDIA_TYPE = 'application/vnd.jobboard.v1+json';

    use RefreshDatabase;

    public function test_it_negotiates_the_envelope_without_changing_the_existing_representation(): void
    {
        JobListing::factory()->create();

        $this->getJson('/api/v1/public/jobs?page=1')
            ->assertOk()->assertHeader('X-API-Version', '1')->assertJsonPath('meta.per_page', 10);

        $this->getJson('/api/v1/public/jobs?page=1', ['Accept' => self::MEDIA_TYPE])
            ->assertOk()->assertHeader('Content-Type', self::MEDIA_TYPE)
            ->assertJsonStructure(['data', 'meta' => ['pagination' => ['current_page', 'per_page', 'last_page', 'total']], 'links'])
            ->assertJsonPath('meta.pagination.per_page', 10)
            ->assertJsonMissingPath('meta.per_page');

        $this->getJson('/api/jobs', ['Accept' => self::MEDIA_TYPE])
            ->assertOk()->assertHeader('Content-Type', 'application/json')->assertHeaderMissing('X-API-Version');
    }

    public function test_it_preserves_validation_details_and_assigns_stable_codes_to_framework_errors(): void
    {
        $this->getJson('/api/v1/public/jobs?page=0')->assertUnprocessable()
            ->assertHeader('X-Error-Code', 'validation_failed')->assertJsonValidationErrors('page');

        $this->getJson('/api/v1/public/jobs?page=0', ['Accept' => self::MEDIA_TYPE])
            ->assertUnprocessable()->assertHeader('Content-Type', self::MEDIA_TYPE)
            ->assertJsonPath('error.code', 'validation_failed')->assertJsonStructure(['error' => ['message', 'details' => ['page']]]);

        $this->getJson('/api/v1/example-not-found', ['Accept' => self::MEDIA_TYPE, 'Accept-Language' => 'ru'])
            ->assertNotFound()->assertHeader('X-API-Version', '1')->assertHeader('X-Error-Code', 'not_found')
            ->assertHeader('Content-Language', 'ru')->assertJsonPath('error.message', __('api_errors.not_found', locale: 'ru'));
    }

    public function test_account_block_message_uses_the_requested_language(): void
    {
        $blocked = $this->seeker(['blocked_at' => now(), 'password' => 'contract-fixture-password']);
        $this->postJson('/api/v1/auth/tokens', [
            'email' => $blocked->email, 'password' => 'contract-fixture-password', 'device_name' => 'Fixture',
        ], ['Accept' => self::MEDIA_TYPE, 'Accept-Language' => 'ru'])
            ->assertForbidden()->assertHeader('X-Error-Code', 'account_suspended')
            ->assertJsonPath('error.message', __('api_errors.account_suspended', locale: 'ru'));
    }
}
