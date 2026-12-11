<?php

namespace Tests\Feature\IndividualActions;

use App\Models\Applications\Application;
use App\Models\Applications\ApplicationWriteRequest;
use App\Models\Audit\AuditLog;
use App\Models\CandidateProfiles\Profile;
use App\Models\Jobs\JobListing;
use App\Models\Notifications\CabinetNotification;
use App\Models\Resumes\Resume;
use App\Models\Resumes\ResumeGrant;
use App\Models\Resumes\ResumeVersion;
use App\Models\Users\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class AccountActionWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_repeating_the_same_block_does_not_repeat_the_transition_or_its_audit(): void
    {
        $candidate = $this->seeker();
        $candidate->createToken('fixture');
        Sanctum::actingAs($this->admin());
        $url = "/api/v1/admin/users/{$candidate->id}";
        $data = ['action' => 'block', 'reason' => 'Confirmed moderation incident'];

        $this->patchJson($url, $data)->assertOk();
        $blockedAt = $candidate->fresh()->blocked_at;
        $this->travel(10)->seconds();
        $this->patchJson($url, $data)->assertOk();

        $this->assertEquals($blockedAt, $candidate->fresh()->blocked_at);
        $this->assertSame(1, AuditLog::query()->where('action', 'user.block')->count());
        $this->assertDatabaseCount(PersonalAccessToken::class, 0);
    }

    public function test_notification_retry_has_one_delivery_and_conflicting_reuse_is_rejected(): void
    {
        $candidate = $this->seeker();
        Sanctum::actingAs($this->admin());
        $url = "/api/v1/admin/users/{$candidate->id}";
        $headers = ['Idempotency-Key' => 'd086e29d-e3ff-4008-99bf-7be8a2ba3e64'];
        $data = ['action' => 'notify', 'title' => 'Notice', 'message' => 'Account update'];

        $this->patchJson($url, $data, ['Idempotency-Key' => 'invalid'])->assertUnprocessable()
            ->assertJsonValidationErrors('notification_key');
        $this->patchJson($url, $data, $headers)->assertOk();
        $this->patchJson($url, $data, $headers)->assertOk();
        $this->patchJson($url, [...$data, 'message' => 'Different update'], $headers)->assertConflict();

        $this->assertDatabaseCount(CabinetNotification::class, 1);
        $this->assertSame(1, AuditLog::query()->where('action', 'user.notify')->count());
    }

    public function test_deletion_requires_explicit_approval_and_removes_access_while_preserving_the_hiring_record(): void
    {
        Storage::fake('local');
        $candidate = $this->seeker(['email' => 'person@example.test']);
        $candidate->careerProfile()->create(['data' => ['headline' => 'Private profile']]);
        $candidate->createToken('fixture');
        $employer = $this->employer();
        $job = JobListing::factory()->for($employer->company)->create();
        $resume = Resume::factory()->for($candidate, 'owner')->discoverable()->create();
        $version = ResumeVersion::factory()->for($resume)->create();
        $grant = ResumeGrant::factory()->for($version, 'version')->for($employer->company)->create();
        Storage::disk('local')->put($version->path, '%PDF-1.4 fixture document');
        $application = Application::factory()->for($candidate, 'user')->for($job, 'job')->create([
            'resume_version_id' => $version->id, 'resume_path' => $version->path,
        ]);
        ApplicationWriteRequest::query()->insert([
            'application_id' => $application->id, 'key_hash' => hash('sha256', 'fixture-key'),
            'payload_hash' => hash('sha256', 'fixture-payload'), 'screening_schema' => '[]',
        ]);

        $grantDownload = "/api/v1/employer/resume-grants/{$grant->id}/download";
        $applicationDownload = "/api/v1/employer/applications/{$application->id}/resume";
        Sanctum::actingAs($employer);
        $this->get($grantDownload)->assertDownload('resume.pdf');
        Sanctum::actingAs($candidate);
        $id = $this->postJson('/api/v1/candidate/privacy/requests', ['kind' => 'deletion'])->assertCreated()->json('data.id');
        $approval = "/api/v1/admin/privacy-requests/{$id}";
        $execution = "{$approval}/execute";
        $data = ['justification' => 'Execute the confirmed account deletion'];
        $this->postJson($execution, $data)->assertForbidden();

        Sanctum::actingAs($this->admin());
        $this->postJson($execution, $data)->assertConflict();
        $this->patchJson($approval, ['status' => 'approved', 'note' => 'Confirmed by the account owner'])
            ->assertOk()->assertJsonPath('data.status', 'approved');
        $this->assertSame('person@example.test', $candidate->fresh()->email);
        $this->postJson($execution, $data)->assertOk()->assertExactJson([
            'data' => ['id' => $id, 'kind' => 'deletion', 'status' => 'completed'],
        ]);
        $this->postJson($execution, $data)->assertOk()->assertJsonPath('data.status', 'completed');

        $this->assertDatabaseMissing(User::class, ['email' => 'person@example.test']);
        $this->assertDatabaseMissing(Profile::class, ['user_id' => $candidate->id]);
        $this->assertDatabaseMissing(ResumeGrant::class, ['id' => $grant->id]);
        $this->assertNotNull($candidate->fresh()->account_deleted_at);
        $this->assertDatabaseHas(Application::class, ['id' => $application->id, 'user_id' => $candidate->id]);
        $this->assertDatabaseCount(PersonalAccessToken::class, 0);
        $this->assertDatabaseMissing(ApplicationWriteRequest::class, ['application_id' => $application->id]);
        $this->assertSame(1, AuditLog::query()->where('action', 'user.account_deleted')->count());
        $this->patchJson("/api/v1/admin/users/{$candidate->id}", ['action' => 'unblock'])->assertConflict();

        Sanctum::actingAs($employer);
        $this->get($grantDownload)->assertNotFound();
        $this->get($applicationDownload)->assertDownload('resume.pdf');
    }
}
