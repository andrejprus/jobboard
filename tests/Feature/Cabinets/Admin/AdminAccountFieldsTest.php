<?php

namespace Tests\Feature\Cabinets\Admin;

use App\Enums\Identity\AdminLevel;
use App\Models\Audit\AuditLog;
use App\Models\Users\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Password;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class AdminAccountFieldsTest extends TestCase
{
    use RefreshDatabase;

    private const USERS = '/api/v1/admin/users';

    private const NAME = ['first_name' => 'Aistė', 'last_name' => 'Jonaitė'];

    private const REASON = ['justification' => 'User requested a profile correction'];

    public function test_role_counters_ignore_role_sort_and_page_but_apply_the_same_search_and_status(): void
    {
        $this->seeker(['name' => 'UniqueTest Candidate']);
        $this->seeker(['name' => 'UniqueTest Second']);
        $this->employer(['name' => 'UniqueTest Employer', 'blocked_at' => now()]);
        $this->admin(AdminLevel::Moderator, ['name' => 'UniqueTest Moderator']);
        Sanctum::actingAs($this->admin());
        $query = self::USERS.'?search=UniqueTest&per_page=1';
        $this->getJson($query.'&role=candidate&page=2&sort=email')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.role', 'candidate')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.role_counts', ['all' => 4, 'candidate' => 2, 'employer' => 1, 'admin' => 1]);
        $this->getJson($query.'&role=admin&status=blocked')->assertOk()->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.role_counts', ['all' => 1, 'candidate' => 0, 'employer' => 1, 'admin' => 0]);
        $this->getJson($query.'&status=active')->assertOk()->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.role_counts', ['all' => 3, 'candidate' => 2, 'employer' => 0, 'admin' => 1]);
        $this->getJson(self::USERS.'?search=NothingMatches123')->assertOk()
            ->assertJsonPath('meta.role_counts', ['all' => 0, 'candidate' => 0, 'employer' => 0, 'admin' => 0]);
    }

    public function test_counts_and_derived_status_follow_role_changes_and_account_visibility(): void
    {
        $user = $this->seeker(['name' => 'CounterFixture', 'preferred_locale' => 'lt']);
        $this->seeker(['name' => 'CounterFixture deleted', 'account_deleted_at' => now(), 'blocked_at' => null]);
        Sanctum::actingAs($this->admin());
        $this->getJson(self::USERS.'?search=CounterFixture&status=blocked')->assertOk()
            ->assertJsonPath('meta.role_counts.candidate', 1)->assertJsonPath('data.0.status', 'blocked');
        $this->patchJson(self::USERS.'/'.$user->id, ['action' => 'role', 'role' => 'employer'])->assertOk();
        $this->getJson(self::USERS.'?search=CounterFixture&status=active&locale=lt')->assertOk()
            ->assertJsonPath('meta.role_counts', ['all' => 1, 'candidate' => 0, 'employer' => 1, 'admin' => 0])
            ->assertJsonPath('data.0.id', $user->id);
        $this->postJson(self::USERS.'/'.$user->id.'/profile', self::REASON)->assertNotFound();
    }

    public function test_profile_validation_preserves_existing_values_and_rejects_malformed_or_hidden_fields(): void
    {
        $user = $this->seeker();
        $user->careerProfile()->create(['data' => [
            'avatar_path' => 'private.jpg', 'cover_file' => 'private.png',
            'preferences' => ['currency' => 'EUR', 'desired_salary' => '123.40', 'legacy_private' => 'private'],
        ]]);
        $url = self::USERS.'/'.$user->id;
        Sanctum::actingAs($this->admin());
        $this->getJson($url)->assertOk()->assertJsonMissingPath('data.profile.cover_file')
            ->assertJsonMissingPath('data.profile.avatar_path')->assertJsonMissingPath('data.profile.preferences.legacy_private');
        $this->putJson($url, [...self::NAME, 'profile' => ['preferences' => ['minimum_salary' => '123.456']]])
            ->assertUnprocessable()->assertJsonValidationErrors('profile.preferences.minimum_salary');
        $this->putJson($url, [...self::NAME, 'profile' => ['preferences' => ['currency' => 'JPY']]])
            ->assertUnprocessable()->assertJsonValidationErrors('profile.preferences.desired_salary');
        $this->putJson($url, [...self::NAME, 'profile' => ['preferences' => ['unknown' => 'no']]])->assertUnprocessable();
        $this->putJson($url, [...self::NAME, 'profile' => ['headline' => [], 'technologies' => [[]]]])->assertUnprocessable();
        $this->putJson($url, [...self::NAME, 'profile' => ['avatar_path' => 'unsafe']])->assertUnprocessable();
        $this->putJson($url, [...self::NAME, 'profile' => [
            'about_document' => ['type' => 'doc', 'content' => [[
                'type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Profile summary']],
            ]]],
            'preferences' => ['minimum_salary' => '123.00'],
        ]])->assertOk()->assertJsonPath('data.profile.about', 'Profile summary')
            ->assertJsonPath('data.profile.preferences.desired_salary', '123.40');
        $this->assertSame('private.jpg', $user->careerProfile->data['avatar_path']);
        $this->assertSame('private', $user->careerProfile->data['preferences']['legacy_private']);
    }

    public function test_identity_and_candidate_profile_round_trip_without_exposing_contacts_or_overwriting_omitted_data(): void
    {
        $region = $this->geographicRegion('LT', 'LT-FLD', 'Region');
        $city = $this->geographicCity($region, 'Town');
        Sanctum::actingAs($this->admin());
        $id = $this->postJson(self::USERS, [
            ...self::NAME, 'role' => 'candidate', 'email' => 'account@example.test',
            'preferred_locale' => 'lt', 'country_code' => 'lt',
            'profile' => [
                'region_id' => $region->id, 'city_id' => $city->id,
                'headline' => 'Researcher', 'contact_email' => 'personal@example.test',
                'phone' => '+37060000001', 'experience_years' => 2,
                'technologies' => ['Vue'], 'preferences' => ['travel' => true, 'schedule' => 'Morning'],
            ],
        ])->assertCreated()->assertJsonPath('data.profile.headline', 'Researcher')
            ->assertJsonPath('data.profile.region_id', $region->id)
            ->assertJsonMissingPath('data.profile.phone')->assertJsonMissingPath('data.profile.contact_email')
            ->json('data.id');
        $url = self::USERS.'/'.$id;
        $update = [
            ...self::NAME, 'last_name' => 'Petraitė', 'preferred_locale' => 'en',
            'profile' => ['preferences' => ['travel' => false], 'about' => 'Introduction', 'experience_years' => 0],
        ];
        $this->putJson($url, $update)->assertOk()->assertJsonPath('data.preferred_locale', 'en');
        $this->getJson($url)->assertOk()->assertJsonPath('data.profile.preferences.travel', false)
            ->assertJsonPath('data.profile.preferences.schedule', 'Morning')->assertJsonPath('data.profile.about', 'Introduction')
            ->assertJsonPath('data.profile.experience_years', 0)->assertJsonPath('data.profile.technologies', ['Vue'])
            ->assertJsonPath('data.profile.city_id', $city->id)->assertJsonPath('data.country_code', 'LT')
            ->assertJsonPath('data.locale', 'en')->assertJsonMissingPath('data.profile.contact_email')
            ->assertJsonMissingPath('data.profile.phone');
        $this->getJson(self::USERS.'?search=account@example.test')->assertOk()
            ->assertJsonPath('data.0.last_name', 'Petraitė')->assertJsonMissingPath('data.0.profile');
        $user = User::query()->findOrFail($id);
        $this->assertSame('Petraitė', $user->careerProfile->data['last_name']);
        $this->assertSame('Town', $user->careerProfile->data['city']);
        $this->postJson($url.'/profile', [])->assertUnprocessable();
        $this->postJson($url.'/profile', self::REASON)->assertOk()->assertJsonPath('data.phone', '+37060000001')
            ->assertJsonPath('data.contact_email', 'personal@example.test')->assertJsonMissingPath('data.about');
        $contacts = [...self::NAME, 'profile' => ['phone' => '+37060000002', 'contact_email' => null]];
        $this->putJson($url, $contacts)->assertUnprocessable()->assertJsonValidationErrors('justification');
        $this->putJson($url, [...$contacts, ...self::REASON])->assertOk()->assertJsonMissingPath('data.profile.phone');
        $this->postJson($url.'/profile', self::REASON)->assertOk()->assertJsonPath('data.phone', '+37060000002')
            ->assertJsonPath('data.contact_email', null);
        $this->assertStringNotContainsString('3706000', AuditLog::query()->get()->toJson());
        $this->assertStringNotContainsString('example.test', AuditLog::query()->get()->toJson());
        $this->putJson($url, [...self::NAME, 'country_code' => null])->assertOk()
            ->assertJsonPath('data.profile.city_id', null)->assertJsonPath('data.profile.region_id', null);
        $this->assertNull($user->refresh()->country_code);
        $this->assertNull($user->careerProfile->data['city']);
    }

    public function test_email_change_revokes_stale_logins_and_reset_links_and_does_not_grant_consent(): void
    {
        $user = $this->employer(['email' => 'previous@example.test', 'email_verified_at' => now(), 'marketing_opt_in' => true]);
        $url = self::USERS.'/'.$user->id;
        $user->createToken('fixture');
        $reset = Password::createToken($user);
        Sanctum::actingAs($this->admin());
        $this->putJson($url, [...self::NAME, 'email' => 'changed@Example.test', 'preferred_locale' => 'lt', 'country_code' => 'lt'])
            ->assertOk()->assertJsonPath('data.email', 'changed@example.test')->assertJsonPath('data.email_verified', false)
            ->assertJsonPath('data.preferred_locale', 'lt')->assertJsonPath('data.country_code', 'LT')
            ->assertJsonMissingPath('data.password')->assertJsonMissingPath('data.profile');
        $this->assertNotEmpty($this->getJson($url)->assertOk()->json('data.country'));
        $this->assertFalse(Password::tokenExists($user, $reset));
        $this->assertFalse($user->refresh()->tokens()->exists());
        $this->assertFalse($user->marketing_opt_in);
        $this->assertFalse($user->careerProfile()->exists());
        $user->forceFill(['email_verified_at' => now()])->save();
        $user->createToken('repeat');
        $this->putJson($url, [...self::NAME, 'email' => 'CHANGED@example.test'])->assertOk()->assertJsonPath('data.email_verified', true);
        $this->assertTrue($user->tokens()->exists());
    }

    public function test_invalid_writes_and_wrong_audiences_cannot_change_identity_or_read_private_fields(): void
    {
        $user = $this->seeker(['email' => 'original@example.test']);
        $employer = $this->employer(['email' => 'taken@example.test']);
        $owner = $this->admin();
        $moderator = $this->admin(AdminLevel::Moderator);
        $user->careerProfile()->create(['data' => ['phone' => '+37060000001', 'headline' => 'Personal']]);
        $url = self::USERS.'/'.$user->id;
        Sanctum::actingAs($moderator);
        $this->getJson($url)->assertOk()->assertJsonMissingPath('data.profile');
        $this->putJson($url, self::NAME)->assertForbidden();
        $this->postJson($url.'/profile', self::REASON)->assertForbidden();
        Sanctum::actingAs($owner);
        $this->putJson($url, [...self::NAME, 'email' => 'Taken@EXAMPLE.test', 'preferred_locale' => 'invalid-code'])
            ->assertUnprocessable()->assertJsonValidationErrors(['email', 'preferred_locale']);
        $this->putJson($url, [...self::NAME, 'email' => 'new@example.test', 'profile' => ['city_id' => 123456]])
            ->assertUnprocessable();
        $this->putJson($url, [...self::NAME, 'profile' => ['profile_visibility' => true]])->assertUnprocessable();
        $this->putJson($url, [...self::NAME, 'profile' => ['profession_code' => 'missing']])
            ->assertUnprocessable()->assertJsonValidationErrors('profile.profession_code');
        $this->putJson($url, [...self::NAME, 'profile' => ['preferences' => ['category_ids' => [999999]]]])
            ->assertUnprocessable()->assertJsonValidationErrors('profile.preferences.category_ids.0');
        $this->putJson($url, [...self::NAME, 'password' => 'secret', 'marketing_opt_in' => true, 'is_admin' => true, 'role' => 'admin'])
            ->assertUnprocessable()->assertJsonValidationErrors(['is_admin', 'password', 'role', 'marketing_opt_in']);
        $this->assertSame('original@example.test', $user->refresh()->email);
        $this->assertSame('Personal', $user->careerProfile->data['headline']);
        $this->putJson(self::USERS.'/'.$employer->id, [...self::NAME, 'profile' => ['headline' => 'Invalid']])->assertUnprocessable();
        $this->putJson(self::USERS.'/'.$owner->id, [...self::NAME, ...self::REASON])->assertForbidden();
        $this->putJson(self::USERS.'/'.$moderator->id, self::NAME)->assertForbidden();
        $this->putJson(self::USERS.'/'.$moderator->id, [...self::NAME, ...self::REASON, 'preferred_locale' => 'lt'])
            ->assertOk()->assertJsonPath('data.first_name', 'Aistė')->assertJsonPath('data.admin_level', 'moderator');
    }
}
