<?php

namespace Tests\Feature\IndividualActions;

use App\Models\Applications\Application;
use App\Models\Jobs\JobListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'user.block')->count());
        $this->assertDatabaseCount('personal_access_tokens', 0);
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

        $this->assertDatabaseCount('cabinet_notifications', 1);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'user.notify')->count());
    }

    public function test_deletion_requires_explicit_approval_and_removes_access_while_preserving_the_hiring_record(): void
    {
        $candidate = $this->seeker(['email' => 'person@example.test']);
        $candidate->careerProfile()->create(['data' => ['headline' => 'Private profile']]);
        $candidate->createToken('fixture');
        $employer = $this->employer();
        $job = JobListing::factory()->for($employer->company)->create();
        $application = Application::factory()->for($candidate, 'user')->for($job, 'job')->create();
        DB::table('application_write_requests')->insert([
            'application_id' => $application->id, 'key_hash' => hash('sha256', 'fixture-key'),
            'payload_hash' => hash('sha256', 'fixture-payload'), 'screening_schema' => '[]',
        ]);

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

        $this->assertDatabaseMissing('users', ['email' => 'person@example.test']);
        $this->assertDatabaseMissing('candidate_profiles', ['user_id' => $candidate->id]);
        $this->assertNotNull($candidate->fresh()->account_deleted_at);
        $this->assertDatabaseHas('applications', ['id' => $application->id, 'user_id' => $candidate->id]);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseMissing('application_write_requests', ['application_id' => $application->id]);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'user.account_deleted')->count());
        $this->patchJson("/api/v1/admin/users/{$candidate->id}", ['action' => 'unblock'])->assertConflict();
    }
}
