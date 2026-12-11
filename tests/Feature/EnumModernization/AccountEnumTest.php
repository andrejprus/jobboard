<?php

namespace Tests\Feature\EnumModernization;

use App\Enums\CompanyTeams\CompanyInvitationStatus;
use App\Enums\CompanyTeams\CompanyPermission;
use App\Enums\CompanyTeams\TeamMemberRole;
use App\Enums\Identity\UserRole;
use App\Models\CompanyTeams\CompanyInvitation;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Users\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class AccountEnumTest extends TestCase
{
    use RefreshDatabase;

    public function test_stored_roles_round_trip_through_eloquent_and_keep_the_legacy_account_payload(): void
    {
        $candidate = $this->seeker();
        $this->assertInstanceOf(UserRole::class, $candidate->fresh()->role);
        $this->assertSame(UserRole::Seeker, $candidate->fresh()->role);
        $this->assertNull($candidate->fresh()->admin_level);
        $this->assertDatabaseHas(User::class, ['id' => $candidate->id, 'role' => 'seeker']);
        Sanctum::actingAs($candidate);
        $this->getJson('/api/user')
            ->assertOk()->assertJsonPath('role', 'seeker')->assertJsonPath('cabinet', 'candidate')
            ->assertJsonPath('admin_level', null);
    }

    public function test_invitation_and_membership_share_a_role_cast_and_keep_string_api_values(): void
    {
        $owner = $this->employer();
        $recipient = $this->employerWithoutCompany();
        Sanctum::actingAs($owner);

        $this->postJson('/api/v1/employer/team', ['email' => $recipient->email, 'role' => 'company_owner'])
            ->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->postJson('/api/v1/employer/team', [
            'email' => $recipient->email, 'role' => 'recruiter', 'permissions' => ['payroll.export'],
        ])->assertUnprocessable()->assertJsonValidationErrors('permissions.0');
        $invitation = $this->postJson('/api/v1/employer/team', [
            'email' => $recipient->email, 'role' => 'recruiter', 'permissions' => ['jobs.view'],
        ])->assertCreated()->assertJsonPath('data.role', 'recruiter')->assertJsonPath('data.status', 'pending')->json('data');

        $stored = CompanyInvitation::findOrFail($invitation['id']);
        $this->assertInstanceOf(TeamMemberRole::class, $stored->role);
        $this->assertSame(TeamMemberRole::Recruiter, $stored->role);
        $this->assertSame(CompanyInvitationStatus::Pending, $stored->status());

        Sanctum::actingAs($recipient);
        $member = $this->postJson('/api/v1/employer/team/invitations/accept', ['token' => $invitation['token']])
            ->assertCreated()->assertJsonPath('data.role', 'recruiter')->assertJsonPath('data.permissions', ['jobs.view'])->json('data');
        $membership = CompanyMember::findOrFail($member['id']);
        $this->assertSame(TeamMemberRole::Recruiter, $membership->role);
        $this->assertSame([CompanyPermission::JobsView], $membership->permissions->all());
        $this->assertSame(CompanyInvitationStatus::Accepted, $stored->refresh()->status());
    }

    public function test_a_member_without_extra_permissions_exposes_an_empty_list(): void
    {
        $owner = $this->employer();
        $recipient = $this->employerWithoutCompany();
        $member = CompanyMember::factory()->for($owner->company)->for($recipient)->create();

        $this->assertSame([], $member->fresh()->permissions->all());
        Sanctum::actingAs($owner);
        $this->getJson('/api/v1/employer/team')->assertOk()->assertJsonPath('data.0.permissions', []);
    }
}
