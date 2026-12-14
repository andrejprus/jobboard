<?php

namespace Tests\Feature\Cabinets\Admin;

use App\Enums\Companies\CompanyStatus;
use App\Enums\Companies\CompanyVerificationStatus;
use App\Enums\Identity\AdminLevel;
use App\Models\Audit\AuditLog;
use App\Models\Companies\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class AdminCompanyFieldsTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/admin/companies';

    public function test_status_counts_follow_search_and_verification_across_all_pages_but_ignore_selected_status(): void
    {
        Sanctum::actingAs($this->admin());
        $counts = ['all' => 6];
        foreach (CompanyStatus::cases() as $status) {
            Company::factory()->create(['name' => 'Blue '.$status->value, 'company_status' => $status]);
            $counts[$status->value] = 1;
        }
        Company::factory()->create(['name' => 'Blue 2']);
        $counts['active']++;
        Company::factory()->create(['name' => 'Other']);
        Company::factory()->create(['name' => 'Blue 3', 'verified_at' => now()]);
        $this->getJson(self::URL.'?per_page=1&search=Blue&status=pending&company_status=active&page=2')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.company_status', 'active')
            ->assertJsonPath('meta.total', 2)->assertJsonPath('meta.company_status_counts', $counts)
            ->assertJsonMissingPath('data.0.editor');
        $this->getJson(self::URL.'?search=Blue&status=verified&company_status=archived')
            ->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.company_status_counts.active', 1)
            ->assertJsonPath('meta.company_status_counts.archived', 0)->assertJsonPath('meta.company_status_counts.all', 1);
    }

    public function test_review_status_restriction_and_note_are_atomic_and_audited(): void
    {
        $company = Company::factory()->create();
        $url = self::URL.'/'.$company->id;
        $payload = ['action' => 'review', 'verification_status' => 'verified', 'publishing_restricted' => false];
        Sanctum::actingAs($this->employer());
        $this->patchJson($url, $payload)->assertForbidden();
        Sanctum::actingAs($this->admin(AdminLevel::Moderator));
        $this->patchJson($url, ['action' => 'review'])->assertUnprocessable()
            ->assertJsonValidationErrors(['publishing_restricted', 'verification_status']);
        $this->patchJson($url, [...$payload, 'publishing_restricted' => true])->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->patchJson($url, [...$payload, 'verification_status' => 'rejected'])->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->patchJson($url, [...$payload, 'action' => 'restore'])->assertUnprocessable()->assertJsonValidationErrors('verification_status');
        foreach (CompanyVerificationStatus::cases() as $status) {
            $data = [...$payload, 'verification_status' => $status->value, 'publishing_restricted' => true, 'note' => 'Updated checks'];
            $this->patchJson($url, $data)->assertOk()->assertJsonPath('data.verification_status', $status->value)
                ->assertJsonPath('data.publishing_restricted', true)->assertJsonMissingPath('data.editor');
            $this->assertSame($status === CompanyVerificationStatus::Verified, $company->refresh()->verified_at !== null);
        }
        $this->patchJson($url, $payload)->assertOk();
        $events = AuditLog::query()->where('action', 'company.review')->count();
        $this->assertGreaterThan(0, $events);
        $this->patchJson($url, $payload)->assertOk();
        $this->assertSame($events, AuditLog::query()->where('action', 'company.review')->count());
        $this->getJson($url)->assertOk()->assertJsonPath('data.verification_status', 'verified')
            ->assertJsonPath('data.publishing_restricted', false)->assertJsonPath('data.verification_note', null);
    }

    public function test_owner_can_delete_a_verification_without_removing_a_restriction_or_other_company_data(): void
    {
        $company = Company::factory()->create();
        $url = self::URL.'/'.$company->id;
        $moderator = $this->admin(AdminLevel::Moderator);
        $owner = $this->admin();
        foreach ([false, true] as $restricted) {
            Sanctum::actingAs($moderator);
            $this->patchJson($url, ['action' => 'review', 'verification_status' => 'verified',
                'publishing_restricted' => $restricted, 'note' => 'Reported information'])
                ->assertOk()->assertJsonPath('data.has_verification_review', true);
            $this->deleteJson($url.'/review')->assertForbidden();
            $this->assertNotNull($company->refresh()->verified_at);
            Sanctum::actingAs($owner);
            $this->deleteJson($url.'/review')->assertOk()->assertJsonPath('data.verified_at', null)
                ->assertJsonPath('data.verification_note', null)->assertJsonPath('data.has_verification_review', false)
                ->assertJsonPath('data.verification_status', 'pending')->assertJsonPath('data.publishing_restricted', $restricted);
            $this->deleteJson($url.'/review')->assertOk()->assertJsonPath('data.has_verification_review', false);
            $this->getJson($url)->assertOk()->assertJsonPath('data.publishing_restricted', $restricted);
            $this->assertSame($restricted, $company->adminReview()->exists());
            $this->assertNull($company->refresh()->verified_at);
        }
        $this->assertSame(2, AuditLog::query()->where('action', 'company.review_deleted')->count());
    }

    public function test_owner_can_save_and_read_company_profile_without_wiping_omitted_fields(): void
    {
        Sanctum::actingAs($this->admin());
        $employer = $this->employerWithoutCompany();
        $id = $this->postJson(self::URL, [
            'owner_id' => $employer->id,
            'name' => 'Studio',
            'description' => 'Creative team',
            'website' => 'https://example.test/',
            'legal_name' => 'Studio LT',
            'email' => 'private@example.test',
            'employee_count' => 31,
            'tagline' => 'Ideas',
            'privacy' => ['salary_policy' => false],
        ])->assertCreated()->assertJsonPath('data.legal_name', 'Studio LT')->assertJsonPath('data.size', 'small')
            ->assertJsonPath('data.editor.profile.email', 'private@example.test')->json('data.id');
        $url = self::URL.'/'.$id;
        $version = $this->getJson($url)->assertOk()->json('data.editor.profile_revision');
        $this->putJson($url, [
            'name' => 'Studio',
            'profile_revision' => $version,
            'legal_name' => 'Studio design',
            'office_latitude' => 53.55, 'office_longitude' => 10.1,
            'employee_count' => 70,
            'privacy' => ['office_addresses' => false],
            'career' => ['mentorship_available' => true],
            'mission' => 'Working together',
            'contacts' => [['kind' => 'hr_email', 'value' => 'hr@example.test', 'is_public' => false]],
        ])->assertOk()->assertJsonPath('data.editor.profile_revision', $version + 1);
        $this->getJson($url)->assertOk()->assertJsonPath('data.legal_name', 'Studio design')->assertJsonPath('data.size', 'medium')
            ->assertJsonPath('data.editor.description', 'Creative team')->assertJsonPath('data.website', 'https://example.test/')
            ->assertJsonPath('data.editor.profile.tagline', 'Ideas')->assertJsonPath('data.editor.profile.mission', 'Working together')
            ->assertJsonPath('data.editor.profile.office_latitude', 53.55)->assertJsonPath('data.editor.profile.privacy.salary_policy', false)
            ->assertJsonPath('data.editor.profile.privacy.office_addresses', false)->assertJsonPath('data.editor.profile.career.mentorship_available', true)
            ->assertJsonPath('data.editor.contacts.0.value', 'hr@example.test');
        $this->putJson($url, ['name' => 'Old', 'profile_revision' => $version])->assertConflict();
        $this->assertSame('Studio', Company::query()->findOrFail($id)->name);
        $this->putJson($url, ['name' => 'Studio', 'email' => null])->assertOk()
            ->assertJsonPath('data.editor.profile.email', null)->assertJsonPath('data.editor.contacts.0.value', 'hr@example.test');
        Sanctum::actingAs($this->admin(AdminLevel::Moderator));
        $this->getJson($url)->assertOk()->assertJsonMissingPath('data.editor')->assertDontSee('hr@example.test');
        $this->putJson($url, ['name' => 'Studio', 'legal_name' => 'Forbidden'])->assertForbidden();
    }

    public function test_validation_rollback_and_tenant_isolation_apply_to_admin_company_profiles(): void
    {
        Sanctum::actingAs($this->admin());
        $company = Company::factory()->create(['name' => 'Blue']);
        $other = Company::factory()->create();
        $contact = $other->contacts()->create(['kind' => 'hr_email', 'value' => 'another@example.test']);
        $url = self::URL.'/'.$company->id;
        $this->putJson($url, ['name' => 'Invalid', 'public_email' => 'no', 'company_status' => 'active', 'verified_at' => now()])
            ->assertUnprocessable()->assertJsonValidationErrors(['public_email', 'company_status', 'verified_at']);
        $this->putJson($url, ['name' => 'Invalid', 'office_latitude' => 56])->assertUnprocessable()->assertJsonValidationErrors('office_longitude');
        $this->putJson($url, ['name' => 'Invalid', 'parent_company_id' => $other->id])->assertUnprocessable()->assertJsonValidationErrors('parent_company_id');
        $this->putJson($url, ['name' => 'Invalid', 'legal_name' => 'Invalid',
            'contacts' => [['id' => $contact->id, 'kind' => 'hr_email', 'value' => 'new@example.test']],
        ])->assertUnprocessable()->assertJsonValidationErrors('contacts');
        $this->assertSame('Blue', $company->refresh()->name);
        $this->assertNull($company->publicProfile);
        $this->assertSame('another@example.test', $contact->refresh()->value);
    }
}
