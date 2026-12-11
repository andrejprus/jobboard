<?php

namespace Tests\Feature\Cabinets\Employer;

use App\Models\Applications\Application;
use App\Models\AtsPipeline\RecruitmentCase;
use App\Models\AtsPipeline\RecruitmentStageTransition;
use App\Models\JobOffers\RecruitmentOffer;
use App\Models\Jobs\JobListing;
use App\Models\Notifications\CabinetNotification;
use App\Models\Users\CandidatePrivacyRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OfferWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_version_is_private_until_sent_and_only_the_applicant_can_accept_it(): void
    {
        $owner = $this->employer();
        $candidate = $this->seeker();
        $job = JobListing::factory()->for($owner->company)->create(['status' => 'active']);
        $application = Application::factory()->for($job, 'job')->for($candidate)->create();
        $employerUrl = "/api/v1/employer/applications/{$application->id}/offers";
        $candidateUrl = "/api/v1/candidate/applications/{$application->id}/offers";
        $input = ['title' => 'Engineer', 'terms' => 'Full-time employment', 'expires_on' => now()->addWeek()->toDateString()];

        Sanctum::actingAs($owner);
        $offerId = $this->postJson($employerUrl, $input)->assertCreated()
            ->assertJsonPath('data.status', 'draft')->assertJsonPath('data.version', 1)->json('data.id');
        $this->postJson("$employerUrl/$offerId/actions", ['action' => 'send', 'revision' => 1])->assertConflict();
        $this->patchJson("$employerUrl/$offerId", [...$input, 'terms' => 'Permanent full-time employment', 'revision' => 1])
            ->assertOk()->assertJsonPath('data.revision', 2);
        $this->patchJson("$employerUrl/$offerId", [...$input, 'revision' => 1])->assertConflict();

        Sanctum::actingAs($candidate);
        $this->getJson($candidateUrl)->assertOk()->assertJsonCount(0, 'data');
        $this->postJson("$candidateUrl/$offerId/response", ['response' => 'accept'])->assertNotFound();

        Sanctum::actingAs($owner);
        foreach (['submit' => 'pending', 'approve' => 'approved', 'send' => 'sent'] as $action => $status) {
            $revision = $this->postJson("$employerUrl/$offerId/actions", ['action' => $action, 'revision' => $revision ?? 2])
                ->assertOk()->assertJsonPath('data.status', $status)->json('data.revision');
        }
        $this->patchJson("$employerUrl/$offerId", [...$input, 'revision' => $revision])->assertConflict();

        Sanctum::actingAs($this->employer());
        $this->getJson($employerUrl)->assertNotFound();
        Sanctum::actingAs($this->seeker());
        $this->getJson($candidateUrl)->assertNotFound();
        $this->postJson("$candidateUrl/$offerId/response", ['response' => 'accept'])->assertNotFound();

        Sanctum::actingAs($candidate);
        $this->getJson($candidateUrl)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.terms', 'Permanent full-time employment')
            ->assertJsonMissingPath('data.0.revision');
        $this->postJson("$candidateUrl/$offerId/response", ['response' => 'accept'])->assertOk()
            ->assertJsonPath('data.status', 'accepted');
        $this->postJson("$candidateUrl/$offerId/response", ['response' => 'accept'])->assertOk();
        $this->postJson("$candidateUrl/$offerId/response", ['response' => 'decline'])->assertConflict();
        $this->assertDatabaseHas(RecruitmentCase::class, ['application_id' => $application->id, 'public_status' => 'offer_accepted']);
        $this->assertSame(1, RecruitmentStageTransition::query()->where([
            'application_id' => $application->id, 'public_status' => 'offer_accepted',
        ])->count());
    }

    public function test_permissions_and_job_assignments_apply_to_offers_and_the_activity_feed(): void
    {
        $owner = $this->employer();
        $recruiter = $this->employerWithoutCompany();
        $interviewer = $this->employerWithoutCompany();
        $candidate = $this->seeker();
        $job = JobListing::factory()->for($owner->company)->create();
        $application = Application::factory()->for($job, 'job')->for($candidate)->create();
        $other = Application::factory()->for(JobListing::factory()->for($owner->company), 'job')->create();
        $base = "/api/v1/employer/applications/{$application->id}";
        $url = "$base/offers";
        $input = ['title' => 'Engineer', 'terms' => 'Standard terms', 'expires_on' => now()->addWeek()->toDateString()];

        foreach (['recruiter' => $recruiter, 'interviewer' => $interviewer] as $role => $member) {
            Sanctum::actingAs($owner);
            $token = $this->postJson('/api/v1/employer/team', [
                'email' => $member->email, 'role' => $role, 'job_ids' => [$job->id],
            ])->assertCreated()->json('data.token');
            Sanctum::actingAs($member);
            $this->postJson('/api/v1/employer/team/invitations/accept', ['token' => $token])->assertCreated();
        }

        Sanctum::actingAs($recruiter);
        $this->getJson("/api/v1/employer/applications/{$other->id}/offers")->assertNotFound();
        $id = $this->postJson($url, $input)->assertCreated()->json('data.id');
        $this->postJson($url, $input)->assertConflict();
        $this->patchJson("$base/stage", ['stage_key' => 'offer-accepted'])->assertConflict();
        $actionUrl = "$url/$id/actions";
        $this->postJson($actionUrl, ['action' => 'submit', 'revision' => 1])->assertOk();
        $this->postJson($actionUrl, ['action' => 'approve', 'revision' => 2])->assertForbidden();

        Sanctum::actingAs($interviewer);
        $this->getJson($url)->assertForbidden();
        $this->getJson('/api/v1/employer/notifications')->assertOk()->assertJsonMissing(['subject_type' => 'offer']);

        Sanctum::actingAs($owner);
        $this->postJson($actionUrl, ['action' => 'return', 'revision' => 2])->assertOk()->assertJsonPath('data.status', 'draft');
        $this->postJson($actionUrl, ['action' => 'submit', 'revision' => 3])->assertOk();
        $this->postJson($actionUrl, ['action' => 'approve', 'revision' => 4])->assertOk();
        $this->postJson($actionUrl, ['action' => 'send', 'revision' => 5])->assertOk();
        $this->patchJson("$base/stage", ['stage_key' => 'hired'])->assertConflict();
        $this->assertDatabaseHas(CabinetNotification::class, ['user_id' => $candidate->id, 'title' => 'New job offer']);

        Sanctum::actingAs($candidate);
        $this->postJson("/api/v1/candidate/applications/{$application->id}/offers/$id/response", ['response' => 'decline'])
            ->assertOk()->assertJsonPath('data.status', 'declined');
        $this->getJson('/api/v1/candidate/applications')->assertOk()->assertJsonPath('data.0.status', 'reviewed');

        Sanctum::actingAs($recruiter);
        $this->getJson('/api/v1/employer/notifications')->assertOk()->assertJsonFragment(['action' => 'offer.declined']);
        $this->postJson($url, $input)->assertCreated()->assertJsonPath('data.version', 2);

        Sanctum::actingAs($candidate);
        $request = $this->postJson('/api/v1/candidate/privacy/requests', ['kind' => 'export'])->assertCreated()->json('data.id');
        CandidatePrivacyRequest::query()->where('id', $request)->update(['status' => 'approved']);
        $export = $this->get("/api/v1/candidate/privacy/requests/$request/export")->assertDownload('jobboard-account.json');
        $offers = json_decode($export->streamedContent(), true, flags: JSON_THROW_ON_ERROR)['job_offers'];
        $this->assertSame([$id], array_column($offers, 'id'));
        $this->assertSame($application->id, $offers[0]['application_id']);
        $this->assertArrayNotHasKey('revision', $offers[0]);
    }

    public function test_expired_offers_remain_visible_and_current_offers_close_with_a_withdrawn_application(): void
    {
        $owner = $this->employer();
        $candidate = $this->seeker();
        $job = JobListing::factory()->for($owner->company)->create(['status' => 'active']);
        $application = Application::factory()->for($job, 'job')->for($candidate)->create();
        $url = "/api/v1/employer/applications/{$application->id}/offers";
        $applicationUrl = "/api/v1/candidate/applications/{$application->id}";
        $fields = ['title' => 'Engineer', 'terms' => 'Initial terms', 'expires_on' => now()->toDateString()];
        $send = function (int $id) use ($url): void {
            foreach (['submit', 'approve', 'send'] as $index => $action) {
                $this->postJson("$url/$id/actions", ['action' => $action, 'revision' => $index + 1])->assertOk();
            }
        };

        Sanctum::actingAs($owner);
        $this->postJson($url, ['title' => str_repeat('a', 151), 'terms' => ' ', 'expires_on' => '2025-02-29'])
            ->assertUnprocessable()->assertJsonValidationErrors(['title', 'terms', 'expires_on']);
        $expired = $this->postJson($url, $fields)->assertCreated()->json('data.id');
        $send($expired);

        $this->travel(1)->days();
        Sanctum::actingAs($candidate);
        $this->getJson("$applicationUrl/offers")->assertOk()->assertJsonPath('data.0.status', 'expired');
        $this->postJson("$applicationUrl/offers/$expired/response", ['response' => 'accept'])->assertConflict();

        Sanctum::actingAs($owner);
        $new = $this->postJson($url, [...$fields, 'expires_on' => now()->toDateString(), 'terms' => 'Revised terms'])
            ->assertCreated()->assertJsonPath('data.version', 2)->json('data.id');
        $send($new);
        $this->assertDatabaseHas(RecruitmentOffer::class, ['id' => $expired, 'status' => 'expired']);

        Sanctum::actingAs($candidate);
        $this->patchJson("$applicationUrl/withdraw")->assertOk();
        $this->getJson("$applicationUrl/offers")->assertOk()
            ->assertJsonPath('data.0.status', 'withdrawn')->assertJsonPath('data.1.terms', 'Initial terms');
        $this->postJson("$applicationUrl/offers/$new/response", ['response' => 'accept'])->assertConflict();
    }
}
