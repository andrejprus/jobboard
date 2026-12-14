<?php

namespace Tests\Feature\Cabinets\Admin;

use App\Enums\Identity\AdminLevel;
use App\Enums\Jobs\JobLifecycle;
use App\Enums\Moderation\ModerationStatus;
use App\Models\Companies\CompanyOffice;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Models\Jobs\JobFormDepartment;
use App\Models\Jobs\JobListing;
use App\Models\Jobs\RecruitmentJobDetail;
use App\Models\Skills\Skill;
use App\Services\ContentManagement\RichTextDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class AdminJobFieldsTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/admin/jobs';

    public function test_lifecycle_counts_use_the_entire_filtered_scope_except_the_selected_tab(): void
    {
        Sanctum::actingAs($this->admin());
        $company = $this->employer()->company;
        $jobs = JobListing::factory()->for($company)->state(['title' => 'Repair shop', 'moderation_status' => ModerationStatus::Approved]);
        $jobs->published()->count(2)->create();
        $jobs->draft()->create();
        $jobs->archived()->create();
        $jobs->published()->create(['paused_at' => now()]);
        $jobs->published()->create(['expires_at' => now()->subDay()]);
        $jobs->published()->create(['status' => 'closed', 'closed_at' => now()]);
        $jobs->draft()->create(['moderation_status' => ModerationStatus::Hidden]);
        $jobs->create(['title' => 'Different', 'description' => 'Different']);
        JobListing::factory()->published()->create(['title' => 'Repair shop']);

        $counts = ['all' => 7, 'active' => 2, 'draft' => 1, 'closed' => 1, 'expired' => 1, 'paused' => 1, 'archived' => 1];
        foreach ([null, ...JobLifecycle::cases()] as $selected) {
            $url = self::API.'?'.http_build_query([
                'company' => $company->id, 'search' => 'Repair shop', 'moderation_status' => 'approved',
                'per_page' => 1, 'status' => $selected?->value,
            ]);
            $response = $this->getJson($url)->assertOk()->assertJsonCount(1, 'data')
                ->assertJsonPath('meta.total', $counts[$selected->value ?? 'all']);
            $this->assertEquals($counts, $response->json('meta.status_counts'));
            if ($selected) {
                $response->assertJsonPath('data.0.status', $selected->value);
            }
        }
        $this->getJson(self::API.'?search=not-a-matching-job-128')->assertOk()
            ->assertJsonPath('meta.status_counts.all', 0)->assertJsonPath('meta.status_counts.active', 0);
    }

    public function test_full_admin_form_creates_a_draft_then_updates_details_and_public_projections_without_publishing(): void
    {
        $company = $this->employer()->company;
        Sanctum::actingAs($this->admin());
        $skill = Skill::factory()->create();
        $this->getJson(self::API.'/form-options?company_id='.$company->id)->assertOk()
            ->assertJsonPath('data.company.id', $company->id)->assertJsonStructure(['data' => ['references', 'recruiters', 'salary_periods']]);
        $form = [
            'title' => 'Customer services', 'job_type_id' => JobType::factory()->create()->id, 'category_id' => Category::factory()->create()->id,
            'description' => RichTextDocument::fromPlainText('Manage the customer support team and coordinate responses to technical questions.'),
            'language' => 'en', 'work_mode' => 'remote', 'career_level' => 'senior',
            'priority' => 'high', 'openings' => 3, 'summary' => 'Team lead', 'experience_min' => 3,
            'requirements' => ['Experience leading a team'], 'required_skill_ids' => [$skill->id],
            'location' => ['country' => 'LT', 'city_name' => 'Kaunas'],
            'salary' => ['min' => '2200', 'max' => '2600', 'currency' => 'EUR', 'period' => 'monthly', 'visible' => true],
            'application' => ['method' => 'internal', 'resume_required' => false],
            'contact' => ['visibility' => 'hidden', 'name' => 'HR team'],
            'conditions' => ['weekly_hours' => 40], 'expires_on' => today()->addMonth()->toDateString(),
            'screening_questions' => [['id' => 'eligible', 'type' => 'boolean', 'label' => 'Can you start in June?']],
        ];
        $id = $this->postJson(self::API, ['company_id' => $company->id, 'form' => $form])
            ->assertCreated()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.city', 'Kaunas')
            ->assertJsonPath('data.currency', 'EUR')->assertJsonPath('data.skills.0.id', $skill->id)
            ->assertJsonPath('data.form.summary', 'Team lead')->json('data.id');
        $url = self::API.'/'.$id;
        $changes = ['openings' => 5, 'summary' => 'Technical team', 'conditions' => ['weekly_hours' => 32],
            'location' => ['country' => 'LT', 'city_name' => 'Vilnius'], 'experience_min' => 5];
        $this->putJson($url, ['form' => $changes])->assertOk()->assertJsonPath('data.status', 'draft');
        $this->getJson($url)->assertOk()->assertJsonPath('data.form.summary', 'Technical team')
            ->assertJsonPath('data.form.openings', 5)->assertJsonPath('data.city', 'Vilnius')
            ->assertJsonPath('data.form.conditions.weekly_hours', 32)->assertJsonPath('data.form.required_skill_ids', [$skill->id])
            ->assertJsonPath('data.form.application.resume_required', false)->assertJsonPath('data.form.contact.name', 'HR team')
            ->assertJsonPath('data.form.expires_on', $form['expires_on'])->assertJsonPath('data.form.screening_questions.0.id', 'eligible');
        $stored = JobListing::query()->findOrFail($id);
        $this->assertSame(5, $stored->matching_requirements['minimum_experience_years']);
        $this->assertSame(5, RecruitmentJobDetail::query()->findOrFail($id)->openings);
        $this->assertStringContainsString('Vilnius', $stored->location);
        $this->assertNull($stored->published_at);
        $this->assertSame(260000, $stored->jobFormDetails->salary_max_minor);

        $this->putJson($url, ['form' => ['salary' => ['min' => '3100']]])
            ->assertUnprocessable()->assertJsonValidationErrors('form.salary.max');
        $other = JobFormDepartment::query()->create(['company_id' => $this->employer()->company->id, 'name' => 'Other']);
        $this->putJson($url, ['form' => ['department_id' => $other->id]])->assertUnprocessable()->assertJsonValidationErrors('form.department_id');
        $this->putJson($url, ['form' => ['moderation_status' => 'approved']])->assertUnprocessable();
        $this->putJson($url, ['form' => ['summary' => 'Other'], 'status' => 'active'])->assertUnprocessable();
        $this->getJson($url)->assertOk()->assertJsonPath('data.form.summary', 'Technical team')->assertJsonPath('data.status', 'draft');
        $this->putJson($url, ['form' => ['salary' => ['min' => null, 'max' => null]], 'salary_range' => 'Negotiable'])
            ->assertOk()->assertJsonPath('data.salary_range', 'Negotiable')->assertJsonPath('data.currency', null);
        $this->assertNull($stored->refresh()->jobFormDetails->salary_max_minor);
    }

    public function test_office_options_include_the_selected_office_and_all_pages_for_its_company_only(): void
    {
        Sanctum::actingAs($this->admin());
        $company = $this->employer()->company;
        CompanyOffice::factory()->for($company)->count(100)->create(['name' => 'Branch']);
        $selected = CompanyOffice::factory()->for($company)->create(['name' => 'Selected office', 'is_public' => false]);
        $foreign = CompanyOffice::factory()->create(['name' => 'Other company office']);
        $url = self::API.'/form-options?company_id='.$company->id;
        $this->getJson($url.'&company_office_id='.$foreign->id)->assertOk()
            ->assertJsonCount(100, 'data.company_offices')->assertJsonPath('data.next_page', 2)->assertDontSee('Other company office');
        $this->getJson($url.'&company_office_id='.$selected->id)->assertOk()
            ->assertJsonPath('data.company_offices.100.id', $selected->id)->assertJsonPath('data.company_offices.100.location', null);
        $this->getJson($url.'&page=2')->assertOk()->assertJsonCount(1, 'data.company_offices')
            ->assertJsonPath('data.company_offices.0.id', $selected->id)->assertJsonMissingPath('data.next_page');
    }

    public function test_sensitive_form_and_options_are_only_available_to_authorized_job_editors(): void
    {
        $job = JobListing::factory()->draft()->create();
        $moderator = $this->admin();
        $moderator->forceFill(['admin_level' => AdminLevel::Moderator])->save();
        Sanctum::actingAs($moderator);
        $this->getJson(self::API.'/'.$job->id)->assertOk()->assertJsonMissingPath('data.form')->assertJsonMissingPath('data.skills');
        $this->getJson(self::API.'/form-options?company_id='.$job->company_id)->assertForbidden();
        $this->putJson(self::API.'/'.$job->id, ['form' => ['openings' => 3]])->assertForbidden();
        Sanctum::actingAs($this->admin());
        $this->getJson(self::API.'/form-options')->assertUnprocessable()->assertJsonValidationErrors('company_id');
    }
}
