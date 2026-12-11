<?php

namespace Tests\Feature\Cabinets\Employer;

use App\Actions\CompanyTeams\UpdateTeamMember;
use App\Data\CompanyTeams\TeamMemberData;
use App\Models\Applications\Application;
use App\Models\Companies\Company;
use App\Models\CompanyTeams\CompanyInvitation;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Jobs\JobFormDepartment;
use App\Models\Jobs\JobListing;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class CompanyTeamWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/employer';

    public function test_invitation_grants_only_the_named_account_access_after_acceptance(): void
    {
        $owner = $this->employer();
        $newUser = $this->employerWithoutCompany();
        $other = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create();
        Sanctum::actingAs($owner);
        $invitation = $this->postJson(self::API.'/team', [
            'email' => $newUser->email, 'role' => 'recruiter', 'job_title' => 'Technical recruiter',
            'job_ids' => [$job->id],
        ])->assertCreated()->assertJsonPath('data.status', 'pending')->json('data');
        $this->assertDatabaseMissing(CompanyMember::class, ['company_id' => $owner->company->id, 'user_id' => $newUser->id]);
        $this->assertDatabaseHas(CompanyInvitation::class, ['id' => $invitation['id'], 'token_hash' => hash('sha256', $invitation['token'])]);
        $this->getJson(self::API.'/team/invitations')->assertOk()->assertJsonMissingPath('data.0.token');

        Sanctum::actingAs($other);
        $this->postJson(self::API.'/team/invitations/accept', ['token' => $invitation['token']])->assertNotFound();
        $this->getJson(self::API.'/team/invitations?company_id='.$owner->company->id)->assertForbidden();

        Sanctum::actingAs($newUser);
        $this->getJson(self::API.'/companies')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson(self::API.'/team/invitations/preview', ['token' => $invitation['token']])
            ->assertOk()->assertJsonPath('data.company.id', $owner->company->id)->assertJsonMissingPath('data.token');
        $this->postJson(self::API.'/team/invitations/accept', ['token' => $invitation['token']])
            ->assertCreated()->assertJsonPath('data.company_id', $owner->company->id)->assertJsonPath('data.job_title', 'Technical recruiter');
        $this->postJson(self::API.'/team/invitations/accept', ['token' => $invitation['token']])->assertGone();
        $this->getJson(self::API.'/jobs?company_id='.$owner->company->id)
            ->assertOk()->assertJsonPath('data.0.id', $job->id);
        $this->getJson(self::API.'/reports?company_id='.$other->company->id)->assertForbidden();
    }

    public function test_revoked_and_expired_links_stay_invalid_and_can_be_reissued(): void
    {
        $owner = $this->employer();
        $recipient = $this->employerWithoutCompany();
        Sanctum::actingAs($owner);
        $params = ['email' => $recipient->email, 'role' => 'viewer'];
        $expired = $this->postJson(self::API.'/team', $params)->assertCreated()->json('data');
        $this->travel(4)->days();
        Sanctum::actingAs($recipient);
        $this->postJson(self::API.'/team/invitations/accept', ['token' => $expired['token']])->assertGone();

        Sanctum::actingAs($owner);
        $revoked = $this->postJson(self::API.'/team', $params)->assertCreated()->json('data');
        $this->deleteJson(self::API.'/team/invitations/'.$revoked['id'])->assertNoContent();
        Sanctum::actingAs($recipient);
        $this->postJson(self::API.'/team/invitations/accept', ['token' => $revoked['token']])->assertGone();
        $this->getJson(self::API.'/companies')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_assignments_use_only_the_selected_company_and_current_permissions(): void
    {
        $owner = $this->employer();
        $other = $this->employer();
        $recruiter = $this->employerWithoutCompany();
        $member = CompanyMember::factory()->for($owner->company)->for($recruiter)->create(['role' => 'recruiter']);
        $foreignMember = CompanyMember::factory()->for($other->company)->for($recruiter)->create(['role' => 'recruiter']);
        $job = JobListing::factory()->for($owner->company)->create();
        $foreignJob = JobListing::factory()->for($other->company)->create();
        $member->jobs()->attach($job);
        $foreignMember->jobs()->attach($foreignJob);
        $application = Application::factory()->for($job, 'job')->create();
        $foreignApplication = Application::factory()->for($foreignJob, 'job')->create();

        Sanctum::actingAs($owner);
        $this->patchJson(self::API.'/applications/'.$application->id.'/assignment', ['assigned_to' => $recruiter->id])->assertOk();
        Sanctum::actingAs($other);
        $this->patchJson(self::API.'/applications/'.$foreignApplication->id.'/assignment', ['assigned_to' => $recruiter->id])->assertOk();

        Sanctum::actingAs($owner);
        $this->getJson(self::API.'/team')->assertOk()->assertJsonPath('data.0.assigned_candidates_count', 1);
        $this->getJson(self::API.'/team/'.$member->id.'/assignments')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.application_id', $application->id)->assertJsonMissingPath('data.0.email');
        $this->getJson(self::API.'/team/'.$foreignMember->id.'/assignments')->assertNotFound();
    }

    public function test_a_stale_company_context_does_not_preserve_a_former_owners_write_permissions(): void
    {
        $owner = $this->employer();
        $newOwner = $this->employerWithoutCompany();
        $viewer = $this->employerWithoutCompany();
        $staleCompany = $owner->company;
        $administrator = CompanyMember::factory()->for($staleCompany)->for($newOwner)->create(['role' => 'company_administrator']);
        $member = CompanyMember::factory()->for($staleCompany)->for($viewer)->create(['role' => 'viewer']);
        Sanctum::actingAs($owner);
        $this->postJson(self::API.'/team/ownership', ['member_id' => $administrator->id, 'confirmed' => true])->assertNoContent();

        try {
            app(UpdateTeamMember::class)($owner, $staleCompany, $member->id, new TeamMemberData(['active' => false], null));
            self::fail('The stale owner could still write to the team.');
        } catch (HttpException $error) {
            self::assertSame(403, $error->getStatusCode());
        }
        self::assertTrue($member->refresh()->active);
    }

    public function test_primary_owner_cannot_be_deleted_through_the_database_before_transfer(): void
    {
        $owner = $this->employer();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('Company ownership must be transferred');
        $owner->delete();
    }

    public function test_department_is_scoped_and_only_owner_can_transfer_ownership(): void
    {
        $owner = $this->employer();
        $other = $this->employer();
        $recipient = $this->employerWithoutCompany();
        $membership = CompanyMember::factory()->for($owner->company)->for($recipient)->create(['role' => 'company_administrator']);
        $department = JobFormDepartment::query()->insertGetId(['company_id' => $other->company->id, 'name' => 'Foreign']);
        Sanctum::actingAs($owner);
        $this->patchJson(self::API.'/team/'.$membership->id, ['department_id' => $department])
            ->assertUnprocessable()->assertJsonValidationErrors('department_id');
        $this->patchJson(self::API.'/team/'.$membership->id, ['role' => 'company_owner'])->assertUnprocessable();
        Sanctum::actingAs($recipient);
        $this->postJson(self::API.'/team/ownership', ['member_id' => $membership->id, 'confirmed' => true])->assertForbidden();

        Sanctum::actingAs($owner);
        $this->postJson(self::API.'/team/ownership', ['member_id' => $membership->id, 'confirmed' => true])->assertNoContent();
        $this->assertDatabaseHas(Company::class, ['id' => $owner->company->id, 'user_id' => $recipient->id]);
        $this->postJson(self::API.'/team/ownership', ['member_id' => $membership->id, 'confirmed' => true])->assertForbidden();
        Sanctum::actingAs($recipient);
        $this->getJson(self::API.'/team/history')->assertOk()->assertJsonPath('data.0.action', 'team.ownership_transferred');
    }
}
