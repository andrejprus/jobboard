<?php

namespace Tests\Feature\Settings;

use App\Models\CandidateProfiles\Profile;
use App\Models\Settings\PlatformSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class CandidateHeadlineSettingTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_headline_limit_is_shared_by_the_editor_and_server_without_truncating_existing_profiles(): void
    {
        $candidate = $this->seeker();
        $profile = '/api/v1/candidate/profile';
        $adminSettings = '/api/v1/admin/settings';
        $legacy = str_repeat('ž', 120);
        $allowed = str_repeat('🚲', 100);

        Sanctum::actingAs($candidate);
        $this->patchJson($adminSettings, ['candidate_headline_max' => 100])->assertForbidden();
        $this->patchJson($profile, ['headline' => $legacy])->assertOk()
            ->assertJsonPath('data.field_limits.headline', 150);

        Sanctum::actingAs($this->admin());
        foreach ([19, 151] as $limit) {
            $this->patchJson($adminSettings, ['candidate_headline_max' => $limit])
                ->assertUnprocessable()->assertJsonValidationErrors(['candidate_headline_max']);
        }
        $this->patchJson($adminSettings, ['candidate_headline_max' => 100])->assertOk()
            ->assertJsonPath('data.candidate_headline_max', 100);
        $this->getJson('/api/v1/public/settings')->assertOk()->assertJsonMissingPath('data.candidate_headline_max');

        Sanctum::actingAs($candidate);
        $this->getJson($profile)->assertOk()
            ->assertJsonPath('data.field_limits.headline', 100)
            ->assertJsonPath('data.profile.headline', $legacy);
        $this->patchJson($profile, ['qualification' => 'Engineer'])->assertOk()
            ->assertJsonPath('data.profile.headline', $legacy);
        $this->patchJson($profile, ['headline' => $allowed.'b'])->assertUnprocessable()->assertJsonValidationErrors(['headline']);
        $this->patchJson($profile, ['headline' => $allowed])->assertOk()->assertJsonPath('data.profile.headline', $allowed);
        $this->assertSame($allowed, Profile::query()->where('user_id', $candidate->id)->firstOrFail()->data['headline']);
        $this->getJson($profile)->assertOk()->assertJsonPath('data.profile.headline', $allowed);
    }

    public function test_invalid_stored_limit_uses_the_canonical_default(): void
    {
        PlatformSetting::query()->insert(['key' => 'candidate_headline_max', 'value' => '999']);
        Sanctum::actingAs($this->seeker());

        $this->getJson('/api/v1/candidate/profile')->assertOk()->assertJsonPath('data.field_limits.headline', 150);
        $this->patchJson('/api/v1/candidate/profile', ['headline' => str_repeat('a', 151)])
            ->assertUnprocessable()->assertJsonValidationErrors(['headline']);
    }
}
