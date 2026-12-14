<?php

namespace Tests\Feature\Cabinets\Admin;

use App\Enums\Identity\AdminLevel;
use App\Models\Applications\Application;
use App\Models\Audit\AuditLog;
use App\Models\Companies\Company;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Models\Jobs\JobListing;
use App\Models\Jobs\PartnerVacancy;
use App\Models\Media\RecruitmentDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class AdminBusinessManagementTest extends TestCase
{
    use RefreshDatabase;

    private const COMPANIES = '/api/v1/admin/companies';

    private const JOBS = '/api/v1/admin/jobs';

    public function test_owner_can_create_edit_and_delete_empty_business_records_without_publishing_them(): void
    {
        $actor = $this->admin();
        $employer = $this->employerWithoutCompany();
        Sanctum::actingAs($actor);
        $company = ['owner_id' => $employer->id, 'name' => 'Northwind Studio', 'website' => 'https://example.test/'];
        $key = ['Idempotency-Key' => (string) Str::uuid()];
        $id = $this->postJson(self::COMPANIES, $company, $key)->assertCreated()
            ->assertJsonPath('data.owner_id', $employer->id)->assertJsonPath('data.company_status', 'draft')
            ->assertDontSee('request_uuid')->assertDontSee('identity')->json('data.id');
        $this->postJson(self::COMPANIES, $company, $key)->assertCreated()->assertJsonPath('data.id', $id);
        $this->postJson(self::COMPANIES, [...$company, 'name' => 'Other'], $key)->assertConflict();
        $another = $this->postJson(self::COMPANIES, [...$company, 'name' => 'Second Studio'])
            ->assertCreated()->assertJsonPath('data.owner_id', $employer->id)->json('data.id');
        self::assertNotSame($id, $another);
        self::assertSame(2, $employer->ownedCompanies()->count());
        $this->deleteJson(self::COMPANIES.'/'.$another)->assertNoContent();
        self::assertSame($id, $employer->ownedCompanies()->sole()->id);
        $companyUrl = self::COMPANIES.'/'.$id;
        $this->putJson($companyUrl, ['name' => 'Updated Studio', 'website' => null])->assertOk()
            ->assertJsonPath('data.owner_id', $employer->id);
        $this->getJson($companyUrl)->assertOk()->assertJsonPath('data.name', 'Updated Studio')->assertJsonPath('data.website', null);

        $data = $this->jobData();
        $payload = ['company_id' => $id, ...$data];
        $key = ['Idempotency-Key' => (string) Str::uuid()];
        $job = $this->postJson(self::JOBS, $payload, $key)->assertCreated()
            ->assertJsonPath('data.company_id', $id)->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.published_at', null)->json('data.id');
        $this->postJson(self::JOBS, $payload, $key)->assertCreated()->assertJsonPath('data.id', $job);
        $this->postJson(self::JOBS, [...$payload, 'title' => 'Another title'], $key)->assertConflict();
        $this->assertFalse(JobListing::query()->whereKey($job)->available()->exists());
        $this->deleteJson($companyUrl)->assertConflict()->assertHeader('X-Error-Code', 'admin_company_in_use');
        $jobUrl = self::JOBS.'/'.$job;
        $changes = [...$data, 'title' => 'Studio coordinator', 'description' => 'Arrange team meetings.', 'salary_range' => null];
        $this->putJson($jobUrl, $changes)->assertOk()->assertJsonPath('data.status', 'draft');
        $this->getJson($jobUrl)->assertOk()->assertJsonPath('data.title', $changes['title'])
            ->assertJsonPath('data.description', $changes['description'])->assertJsonPath('data.job_type_id', $data['job_type_id'])
            ->assertJsonPath('data.category_id', $data['category_id'])->assertJsonPath('data.salary_range', null);
        $this->getJson(self::JOBS.'?status=draft&search=coordinator')->assertOk()->assertJsonPath('data.0.id', $job);
        $this->deleteJson($jobUrl)->assertNoContent();
        $this->getJson($jobUrl)->assertNotFound();
        $this->postJson(self::JOBS, $payload, $key)->assertConflict();
        $this->deleteJson($companyUrl)->assertNoContent();
        $this->getJson($companyUrl)->assertNotFound();
        $this->assertTrue($employer->fresh()->isEmployer());
        $this->assertCount(8, AuditLog::query()->where('actor_id', $actor->id)->get());
    }

    public function test_moderators_and_employers_cannot_manage_the_catalog(): void
    {
        $job = JobListing::factory()->create();
        foreach ([$this->admin(AdminLevel::Moderator), $this->employer()] as $other) {
            Sanctum::actingAs($other);
            foreach ([self::COMPANIES => $job->company_id, self::JOBS => $job->id] as $path => $id) {
                $this->postJson($path, [])->assertForbidden();
                $this->putJson($path.'/'.$id, [])->assertForbidden();
                $this->deleteJson($path.'/'.$id)->assertForbidden();
            }
        }
        $this->assertTrue($job->fresh()->is($job));
    }

    public function test_invalid_owners_unsafe_urls_reassignment_status_injection_and_invalid_references_are_rejected(): void
    {
        Sanctum::actingAs($this->admin());
        foreach ([$this->seeker(), $this->employerWithoutCompany(['blocked_at' => now()])] as $owner) {
            $this->postJson(self::COMPANIES, ['owner_id' => $owner->id, 'name' => 'Studio'])->assertUnprocessable()
                ->assertJsonValidationErrors('owner_id');
        }
        $other = $this->employerWithoutCompany();
        $this->postJson(self::COMPANIES, ['owner_id' => $other->id, 'name' => 'Studio', 'website' => 'javascript:void(0)'])
            ->assertUnprocessable()->assertJsonValidationErrors('website');
        $job = JobListing::factory()->create();
        $this->putJson(self::COMPANIES.'/'.$job->company_id, ['owner_id' => $other->id, 'name' => 'Studio'])
            ->assertUnprocessable()->assertJsonValidationErrors('owner_id');
        $this->putJson(self::JOBS.'/'.$job->id, ['company_id' => $this->employer()->company->id, ...$this->jobData()])
            ->assertUnprocessable()->assertJsonValidationErrors('company_id');
        $this->postJson(self::JOBS, [...$this->jobData(), 'company_id' => $job->company_id, 'category_id' => 999999, 'status' => 'active'])
            ->assertUnprocessable()->assertJsonValidationErrors(['category_id', 'status']);
        $this->assertTrue($job->fresh()->company->user_id !== $other->id);
        $this->assertSame($job->company_id, $job->fresh()->company_id);
    }

    public function test_relationships_block_destructive_changes_and_existing_structured_fields_are_preserved(): void
    {
        Sanctum::actingAs($this->admin());
        $job = JobListing::factory()->create(['title' => 'Old title', 'location' => 'Vilnius', 'salary_range' => '1000 EUR']);
        $job->jobFormDetails()->create(['data' => ['location' => ['city_name' => 'Vilnius'], 'salary' => ['min' => 1000, 'visible' => true]]]);
        $url = self::JOBS.'/'.$job->id;
        $this->deleteJson($url)->assertConflict();
        $this->putJson($url, $this->jobData())->assertConflict();
        $this->assertSame('Old title', $job->fresh()->title);
        $data = [...$this->jobData(), 'location' => $job->location, 'salary_range' => $job->salary_range];
        $this->putJson($url, $data)->assertOk();
        $this->assertSame(1000, $job->fresh()->jobFormDetails->data['salary']['min']);
        $application = Application::factory()->create(['job_id' => $job->id]);
        $job->update(['is_draft' => true, 'published_at' => null, 'status' => 'closed']);
        $this->deleteJson($url)->assertConflict();
        $this->assertNotNull($application->fresh());
        $company = $this->employer()->company;
        $company->publicProfile()->create(['legal_name' => 'Existing profile']);
        $this->deleteJson(self::COMPANIES.'/'.$company->id)->assertConflict();
        $this->assertNotNull(Company::query()->find($company->id));
    }

    public function test_foreign_feed_rows_and_soft_deleted_documents_remain_untouched(): void
    {
        Storage::fake('local');
        Sanctum::actingAs($this->admin());
        $native = JobListing::factory()->draft()->create();
        $imported = new PartnerVacancy;
        $imported->forceFill([
            'id' => $native->id, 'feed' => 'LV', 'number' => '123', 'original_id' => '123', 'title' => 'External listing',
            'published_on' => today(), 'expires_on' => today()->addWeek(), 'listed' => true, 'generation' => Str::uuid(),
        ])->save();
        $url = self::JOBS.'/'.$native->id;
        $this->putJson($url, $this->jobData())->assertOk();
        $document = RecruitmentDocument::factory()->forJob($native)->create();
        $document->delete();
        $this->deleteJson($url)->assertConflict()->assertHeader('X-Error-Code', 'admin_job_in_use');
        $this->assertSame('External listing', $imported->fresh()->title);
        $this->assertTrue(RecruitmentDocument::withTrashed()->whereKey($document)->exists());
    }

    public function test_archive_and_actor_permissions_do_not_disappear_when_a_request_is_retried(): void
    {
        $actor = $this->admin();
        Sanctum::actingAs($actor);
        $job = JobListing::factory()->archived()->create();
        $this->putJson(self::JOBS.'/'.$job->id, $this->jobData())->assertConflict();
        $this->deleteJson(self::JOBS.'/'.$job->id)->assertConflict();
        $input = ['company_id' => $job->company_id, ...$this->jobData()];
        $key = ['Idempotency-Key' => (string) Str::uuid()];
        $this->postJson(self::JOBS, $input, ['Idempotency-Key' => 'not-a-uuid'])->assertUnprocessable();
        $this->postJson(self::JOBS, $input, $key)->assertCreated();
        $actor->forceFill(['admin_level' => AdminLevel::Moderator])->save();
        Sanctum::actingAs($actor->fresh());
        $this->postJson(self::JOBS, $input, $key)->assertForbidden();
    }

    private function jobData(): array
    {
        return [
            'title' => 'Studio manager', 'description' => 'Coordinate the production of training videos.',
            'location' => 'Kaunas', 'salary_range' => '1800 EUR',
            'category_id' => Category::factory()->create()->id, 'job_type_id' => JobType::factory()->create()->id,
        ];
    }
}
