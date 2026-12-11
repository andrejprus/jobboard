<?php

namespace Tests\Feature\Companies;

use App\Enums\CompanyTeams\CompanyMembershipStatus;
use App\Enums\CompanyTeams\TeamMemberRole;
use App\Models\CompanyTeams\CompanyMember;
use App\Services\CompanyTeams\CompanyAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class CompanyMembershipManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_members_can_publish_and_revoke_their_own_contact_details(): void
    {
        $owner = $this->employer();
        $company = $owner->company()->firstOrFail();
        $analyst = $this->employerWithoutCompany();
        $member = CompanyMember::factory()->for($company)->for($analyst, 'user')->create(['role' => TeamMemberRole::Analyst]);
        $query = "?company_id={$company->id}";
        $address = '/api/v1/employer/company/my-team-profile'.$query;
        Sanctum::actingAs($analyst);

        $this->patchJson($address, ['is_public_contact' => true, 'role' => 'company_administrator'])->assertUnprocessable();
        $this->patchJson($address, [
            'work_email' => 'analyst@demo.example',
            'work_phone' => '+12025550180',
            'professional_description' => 'I answer workplace research questions.',
            'is_public_contact' => true,
        ])->assertOk()->assertJsonPath('data.is_public_contact', true)->assertJsonMissingPath('data.role');
        $this->getJson('/api/v1/employer/company'.$query)
            ->assertOk()->assertJsonPath('data.my_team_profile.work_email', 'analyst@demo.example');
        $this->assertSame($member->id, $company->members()->publicContacts()->sole()->id);
        $this->assertFalse(CompanyAccess::hasAbility($analyst, $company, CompanyAccess::JOBS_MANAGE));
        $this->assertTrue(CompanyAccess::hasAbility($analyst, $company, CompanyAccess::ANALYTICS_VIEW));

        Sanctum::actingAs($owner);
        $this->getJson('/api/v1/employer/company'.$query)->assertOk()->assertJsonPath('data.my_team_profile', null);
        $teamMember = "/api/v1/employer/team/{$member->id}".$query;
        $this->patchJson($teamMember, ['is_public_contact' => true])->assertUnprocessable();
        $this->patchJson($teamMember, ['is_public_contact' => false])->assertOk()->assertJsonPath('data.is_public_contact', false);
        $this->assertSame(0, $company->members()->publicContacts()->count());
    }

    public function test_team_managers_assign_only_an_active_office_from_the_selected_company(): void
    {
        $owner = $this->employer();
        $company = $owner->company()->firstOrFail();
        $other = $this->employer()->company()->firstOrFail();
        $recruiter = $this->employerWithoutCompany();
        $member = CompanyMember::factory()->for($company)->for($recruiter, 'user')->create(['role' => TeamMemberRole::Recruiter]);
        $office = $company->offices()->create(['name' => 'Main hiring office', 'location_type' => 'branch']);
        $foreign = $other->offices()->create(['name' => 'Other office', 'location_type' => 'branch']);
        Sanctum::actingAs($owner);

        $this->getJson('/api/v1/employer/team')->assertOk()
            ->assertJsonPath('office_options.0', ['value' => $office->id, 'label' => $office->name]);
        $route = "/api/v1/employer/team/{$member->id}";
        $this->patchJson($route, ['location_id' => $foreign->id])->assertUnprocessable()->assertJsonValidationErrors('location_id');
        $this->patchJson($route, ['location_id' => $office->id])->assertOk()->assertJsonPath('data.location_id', $office->id);
        $this->patchJson('/api/v1/employer/company', ['offices' => []])->assertOk();
        $this->assertNull($member->fresh()->location_id);
    }

    public function test_suspension_overrides_a_conflicting_active_flag_and_public_consent(): void
    {
        $owner = $this->employer();
        $company = $owner->company()->firstOrFail();
        $director = $this->employerWithoutCompany();
        $member = CompanyMember::factory()->for($company)->for($director, 'user')->create(['role' => TeamMemberRole::Director]);
        $member->forceFill(['is_public_contact' => true])->save();
        $teamMember = "/api/v1/employer/team/{$member->id}?company_id={$company->id}";
        $this->assertTrue(CompanyAccess::hasAbility($director, $company, CompanyAccess::JOBS_MANAGE));
        $this->assertFalse(CompanyAccess::hasAbility($director, $company, CompanyAccess::TEAM_MANAGE));

        Sanctum::actingAs($owner);
        $this->patchJson($teamMember, ['membership_status' => 'invited'])->assertUnprocessable();
        $this->patchJson($teamMember, ['membership_status' => 'suspended', 'active' => true])
            ->assertOk()->assertJsonPath('data.membership_status', 'suspended')->assertJsonPath('data.active', false);
        $this->assertSame(CompanyMembershipStatus::Suspended, $member->fresh()->status());
        $this->assertSame(0, $company->members()->publicContacts()->count());
        $this->assertFalse(CompanyAccess::hasAbility($director, $company, CompanyAccess::JOBS_MANAGE));
        Sanctum::actingAs($director);
        $this->patchJson("/api/v1/employer/company/my-team-profile?company_id={$company->id}", ['is_public_contact' => true])
            ->assertForbidden();
    }
}
