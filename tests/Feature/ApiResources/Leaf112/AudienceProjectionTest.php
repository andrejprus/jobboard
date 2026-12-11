<?php

namespace Tests\Feature\ApiResources\Leaf112;

use App\Http\Resources\Candidates\CandidatePublicResource;
use App\Models\Notifications\CabinetNotification;
use App\Models\Users\CandidatePrivacyRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class AudienceProjectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_candidate_views_respect_visibility_and_preserve_list_shape(): void
    {
        $candidate = $this->seeker(['email' => 'private-candidate@example.test']);
        $candidate->careerProfile()->create(['data' => [
            'headline' => 'Fixture candidate',
            'country' => 'Lithuania',
            'country_code' => 'LT',
            'contact_email' => 'private-profile@example.test',
            'phone' => '+12025550180',
            'linkedin' => 'https://example.test/allowed',
            'about_document' => ['type' => 'doc', 'content' => []],
        ]]);
        $candidate->settings()->create(['data' => [
            'profile_audience' => 'public',
            'show_work_history' => false,
            'show_contact_to_employers' => false,
            'visible_contacts' => ['linkedin'],
        ]]);
        foreach (['public', 'employers', 'private'] as $visibility) {
            $candidate->careerEntries()->create(['type' => 'portfolio', 'data' => [
                'title' => 'Fixture '.$visibility, 'visibility' => $visibility,
            ]]);
        }
        $candidate->careerEntries()->create(['type' => 'work', 'data' => [
            'position' => 'Private role', 'starts_at' => '2024-01-01',
        ]]);

        $this->getJson('/api/v1/public/candidates/'.$candidate->id)
            ->assertOk()->assertJsonPath('data.profile.headline', 'Fixture candidate')
            ->assertJsonPath('data.country_code', 'LT')
            ->assertJsonPath('data.portfolio.0.details.visibility', 'public')
            ->assertJsonCount(1, 'data.portfolio')
            ->assertJsonCount(0, 'data.history')
            ->assertJsonMissingPath('data.email')->assertJsonMissingPath('data.contacts')
            ->assertJsonMissingPath('data.profile.contact_email');

        Sanctum::actingAs($this->employer());
        $this->getJson('/api/v1/employer/candidates/'.$candidate->id)
            ->assertOk()->assertJsonCount(2, 'data.portfolio')->assertJsonCount(0, 'data.history')
            ->assertJsonPath('data.country_code', 'LT')
            ->assertJsonPath('data.contacts.linkedin', 'https://example.test/allowed')
            ->assertJsonMissingPath('data.contacts.phone')->assertJsonMissingPath('data.email');

        $this->getJson('/api/v1/employer/candidate-search?search=Fixture')
            ->assertOk()->assertJsonPath('current_page', 1)->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $candidate->id)
            ->assertJsonPath('data.0.country_code', 'LT')
            ->assertJsonMissingPath('data.0.profile.about_document')
            ->assertJsonMissingPath('data.0.email')->assertJsonMissingPath('data.0.contacts');

        $candidate->careerProfile()->update(['data' => ['headline' => 'Fixture candidate', 'country_code' => 'LT']]);
        $this->getJson('/api/v1/public/candidates/'.$candidate->id)->assertOk()->assertJsonMissingPath('data.country_code');
    }

    public function test_public_projection_does_not_load_unavailable_relationships(): void
    {
        $candidate = $this->seeker()->unsetRelations();

        DB::enableQueryLog();
        try {
            $projection = (new CandidatePublicResource($candidate))->resolve(Request::create('/'));
            self::assertSame([], DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }

        self::assertSame([], $projection['history']);
        self::assertSame([], $projection['skills']);
        self::assertArrayNotHasKey('email', $projection);
    }

    public function test_candidate_notifications_and_privacy_requests_return_iso_dates_and_allowlisted_fields(): void
    {
        $candidate = $this->seeker();
        $other = $this->seeker();
        $createdAt = '2026-03-04 10:11:12';
        $id = CabinetNotification::query()->insertGetId([
            'user_id' => $candidate->id, 'title' => 'Fixture notification', 'message' => 'Visible',
            'created_at' => $createdAt,
        ]);
        CabinetNotification::query()->insert([
            'user_id' => $other->id, 'title' => 'Another account', 'message' => 'Hidden',
            'created_at' => $createdAt,
        ]);
        CandidatePrivacyRequest::query()->insert([
            'user_id' => $candidate->id, 'kind' => 'export', 'status' => 'pending',
            'created_at' => $createdAt, 'updated_at' => $createdAt,
        ]);
        Sanctum::actingAs($candidate);

        $this->getJson('/api/v1/candidate/notifications')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('data.0.created_at', '2026-03-04T10:11:12+00:00')
            ->assertJsonPath('data.0.read_at', null)->assertJsonMissingPath('data.0.user_id')
            ->assertJsonPath('meta.unread', 1)->assertJsonMissingPath('links');
        $this->getJson('/api/v1/candidate/privacy/requests')
            ->assertOk()->assertJsonPath('data.0.created_at', '2026-03-04T10:11:12+00:00')
            ->assertJsonPath('data.0.kind', 'export')->assertJsonPath('meta.total', 1)
            ->assertJsonMissingPath('data.0.user_id')->assertJsonMissingPath('links');
    }
}
