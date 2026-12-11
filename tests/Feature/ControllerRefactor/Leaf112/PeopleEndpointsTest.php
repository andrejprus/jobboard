<?php

namespace Tests\Feature\ControllerRefactor\Leaf112;

use App\Models\Audit\AuditLog;
use App\Models\Jobs\JobListing;
use App\Models\Notifications\CabinetNotification;
use App\Models\Notifications\CandidateActivityEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class PeopleEndpointsTest extends TestCase
{
    use RefreshDatabase;

    public function test_candidate_invitation_is_idempotent_and_requires_access_to_the_job(): void
    {
        $candidate = $this->seeker();
        $owner = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create();
        $url = "/api/v1/employer/candidates/{$candidate->id}/invite";
        $payload = ['job_id' => $job->id, 'company_id' => $owner->company->id];

        Sanctum::actingAs($this->employer());
        $this->postJson($url, $payload)->assertForbidden();
        $this->assertDatabaseCount(CabinetNotification::class, 0);

        Sanctum::actingAs($owner);
        $this->postJson($url, $payload)->assertCreated()->assertExactJson([
            'data' => ['candidate_id' => $candidate->id, 'job_id' => $job->id],
        ]);
        $this->postJson($url, $payload)->assertOk();

        $this->assertDatabaseCount(CandidateActivityEvent::class, 1);
        $this->assertDatabaseCount(CabinetNotification::class, 1);
        $this->assertDatabaseHas(CabinetNotification::class, [
            'user_id' => $candidate->id,
            'title' => 'Invitation to apply',
            'message' => $owner->company->name.' invited you to apply for '.$job->title.'.',
        ]);
    }

    public function test_admin_user_csv_escapes_spreadsheet_expressions_and_records_sensitive_access(): void
    {
        $candidate = $this->seeker(['name' => '=2+2']);
        $admin = $this->admin();
        Sanctum::actingAs($admin);

        $response = $this->postJson('/api/v1/admin/users/export', ['justification' => 'Export requested by auditor'])
            ->assertDownload('jobboard-users.csv')->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $rows = explode("\n", trim($response->streamedContent()));
        $this->assertSame(['ID', 'Name', 'Email', 'Role', 'Status', 'Registration'], str_getcsv($rows[0], escape: ''));
        $this->assertSame("'=2+2", str_getcsv($rows[1], escape: '')[1]);
        $this->assertSame((string) $candidate->id, str_getcsv($rows[1], escape: '')[0]);
        $this->assertDatabaseHas(AuditLog::class, ['actor_id' => $admin->id, 'action' => 'user.catalog_exported']);
    }

    public function test_admin_user_csv_with_selected_ids_does_not_export_other_records(): void
    {
        $candidate = $this->seeker();
        $admin = $this->admin();
        $payload = ['justification' => 'Export requested by auditor', 'ids' => [$candidate->id]];
        Sanctum::actingAs($candidate);
        $this->postJson('/api/v1/admin/users/export', $payload)->assertForbidden();

        Sanctum::actingAs($admin);
        $response = $this->postJson('/api/v1/admin/users/export', $payload)->assertDownload('jobboard-users.csv');
        $rows = explode("\n", trim($response->streamedContent()));
        $this->assertCount(2, $rows);
        $this->assertSame((string) $candidate->id, str_getcsv($rows[1], escape: '')[0]);
        $this->postJson('/api/v1/admin/users/export', [...$payload, 'ids' => []])->assertUnprocessable();
        $this->postJson('/api/v1/admin/users/export', [...$payload, 'ids' => range(1, 101)])->assertUnprocessable();
        $this->postJson('/api/v1/admin/users/export', [...$payload, 'ids' => null])->assertUnprocessable();
        $this->postJson('/api/v1/admin/users/export', [...$payload, 'ids' => [$candidate->id, $candidate->id]])->assertUnprocessable();
    }

    public function test_candidate_invitation_uses_the_recipient_language(): void
    {
        $candidate = $this->seeker(['preferred_locale' => 'ru']);
        $owner = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create();
        Sanctum::actingAs($owner);

        $this->postJson("/api/v1/employer/candidates/{$candidate->id}/invite", ['job_id' => $job->id], ['Accept-Language' => 'en'])
            ->assertCreated();

        $this->assertDatabaseHas(CabinetNotification::class, [
            'user_id' => $candidate->id,
            'title' => 'Приглашение откликнуться',
            'message' => $owner->company->name.' приглашает вас откликнуться на вакансию «'.$job->title.'».',
        ]);
    }

    public function test_team_index_preserves_the_owner_permissions_and_page_data(): void
    {
        $owner = $this->employer();
        $staff = $this->employer();
        Sanctum::actingAs($owner);

        $token = $this->postJson('/api/v1/employer/team', ['email' => $staff->email, 'role' => 'viewer'])
            ->assertCreated()->json('data.token');
        Sanctum::actingAs($staff);
        $id = $this->postJson('/api/v1/employer/team/invitations/accept', ['token' => $token])->assertCreated()->json('data.id');
        Sanctum::actingAs($owner);
        $this->getJson('/api/v1/employer/team')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('data.0.user.email', $staff->email)
            ->assertJsonPath('owner.role', 'company_owner')
            ->assertJsonPath('owner.user.id', $owner->id)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonMissingPath('data.data');

        Sanctum::actingAs($staff);
        $this->getJson('/api/v1/employer/team?company_id='.$owner->company->id)->assertForbidden();
    }
}
