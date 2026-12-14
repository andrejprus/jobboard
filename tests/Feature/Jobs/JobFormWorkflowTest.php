<?php

namespace Tests\Feature\Jobs;

use App\Actions\JobCategories\ImportLpkCatalog;
use App\Enums\Jobs\JobStatus;
use App\Models\Applications\Application;
use App\Models\Companies\CompanyAdminReview;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Geography\Country;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobFormDepartment;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobFormDraft;
use App\Models\Jobs\JobListing;
use App\Models\Jobs\RecruitmentJobDetail;
use App\Models\Skills\Skill;
use App\Models\Users\User;
use App\Services\JobCategories\LpkDataset;
use App\Support\Jobs\ScreeningQuestions;
use Database\Factories\JobCategories\CatalogOccupation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class JobFormWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/employer/job-form';

    public function test_occupation_branch_is_validated_and_search_uses_the_published_identity(): void
    {
        Sanctum::actingAs($this->employer());
        $form = $this->complete();
        $category = $this->catalogEntry('categories', 'fixture-category', null, $form['category_id']);
        $branch = $this->catalogEntry('subcategories', 'fixture-branch', $category);
        $other = $this->catalogEntry('subcategories', 'fixture-other', $category);
        $extraCategory = Category::factory()->create()->id;
        $profession = $this->catalogEntry('professions', 'fixture-occupation', $branch);
        $specialization = $this->catalogEntry('positions', 'fixture-specialization', $profession);
        $certificate = $this->catalogEntry('certifications', 'fixture-certification');
        $form += [
            'subcategory_id' => $branch,
            'profession_id' => $profession,
            'specialization_id' => $specialization,
            'additional_category_ids' => [(string) $extraCategory],
            'required_certification_ids' => [$certificate],
        ];
        $this->postJson(self::API.'/drafts', ['form' => [...$form, 'subcategory_id' => $other]])
            ->assertUnprocessable()->assertJsonValidationErrors('form.profession_id');
        $this->postJson(self::API.'/drafts', ['form' => [...$form, 'specialization_id' => $other]])
            ->assertUnprocessable()->assertJsonValidationErrors('form.specialization_id');
        $this->postJson(self::API.'/drafts', ['form' => [...$form, 'preferred_certification_ids' => [$certificate]]])
            ->assertUnprocessable()->assertJsonValidationErrors('form.preferred_certification_ids.0');

        $draft = $this->postJson(self::API.'/drafts', ['form' => $form])->assertCreated()
            ->assertJsonPath('data.form.profession_id', $profession)
            ->assertJsonPath('data.form.specialization_id', $specialization)
            ->json('data');
        $job = $this->postJson(self::API.'/drafts/'.$draft['id'].'/publish', ['revision' => $draft['revision']])
            ->assertOk()->json('data.published_job');
        $this->assertSame($profession, JobFormDetails::query()->findOrFail($job['id'])->profession_id);
        $this->getJson('/api/v1/public/jobs?profession_id='.$profession)->assertOk()
            ->assertJsonPath('data.0.id', $job['id']);
        $this->getJson('/api/v1/public/jobs?category_id='.$extraCategory)->assertOk()
            ->assertJsonPath('data.0.id', $job['id']);
    }

    private function catalogEntry(string $kind, string $code, ?int $parent = null, ?int $native = null): int
    {
        return ReferenceEntry::query()->insertGetId([
            'kind' => $kind, 'code' => $code, 'name' => $code, 'parent_id' => $parent, 'native_id' => $native,
        ]);
    }

    public function test_editor_uses_localized_active_catalog_codes_and_retains_previous_values(): void
    {
        $owner = $this->employer();
        Sanctum::actingAs($owner);
        $catalog = ReferenceEntry::query();
        foreach (['experience_levels' => 'principal', 'benefits' => 'home_office_budget'] as $kind => $code) {
            $catalog->insert(['kind' => $kind, 'code' => $code, 'name' => 'Default '.$code, 'labels' => json_encode(['lt' => 'LT '.$code]), 'active' => true]);
        }

        $this->getJson(self::API.'/options', ['Accept-Language' => 'lt'])
            ->assertOk()->assertJsonFragment(['code' => 'principal', 'name' => 'LT principal'])
            ->assertJsonFragment(['code' => 'home_office_budget', 'name' => 'LT home_office_budget']);

        $form = [...$this->complete(), 'career_level' => 'principal', 'benefit_codes' => ['home_office_budget'], 'benefits' => ['Existing custom benefit']];
        $this->postJson(self::API.'/drafts', ['form' => [...$form, 'benefit_codes' => ['home_office_budget', 'HOME_OFFICE_BUDGET']]])
            ->assertUnprocessable()->assertJsonValidationErrors('form.benefit_codes.0');
        $draft = $this->postJson(self::API.'/drafts', ['form' => $form])->assertCreated()->json('data.id');
        $job = $this->postJson(self::API.'/drafts/'.$draft.'/publish', ['revision' => 1])->assertOk()->json('data.published_job.id');
        $this->getJson(self::API.'/jobs/'.$job)->assertOk()->assertJsonPath('data.form.benefit_codes.0', 'home_office_budget')
            ->assertJsonPath('data.form.benefits.0', 'Existing custom benefit');

        $catalog->whereIn('code', ['principal', 'home_office_budget'])->update(['active' => false]);
        $editing = $this->postJson(self::API.'/drafts', ['job_id' => $job, 'form' => [...$form, 'title' => 'Updated position']])
            ->assertCreated()->json('data.id');
        $this->postJson(self::API.'/drafts/'.$editing.'/publish', ['revision' => 1])->assertOk();

        $new = $this->postJson(self::API.'/drafts', ['form' => $form])->assertCreated()->json('data.id');
        $this->postJson(self::API.'/drafts/'.$new.'/publish', ['revision' => 1])->assertUnprocessable()
            ->assertJsonValidationErrors(['form.career_level', 'form.benefit_codes.0']);
    }

    public function test_editor_publishes_dynamic_work_formats_and_keeps_existing_inactive_codes(): void
    {
        Sanctum::actingAs($this->employer());
        $catalog = ReferenceEntry::query();
        $catalog->insert(['kind' => 'work_formats', 'code' => 'field_based', 'name' => 'Field based', 'active' => true]);
        $form = [...$this->complete(), 'work_format' => 'field_based', 'location' => ['country' => 'LT', 'city_name' => 'Vilnius']];

        $draft = $this->postJson(self::API.'/drafts', ['form' => $form])->assertCreated()->json('data.id');
        $job = $this->postJson(self::API.'/drafts/'.$draft.'/publish', ['revision' => 1])->assertOk()->json('data.published_job');
        $this->getJson('/api/v1/public/jobs/'.$job['slug'])->assertOk()->assertJsonPath('data.form.work_format', 'field_based');

        $catalog->where(['kind' => 'work_formats', 'code' => 'field_based'])->update(['active' => false]);
        $editing = $this->postJson(self::API.'/drafts', ['job_id' => $job['id'], 'form' => ['title' => 'Revised position']])
            ->assertCreated()->json('data.id');
        $this->postJson(self::API.'/drafts/'.$editing.'/publish', ['revision' => 1, 'intent' => 'save'])->assertOk();

        $new = $this->postJson(self::API.'/drafts', ['form' => $form])->assertCreated()->json('data.id');
        $this->postJson(self::API.'/drafts/'.$new.'/publish', ['revision' => 1])->assertUnprocessable()
            ->assertJsonValidationErrors('form.work_format');
    }

    public function test_closed_work_mode_accepts_office_and_rejects_noncanonical_values(): void
    {
        $employer = $this->employer();
        $this->actingAs($employer);
        $form = $this->complete();
        unset($form['work_format']);

        $this->postJson(self::API.'/drafts', ['form' => [...$form, 'work_mode' => 'field_based']])
            ->assertUnprocessable()->assertJsonValidationErrors('form.work_mode');
        $this->postJson(self::API.'/drafts', ['form' => [...$form, 'work_mode' => 'office']])
            ->assertCreated()->assertJsonPath('data.form.work_format', 'onsite')->assertJsonMissingPath('data.form.work_mode');
    }

    public function test_editor_pages_company_departments_and_eligible_recruiters_and_resolves_current_choices(): void
    {
        $owner = $this->employer(['name' => 'A Company Owner']);
        $other = $this->employer();
        $company = $owner->company->id;
        $departments = [];
        foreach (range(1, 51) as $number) {
            $departments[] = JobFormDepartment::query()->insertGetId(['company_id' => $company, 'name' => sprintf('Department %02d', $number)]);
        }
        $foreign = JobFormDepartment::query()->insertGetId(['company_id' => $other->company->id, 'name' => 'Foreign department']);
        foreach (range(1, 50) as $number) {
            $recruiter = User::factory()->employer()->create(['name' => sprintf('Recruiter %02d', $number)]);
            CompanyMember::query()->create([
                'company_id' => $company, 'user_id' => $recruiter->id, 'role' => 'recruiter',
                'active' => true, 'permissions' => [], 'joined_at' => now(),
            ]);
        }

        Sanctum::actingAs($owner);
        $url = self::API.'/options';
        $this->getJson($url.'?department_id='.$departments[50].'&recruiter_id='.$recruiter->id)->assertOk()
            ->assertJsonCount(50, 'data.departments')->assertJsonCount(50, 'data.recruiters')
            ->assertJsonPath('data.next_page', 2)->assertJsonPath('data.selected_department.id', $departments[50])
            ->assertJsonPath('data.selected_recruiter.id', $recruiter->id);
        $this->getJson($url.'?page=2')->assertOk()->assertJsonCount(1, 'data.departments')
            ->assertJsonCount(1, 'data.recruiters')->assertJsonPath('data.recruiters.0.id', $recruiter->id)->assertJsonMissingPath('data.next_page');
        $this->getJson($url.'?department_id='.$foreign.'&recruiter_id='.$other->id)->assertOk()
            ->assertJsonMissingPath('data.selected_department')->assertJsonMissingPath('data.selected_recruiter');
        $this->getJson($url.'?page=0&recruiter_id=-1')->assertUnprocessable()->assertJsonValidationErrors(['page', 'recruiter_id']);
    }

    public function test_incomplete_draft_is_private_and_requires_the_latest_revision_to_publish(): void
    {
        $owner = $this->employer();
        $other = $this->employer();
        Sanctum::actingAs($owner);
        $draft = $this->postJson(self::API.'/drafts', ['form' => ['title' => 'Platform engineer']])
            ->assertCreated()->assertJsonPath('data.revision', 1)->json('data.id');
        $url = self::API.'/drafts/'.$draft;
        $this->getJson(self::API.'/drafts')->assertOk()->assertJsonCount(1, 'data');
        $this->assertDatabaseCount(JobListing::class, 0);
        $this->postJson($url.'/publish', ['revision' => 1])->assertUnprocessable()
            ->assertJsonValidationErrors(['form.description', 'form.category_id', 'form.job_type_id']);
        $this->patchJson($url, ['revision' => 1, 'form' => $this->complete()])->assertOk()->assertJsonPath('data.revision', 2);
        $this->patchJson($url, ['revision' => 1, 'form' => ['title' => 'Outdated tab']])->assertConflict();
        $this->postJson($url.'/publish', ['revision' => 1])->assertConflict();

        Sanctum::actingAs($other);
        $this->getJson($url)->assertNotFound();
        $this->patchJson($url, ['revision' => 2, 'form' => ['title' => 'Other tenant']])->assertNotFound();

        Sanctum::actingAs($owner);
        $job = $this->postJson($url.'/publish', ['revision' => 2])->assertOk()
            ->assertJsonPath('data.status', 'published')->json('data.published_job.id');
        $this->postJson($url.'/publish', ['revision' => 2])->assertOk()->assertJsonPath('data.published_job.id', $job);
        $this->assertDatabaseCount(JobListing::class, 1);
        $this->assertDatabaseHas(JobListing::class, ['id' => $job, 'company_id' => $owner->company->id, 'status' => 'active']);
        $this->assertDatabaseHas(RecruitmentJobDetail::class, ['job_id' => $job, 'priority' => 'high', 'openings' => 3]);
    }

    public function test_separate_publication_and_application_dates_preserve_the_editor_fields(): void
    {
        $this->freezeTime();
        $owner = $this->employer();
        Sanctum::actingAs($owner);
        $form = $this->complete();
        $deadline = now()->addDays(2)->toDateString();
        $expiry = now()->addDays(7)->toDateString();
        $form['expires_on'] = $expiry;
        $form['location'] = ['country' => 'LT', 'address' => 'Vilniaus g. 1', 'postal_code' => '01119'];
        $form['conditions'] = [
            'application_deadline' => $deadline, 'schedule_type' => 'flexible',
            'probation_period' => 6, 'probation_period_unit' => 'weeks',
            'business_travel_required' => true, 'travel_percent' => 10,
        ];
        $form['application'] = ['method' => 'internal', 'resume_required' => false];
        $form['salary'] = ['min' => '1000.20', 'currency' => 'EUR', 'period' => 'monthly', 'visible' => true];
        $draft = $this->postJson(self::API.'/drafts', ['form' => $form])->assertCreated()->json('data.id');
        $job = $this->postJson(self::API.'/drafts/'.$draft.'/publish', ['revision' => 1])->assertOk()->json('data.published_job');

        $this->getJson(self::API.'/jobs/'.$job['id'])->assertOk()
            ->assertJsonPath('data.form.expires_on', $expiry)
            ->assertJsonPath('data.form.conditions.application_deadline', $deadline)
            ->assertJsonPath('data.form.conditions.probation_period_unit', 'weeks')
            ->assertJsonPath('data.form.location.address', 'Vilniaus g. 1');
        $this->assertSame($expiry, JobListing::findOrFail($job['id'])->expires_at->toDateString());
        $this->assertSame(100020, JobFormDetails::findOrFail($job['id'])->salary_min_minor);
        $this->travel(3)->days();
        $this->getJson('/api/v1/public/jobs/'.$job['slug'])->assertOk()
            ->assertJsonPath('data.accepts_applications', false)
            ->assertJsonPath('data.form.location.address', 'Vilniaus g. 1');
        $edit = $this->postJson(self::API.'/drafts', ['job_id' => $job['id'], 'form' => ['title' => 'Updated engineer']])
            ->assertCreated()->json('data.id');
        $this->postJson(self::API.'/drafts/'.$edit.'/publish', ['revision' => 1, 'intent' => 'save'])->assertOk();
        Sanctum::actingAs($this->seeker());
        $this->postJson('/api/v1/candidate/jobs/'.$job['id'].'/apply')->assertUnprocessable();
        $this->assertDatabaseCount(Application::class, 0);
    }

    public function test_draft_postal_format_and_publication_cross_field_limits(): void
    {
        Sanctum::actingAs($this->employer());
        Country::factory()->create(['code' => 'GB', 'is_active' => true]);
        $this->postJson(self::API.'/drafts', ['form' => ['location' => ['country' => 'LT', 'postal_code' => 'SW1A 1AA']]])
            ->assertUnprocessable()->assertJsonValidationErrors('form.location.postal_code');
        $this->postJson(self::API.'/drafts', ['form' => ['location' => ['country' => 'GB', 'postal_code' => 'sw1a 1aa']]])
            ->assertCreated();
        $this->postJson(self::API.'/drafts', ['form' => ['location' => ['postal_code' => '01119']]])->assertCreated();
        $this->postJson(self::API.'/drafts', ['form' => ['published_at' => '2025-01-01', 'status' => 'active']])
            ->assertUnprocessable();

        $form = $this->complete();
        $form['expires_on'] = now()->addDay()->toDateString();
        $form['conditions'] = [
            'application_deadline' => now()->addDays(2)->toDateString(),
            'probation_period' => 6, 'business_travel_required' => false, 'travel_percent' => 10,
        ];
        $draft = $this->postJson(self::API.'/drafts', ['form' => $form])->assertCreated()->json('data.id');
        $this->postJson(self::API.'/drafts/'.$draft.'/publish', ['revision' => 1])->assertUnprocessable()
            ->assertJsonValidationErrors([
                'form.expires_on', 'form.conditions.probation_period_unit', 'form.conditions.travel_percent',
            ]);
    }

    public function test_a_selected_city_uses_its_catalog_name_instead_of_the_request_label(): void
    {
        Sanctum::actingAs($this->employer());
        $region = $this->geographicRegion('LT', 'LT-KU', 'Kauno apskritis');
        $city = $this->geographicCity($region, 'Kaunas');
        $form = $this->complete();
        $form['work_format'] = 'onsite';
        $form['location'] = ['country' => 'LT', 'region_id' => $region->id, 'city_id' => $city->id, 'city_name' => 'Vilnius'];
        $draft = $this->postJson(self::API.'/drafts', ['form' => $form])->assertCreated()
            ->assertJsonPath('data.form.location.city_name', 'Kaunas')->json('data.id');
        DB::enableQueryLog();
        $job = $this->postJson(self::API.'/drafts/'.$draft.'/publish', ['revision' => 1])->assertOk()->json('data.published_job');
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();
        foreach (['countries', 'regions', 'cities'] as $table) {
            $reads = array_filter($queries, fn (string $sql) => str_contains($sql, 'from "'.$table.'"'));
            $this->assertCount(1, $reads, $table);
        }
        $this->getJson('/api/v1/public/jobs/'.$job['slug'])->assertOk()
            ->assertJsonPath('data.city', 'Kaunas')->assertJsonPath('data.form.location.city_name', 'Kaunas');
    }

    public function test_additional_workplaces_survive_draft_publication_and_legacy_updates(): void
    {
        Sanctum::actingAs($this->employer());
        $primaryRegion = $this->geographicRegion('LT', 'LT-VL', 'Vilniaus apskritis');
        $primaryCity = $this->geographicCity($primaryRegion, 'Vilnius');
        $secondaryRegion = $this->geographicRegion('LT', 'LT-KU', 'Kauno apskritis');
        $secondaryCity = $this->geographicCity($secondaryRegion, 'Kaunas');
        $location = ['country' => 'LT', 'region_id' => $primaryRegion->id, 'city_id' => $primaryCity->id];
        $additional = ['country' => 'LT', 'region_id' => $secondaryRegion->id, 'city_id' => $secondaryCity->id];
        $form = [...$this->complete(), 'work_format' => 'onsite', 'location' => $location,
            'additional_locations' => [[...$additional, 'city_name' => 'Wrong name']]];
        $draft = $this->postJson(self::API.'/drafts', ['form' => $form])->assertCreated()
            ->assertJsonPath('data.form.additional_locations.0.city_name', 'Kaunas')->json('data.id');
        $this->getJson(self::API.'/drafts/'.$draft)->assertOk()
            ->assertJsonPath('data.form.additional_locations.0.city_id', $secondaryCity->id);

        $job = $this->postJson(self::API.'/drafts/'.$draft.'/publish', ['revision' => 1])->assertOk()->json('data.published_job');
        $public = '/api/v1/public/jobs/'.$job['slug'];
        $this->getJson($public)->assertOk()->assertJsonPath('data.city', 'Vilnius')
            ->assertJsonPath('data.form.location.city_name', 'Vilnius')
            ->assertJsonPath('data.form.additional_locations', [[...$additional, 'city_name' => 'Kaunas']]);
        $editing = $this->postJson(self::API.'/drafts', ['job_id' => $job['id'], 'form' => ['location' => $location]])
            ->assertCreated()->assertJsonPath('data.form.additional_locations.0.city_id', $secondaryCity->id)->json('data.id');
        $this->patchJson(self::API.'/drafts/'.$editing, ['form' => ['additional_locations' => []], 'revision' => 1])
            ->assertOk()->assertJsonPath('data.form.additional_locations', []);
        $this->getJson($public)->assertOk()->assertJsonPath('data.form.additional_locations.0.city_name', 'Kaunas');
        $this->postJson(self::API.'/drafts/'.$editing.'/publish', ['revision' => 2, 'intent' => 'save'])->assertOk();
        $this->getJson($public)->assertOk()->assertJsonMissingPath('data.form.additional_locations');
    }

    public function test_additional_workplaces_validate_hierarchy_and_publication_completeness(): void
    {
        Sanctum::actingAs($this->employer());
        $region = $this->geographicRegion('LT', 'LT-KU', 'Kauno apskritis');
        $city = $this->geographicCity($region, 'Kaunas');
        $other = $this->geographicRegion('LT', 'LT-VL', 'Vilniaus apskritis');
        $place = ['country' => 'LT', 'region_id' => $region->id, 'city_id' => $city->id];

        $this->postJson(self::API.'/drafts', ['form' => ['additional_locations' => [[...$place, 'region_id' => $other->id]]]])
            ->assertUnprocessable()->assertJsonValidationErrors('form.additional_locations.0.city_id');
        $this->postJson(self::API.'/drafts', ['form' => ['location' => $place, 'additional_locations' => [$place]]])
            ->assertUnprocessable()->assertJsonValidationErrors('form.additional_locations.0.city_id');
        $this->postJson(self::API.'/drafts', ['form' => ['additional_locations' => [$place, $place]]])
            ->assertUnprocessable()->assertJsonValidationErrors('form.additional_locations.1.city_id');
        $this->postJson(self::API.'/drafts', ['form' => ['additional_locations' => [[...$place, 'private_note' => 'internal']]]])
            ->assertUnprocessable()->assertJsonValidationErrors('form.additional_locations.0');
        $draft = $this->postJson(self::API.'/drafts', ['form' => [
            ...$this->complete(), 'additional_locations' => [['country' => 'LT', 'region_id' => $region->id]],
        ]])->assertCreated()->json('data.id');
        $this->postJson(self::API.'/drafts/'.$draft.'/publish', ['revision' => 1])->assertUnprocessable()
            ->assertJsonValidationErrors('form.additional_locations.0.city_id');
    }

    public function test_application_deadline_is_an_exact_instant_and_does_not_end_publication(): void
    {
        $this->travelTo(now()->setTime(12, 0));
        Sanctum::actingAs($this->employer());
        $form = $this->complete();
        $form['conditions'] = ['starts_on' => today()->toDateString(), 'application_deadline' => now()->subMinute()->toIso8601String()];
        $draft = $this->postJson(self::API.'/drafts', ['form' => $form])->assertCreated()->json('data.id');
        $url = self::API.'/drafts/'.$draft;
        $this->postJson($url.'/publish', ['revision' => 1])->assertUnprocessable()
            ->assertJsonValidationErrors('form.conditions.application_deadline');

        $deadline = now()->addMinutes(30)->setTimezone('Europe/Vilnius')->toIso8601String();
        $this->patchJson($url, ['revision' => 1, 'form' => ['conditions' => ['application_deadline' => $deadline]]])
            ->assertOk()->assertJsonPath('data.form.conditions.application_deadline', $deadline);
        $job = $this->postJson($url.'/publish', ['revision' => 2])->assertOk()->json('data.published_job');
        $this->assertNull(JobListing::findOrFail($job['id'])->expires_at);

        $public = '/api/v1/public/jobs/'.$job['slug'];
        $catalog = '/api/v1/public/jobs?q=Platform%20engineer';
        $this->getJson($public)->assertOk()->assertJsonPath('data.accepts_applications', true);
        $this->getJson($catalog)->assertOk()->assertJsonPath('data.0.card.application_deadline_passed', false);
        $this->travel(31)->minutes();
        $this->getJson($public)->assertOk()->assertJsonPath('data.accepts_applications', false);
        $this->getJson($catalog)->assertOk()->assertJsonPath('data.0.card.application_deadline_passed', true);
        $edit = $this->postJson(self::API.'/drafts', ['job_id' => $job['id'], 'form' => ['conditions' => [
            'application_deadline' => now()->subSeconds(30)->toIso8601String(),
        ]]])->assertCreated()->json('data.id');
        $errors = $this->postJson(self::API.'/drafts/'.$edit.'/publish', ['revision' => 1, 'intent' => 'save'])
            ->assertUnprocessable()->assertJsonValidationErrors('form.conditions.application_deadline')->json('errors');
        $this->assertSame(['Choose an application deadline in the future.'], $errors['form.conditions.application_deadline']);

        Sanctum::actingAs($this->seeker());
        $this->postJson('/api/v1/candidate/jobs/'.$job['id'].'/apply')->assertUnprocessable();
        $this->assertDatabaseCount(Application::class, 0);
    }

    public function test_editor_rejects_malformed_deadlines_and_fractional_years_and_accepts_positive_working_hours(): void
    {
        Sanctum::actingAs($this->employer());
        foreach (['2027-02-29', '2028-02-29T24:00:00Z', '2028-02-29T12:00', 'tomorrow'] as $invalid) {
            $this->postJson(self::API.'/drafts', ['form' => ['conditions' => ['application_deadline' => $invalid]]])
                ->assertUnprocessable()->assertJsonValidationErrors('form.conditions.application_deadline');
        }
        $this->postJson(self::API.'/drafts', ['form' => ['experience_min' => 0.5, 'experience_max' => true, 'conditions' => ['weekly_hours' => 0]]])
            ->assertUnprocessable()->assertJsonValidationErrors(['form.experience_min', 'form.experience_max', 'form.conditions.weekly_hours']);
        $this->postJson(self::API.'/drafts', ['form' => [
            'experience_min' => '0', 'experience_max' => 60,
            'conditions' => ['weekly_hours' => 0.5, 'application_deadline' => '2028-02-29T12:00:00.000Z'],
        ]])->assertCreated()
            ->assertJsonPath('data.form.experience_min', 0)->assertJsonPath('data.form.conditions.weekly_hours', 0.5);
    }

    public function test_large_editor_collections_publish_and_round_trip_without_truncation(): void
    {
        Sanctum::actingAs($this->employer());
        $region = $this->geographicRegion('LT', 'LT-KU', 'Kauno apskritis');
        $places = array_map(fn (int $i) => [
            'country' => 'LT', 'region_id' => $region->id, 'city_id' => $this->geographicCity($region, 'Town '.$i)->id,
        ], range(1, 13));
        $skills = Skill::factory()->count(63)->create()->modelKeys();
        $categories = Category::factory()->count(14)->create()->modelKeys();
        $certifications = array_map(fn (int $i) => $this->catalogEntry('certifications', 'certificate-'.$i), range(1, 25));
        $choices = array_map(fn (int $i) => 'Option '.$i, range(1, 37));
        $questions = array_map(fn (int $i) => [
            'id' => 'field-'.$i, 'label' => 'Field '.$i, 'type' => 'multiple', 'required' => false, 'choices' => $choices,
        ], range(1, 13));
        $form = [
            ...$this->complete(), 'additional_locations' => $places, 'openings' => 1300,
            'required_skill_ids' => $skills, 'additional_category_ids' => $categories,
            'required_certification_ids' => $certifications, 'screening_questions' => $questions,
            'responsibilities' => array_map(fn (int $i) => 'Duty '.$i, range(1, 53)),
        ];
        $draft = $this->postJson(self::API.'/drafts', ['form' => $form])->assertCreated()->json('data.id');
        $job = $this->postJson(self::API.'/drafts/'.$draft.'/publish', ['revision' => 1])->assertOk()->json('data.published_job');
        $this->getJson(self::API.'/jobs/'.$job['id'])->assertOk()->assertJsonPath('data.form.openings', 1300);
        $this->getJson('/api/v1/public/jobs/'.$job['slug'])->assertOk()
            ->assertJsonPath('data.form.additional_locations.12.city_name', 'Town 13')
            ->assertJsonPath('data.form.required_skill_ids', $skills)
            ->assertJsonCount(14, 'data.form.additional_category_ids')
            ->assertJsonCount(25, 'data.form.required_certification_ids')
            ->assertJsonCount(53, 'data.form.responsibilities')
            ->assertJsonPath('data.screening_questions.12.choices', $choices);
        $this->getJson('/api/v1/public/jobs?'.http_build_query(['skills' => $skills, 'certifications' => $certifications]))
            ->assertOk()->assertJsonPath('data.0.id', $job['id']);
        $answers = ScreeningQuestions::validateAnswers($questions, ['field-13' => $choices]);
        self::assertSame($choices, $answers[12]['answer']);
    }

    public function test_drafts_enforce_unique_skills_across_both_lists(): void
    {
        Sanctum::actingAs($this->employer());
        $this->postJson(self::API.'/drafts', ['form' => ['required_skill_ids' => [1], 'preferred_skill_ids' => [1]]])
            ->assertUnprocessable()->assertJsonValidationErrors('form.preferred_skill_ids');
        $draft = $this->postJson(self::API.'/drafts', ['form' => ['required_skill_ids' => [1]]])->assertCreated()->json('data.id');
        $url = self::API.'/drafts/'.$draft;
        $this->patchJson($url, ['revision' => 1, 'form' => ['preferred_skill_ids' => [1]]])
            ->assertUnprocessable()->assertJsonValidationErrors('form.preferred_skill_ids');
        $this->getJson($url)->assertOk()->assertJsonPath('data.revision', 1)->assertJsonMissingPath('data.form.preferred_skill_ids');
    }

    public function test_public_projection_hides_salary_amount_and_private_contact_fields(): void
    {
        $owner = $this->employer();
        Sanctum::actingAs($owner);
        $data = $this->complete();
        $data['salary'] = ['min' => '3500.25', 'max' => '4900.75', 'currency' => 'EUR', 'period' => 'monthly', 'basis' => 'gross', 'visible' => false];
        $data['contact'] = ['visibility' => 'internal', 'email' => 'private-hr@example.test'];
        $draft = $this->postJson(self::API.'/drafts', ['form' => $data])->assertCreated()->json('data.id');
        $jobId = $this->postJson(self::API.'/drafts/'.$draft.'/publish', ['revision' => 1])->assertOk()->json('data.published_job.id');
        $job = JobListing::findOrFail($jobId);
        $this->assertNull($job->salary_range);
        $this->assertNull($job->currency);
        $projection = JobFormDetails::publicFor($job);
        $this->assertNull($projection['salary']);
        $this->assertNull($projection['contact']);
        $this->assertArrayNotHasKey('recruiter_id', $projection);
        $this->assertSame('3500.25', JobFormDetails::find($jobId)->data['salary']['min']);
    }

    public function test_single_salary_bounds_are_stored_at_the_currency_precision(): void
    {
        Sanctum::actingAs($this->employer());
        foreach ([
            ['min', '0', 'JPY', 0],
            ['max', '1000.125', 'KWD', 1000125],
        ] as [$bound, $amount, $currency, $minor]) {
            $form = $this->complete();
            $form['salary'] = [$bound => $amount, 'currency' => $currency, 'period' => 'hourly', 'visible' => true];
            $draft = $this->postJson(self::API.'/drafts', ['form' => $form])->assertCreated()->json('data.id');
            $job = $this->postJson(self::API.'/drafts/'.$draft.'/publish', ['revision' => 1])->assertOk()->json('data.published_job');
            $details = JobFormDetails::findOrFail($job['id']);
            $this->assertSame($minor, $details->{'salary_'.$bound.'_minor'});
            $this->assertNull($details->{$bound === 'min' ? 'salary_max_minor' : 'salary_min_minor'});
            $this->getJson('/api/v1/public/jobs/'.$job['slug'])->assertOk()
                ->assertJsonPath('data.form.salary.'.$bound, $amount);
        }
        $this->postJson(self::API.'/drafts', ['form' => ['salary' => ['min' => '1000.01', 'currency' => 'JPY']]])
            ->assertUnprocessable()->assertJsonValidationErrors('form.salary.min');
    }

    public function test_duplicate_does_not_restore_removed_structured_salary_from_the_source(): void
    {
        $owner = $this->employer();
        Sanctum::actingAs($owner);
        $form = $this->complete();
        $form['salary'] = ['min' => '3500.25', 'max' => '4900.75', 'currency' => 'EUR', 'period' => 'monthly', 'visible' => true];
        $draft = $this->postJson(self::API.'/drafts', ['form' => $form])->assertCreated()->json('data.id');
        $source = $this->postJson(self::API.'/drafts/'.$draft.'/publish', ['revision' => 1])->assertOk()->json('data.published_job');
        $copy = $this->postJson(self::API.'/jobs/'.$source['id'].'/duplicate')->assertCreated()->json('data.id');
        $this->patchJson(self::API.'/drafts/'.$copy, ['revision' => 1, 'form' => [
            'salary' => ['min' => null, 'max' => null, 'negotiable' => true, 'visible' => true],
        ]])->assertOk()->assertJsonPath('data.form.salary.min', null)->assertJsonPath('data.form.salary.max', null);
        $published = $this->postJson(self::API.'/drafts/'.$copy.'/publish', ['revision' => 2])->assertOk()->json('data.published_job');

        foreach (['/api/jobs/', '/api/v1/public/jobs/'] as $prefix) {
            $this->getJson($prefix.$published['slug'])->assertOk()->assertJsonPath('data.salary_range', null)
                ->assertJsonPath('data.currency', null)->assertJsonPath('data.form.salary.negotiable', true);
        }
        $this->getJson('/api/v1/public/jobs/'.$source['slug'])->assertOk()->assertJsonPath('data.form.salary.min', '3500.25');
        $this->assertDatabaseHas(JobFormDetails::class, ['job_id' => $published['id'], 'salary_min_minor' => null, 'salary_max_minor' => null]);

        $legacy = JobListing::factory()->for($owner->company)->create(['salary_range' => 'Salary depends on experience', 'currency' => 'EUR']);
        $legacyDraft = $this->postJson(self::API.'/drafts', ['job_id' => $legacy->id, 'form' => $this->complete()])->assertCreated()->json('data.id');
        $this->postJson(self::API.'/drafts/'.$legacyDraft.'/publish', ['revision' => 1, 'intent' => 'save'])->assertOk();
        $this->getJson('/api/v1/public/jobs/'.$legacy->slug)->assertOk()->assertJsonPath('data.salary_range', 'Salary depends on experience');
    }

    public function test_publication_requires_currency_and_period_when_salary_contains_an_amount(): void
    {
        Sanctum::actingAs($this->employer());
        $form = [...$this->complete(), 'salary' => ['min' => '0', 'visible' => true]];
        $draft = $this->postJson(self::API.'/drafts', ['form' => $form])->assertCreated()->json('data.id');
        $publish = self::API.'/drafts/'.$draft.'/publish';
        $this->postJson($publish, ['revision' => 1])->assertUnprocessable()
            ->assertJsonValidationErrors(['form.salary.currency', 'form.salary.period']);
        $this->assertDatabaseCount(JobListing::class, 0);

        $this->patchJson(self::API.'/drafts/'.$draft, ['revision' => 1, 'form' => [
            'salary' => ['min' => null, 'negotiable' => true, 'visible' => true],
        ]])->assertOk();
        $published = $this->postJson($publish, ['revision' => 2])->assertOk()->json('data.published_job');
        $this->getJson('/api/v1/public/jobs/'.$published['slug'])->assertOk()->assertJsonPath('data.salary_range', null)
            ->assertJsonPath('data.form.salary', ['min' => null, 'negotiable' => true]);
    }

    public function test_cabinet_details_show_formatting_and_public_detail_follows_plain_legacy_updates(): void
    {
        $owner = $this->employer();
        Sanctum::actingAs($owner);
        $form = $this->complete();
        $form['description']['content'][0]['content'][0]['marks'] = [['type' => 'bold']];
        $form['hiring_process_document'] = ['type' => 'doc', 'content' => [[
            'type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Meet the team', 'marks' => [['type' => 'italic']]]],
        ]]];
        $draft = $this->postJson(self::API.'/drafts', ['form' => $form])->assertCreated()->json('data.id');
        $job = $this->postJson(self::API.'/drafts/'.$draft.'/publish', ['revision' => 1])->assertOk()->json('data.published_job');

        $this->getJson('/api/v1/employer/jobs/'.$job['id'])->assertOk()
            ->assertJsonPath('data.form.description', $form['description'])
            ->assertJsonPath('data.form.hiring_process_document', $form['hiring_process_document']);

        Sanctum::actingAs($this->admin());
        $this->getJson('/api/v1/admin/jobs/'.$job['id'])->assertOk()
            ->assertJsonPath('data.description_document', $form['description']);

        Sanctum::actingAs($owner);
        $newDescription = 'New plain description from a legacy client.';
        $this->patchJson('/api/v1/employer/jobs/'.$job['id'], ['description' => $newDescription])->assertOk();
        $this->getJson('/api/v1/public/jobs/'.$job['slug'])->assertOk()
            ->assertJsonPath('data.description', $newDescription)
            ->assertJsonMissingPath('data.form.description')
            ->assertJsonPath('data.form.hiring_process_document', $form['hiring_process_document']);
    }

    public function test_publication_rejects_mismatched_taxonomy_foreign_staff_and_invalid_ranges(): void
    {
        $owner = $this->employer();
        $other = $this->employer();
        $data = $this->complete();
        $data['recruiter_id'] = $other->id;
        $data['salary'] = ['min' => 500, 'max' => 400, 'currency' => 'EUR', 'period' => 'monthly'];
        $data['experience_min'] = 8;
        $data['experience_max'] = 4;
        $riga = $this->geographicRegion('LV', 'LV-RIX', 'Rīga');
        $data['location'] = ['country' => 'LT', 'city_id' => $this->geographicCity($riga, 'Rīga')->id];
        Sanctum::actingAs($owner);
        $this->postJson(self::API.'/drafts', ['form' => $data])->assertUnprocessable()
            ->assertJsonValidationErrors('form.location.city_id');
        unset($data['location']['city_id']);
        $draft = $this->postJson(self::API.'/drafts', ['form' => $data])->assertCreated()->json('data.id');
        $this->postJson(self::API.'/drafts/'.$draft.'/publish', ['revision' => 1])->assertUnprocessable()
            ->assertJsonValidationErrors(['form.recruiter_id', 'form.salary.max', 'form.experience_max']);
        $this->assertDatabaseCount(JobListing::class, 0);
    }

    public function test_edit_keeps_lifecycle_and_duplicate_can_publish_after_company_review(): void
    {
        $owner = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create(['status' => 'closed', 'archived_at' => null]);
        Sanctum::actingAs($owner);
        $this->getJson(self::API.'/jobs/'.$job->id)->assertOk()->assertJsonPath('data.form.title', $job->title);
        $original = $this->postJson(self::API.'/drafts', ['job_id' => $job->id, 'form' => $this->complete()])
            ->assertCreated()->json('data.id');
        $this->postJson(self::API.'/drafts/'.$original.'/publish', ['revision' => 1, 'intent' => 'save'])->assertOk()
            ->assertJsonPath('data.published_job.id', $job->id);
        $this->assertSame(JobStatus::Closed, $job->fresh()->status);

        $duplicate = $this->postJson(self::API.'/jobs/'.$job->id.'/duplicate')->assertCreated()->json('data');
        $this->assertNull($duplicate['job_id']);
        $this->assertDatabaseCount(JobListing::class, 1);
        CompanyAdminReview::query()->insert(['company_id' => $owner->company->id, 'status' => 'restricted', 'publishing_restricted' => true]);
        $this->postJson(self::API.'/drafts/'.$duplicate['id'].'/publish', ['revision' => 1])->assertForbidden();
        CompanyAdminReview::query()->delete();
        JobListing::factory()->count(32)->for($owner->company)->create(['status' => 'active']);
        $published = $this->postJson(self::API.'/drafts/'.$duplicate['id'].'/publish', ['revision' => 1])
            ->assertOk()->json('data.published_job.id');
        $this->assertNotSame($job->id, $published);
        $this->assertSame(JobStatus::Active, JobListing::query()->findOrFail($published)->status);
    }

    public function test_question_snapshots_normalize_typed_answers_and_reject_invalid_values(): void
    {
        $definitions = [
            'Legacy question',
            ['id' => 'remote', 'label' => 'Remote available?', 'type' => 'boolean', 'required' => true],
            ['id' => 'languages', 'label' => 'Working languages', 'type' => 'multiple', 'required' => true, 'choices' => ['English', 'French']],
            ['id' => 'hours', 'label' => 'Weekly availability', 'type' => 'number', 'min' => 1, 'max' => 40],
        ];
        $result = ScreeningQuestions::validateAnswers($definitions, ['remote' => '0', 'languages' => ['French'], 'hours' => '37.5']);
        $this->assertSame(['id' => 0, 'question' => 'Legacy question', 'answer' => null], $result[0]);
        $this->assertSame(false, $result[1]['answer']);
        $this->assertSame(['French'], $result[2]['answer']);
        $this->assertSame(37.5, $result[3]['answer']);
        $this->expectException(ValidationException::class);
        ScreeningQuestions::validateAnswers($definitions, ['remote' => 'maybe', 'languages' => ['Unlisted'], 'hours' => -5]);
    }

    public function test_editor_preserves_legacy_display_fields_and_ignores_public_view_counters(): void
    {
        $owner = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create([
            'country' => null, 'city' => null, 'location' => 'Warehouse campus', 'salary_range' => 'Negotiated salary',
        ]);
        Sanctum::actingAs($owner);
        $draft = $this->postJson(self::API.'/drafts', ['job_id' => $job->id, 'form' => $this->complete()])
            ->assertCreated()->json('data.id');
        $job->increment('views_count');
        $this->postJson(self::API.'/drafts/'.$draft.'/publish', ['revision' => 1, 'intent' => 'save'])->assertOk();
        $this->assertSame('Warehouse campus', $job->fresh()->location);
        $this->assertSame('Negotiated salary', $job->fresh()->salary_range);

        $draft = $this->postJson(self::API.'/drafts', ['job_id' => $job->id, 'form' => ['title' => 'Local edit']])
            ->assertCreated()->json('data.id');
        $job->fresh()->update(['title' => 'Changed in another editor']);
        $this->postJson(self::API.'/drafts/'.$draft.'/publish', ['revision' => 1, 'intent' => 'save'])->assertConflict();
        $this->assertSame('Changed in another editor', $job->fresh()->title);
    }

    public function test_unsupported_editor_nodes_and_executable_urls_cannot_be_saved(): void
    {
        Sanctum::actingAs($this->employer());
        $form = $this->complete();
        $form['description']['content'][0]['content'][0]['marks'] = [
            ['type' => 'link', 'attrs' => ['href' => 'javascript:open()']],
        ];
        $this->postJson(self::API.'/drafts', ['form' => $form])
            ->assertUnprocessable()->assertJsonValidationErrors('form.description');
        $form = $this->complete();
        $form['description']['content'][] = ['type' => 'image', 'attrs' => ['src' => 'https://example.test/asset']];
        $this->postJson(self::API.'/drafts', ['form' => $form])
            ->assertUnprocessable()->assertJsonValidationErrors('form.description');
        $this->postJson(self::API.'/drafts', ['form' => ['application' => ['method' => 'external', 'external_url' => 'javascript:open()']]])
            ->assertUnprocessable()->assertJsonValidationErrors('form.application.external_url');
        $this->assertDatabaseCount(JobFormDraft::class, 0);
    }

    public function test_description_keeps_supported_formatting_and_drops_inline_styles(): void
    {
        Sanctum::actingAs($this->employer());
        $form = $this->complete();
        $form['description']['content'][0]['attrs'] = ['style' => 'color:red'];
        $form['description']['content'][0]['content'][0]['marks'] = [
            ['type' => 'bold'],
            ['type' => 'link', 'attrs' => ['href' => 'https://example.test/jobs', 'style' => 'color:red']],
        ];

        $this->postJson(self::API.'/drafts', ['form' => $form])->assertCreated()
            ->assertJsonMissingPath('data.form.description.content.0.attrs.style')
            ->assertJsonPath('data.form.description.content.0.content.0.marks.0.type', 'bold')
            ->assertJsonPath('data.form.description.content.0.content.0.marks.1.attrs', ['href' => 'https://example.test/jobs']);
    }

    public function test_new_vacancy_defaults_and_saved_office_are_scoped_to_the_active_company(): void
    {
        $owner = $this->employer();
        $company = $owner->company()->firstOrFail();
        $office = $company->offices()->create([
            'name' => 'Primary office', 'location_type' => 'headquarters', 'is_public' => false, 'is_active' => true,
            'street' => 'Private office address',
        ]);
        $external = $this->employer()->company()->firstOrFail()->offices()->create([
            'name' => 'Other employer office', 'location_type' => 'branch', 'is_public' => true, 'is_active' => true,
        ]);
        $company->publicProfile()->updateOrCreate([], ['settings' => [
            'default_job_location' => $office->id, 'default_work_mode' => 'remote',
            'default_currency' => 'EUR', 'default_job_publication_duration' => 28,
        ]]);
        Sanctum::actingAs($owner);
        $api = '/api/v1/employer/job-form';
        $this->getJson($api.'/options')->assertOk()->assertJsonPath('data.company_defaults.company_office_id', $office->id)
            ->assertJsonPath('data.company_defaults.work_format', 'remote')->assertJsonPath('data.company_offices.0.location', null)
            ->assertJsonCount(1, 'data.company_offices')->assertDontSee('Private office address');

        $this->postJson($api.'/drafts', ['form' => [...$this->complete(), 'company_office_id' => $external->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('form.company_office_id');

        $draft = $this->postJson($api.'/drafts', ['form' => [...$this->complete(), 'company_office_id' => $office->id]])->assertCreated();
        $this->patchJson($api.'/drafts/'.$draft->json('data.id'), [
            'revision' => $draft->json('data.revision'), 'form' => ['company_office_id' => $external->id],
        ])->assertUnprocessable()->assertJsonValidationErrors('form.company_office_id');
        $office->update(['is_active' => false]);
        $this->postJson($api.'/drafts/'.$draft->json('data.id').'/publish', ['revision' => $draft->json('data.revision')])
            ->assertUnprocessable()->assertJsonValidationErrors('form.company_office_id');
        $office->update(['is_active' => true]);
        $published = $this->postJson($api.'/drafts/'.$draft->json('data.id').'/publish', ['revision' => $draft->json('data.revision')])->assertOk();
        $job = JobListing::query()->findOrFail($published->json('data.published_job.id'));
        $this->assertSame($office->id, $job->company_office_id);
        $this->getJson($api.'/jobs/'.$job->id)->assertOk()->assertJsonPath('data.form.company_office_id', $office->id);
    }

    public function test_lpk_publication_infers_the_path_and_duplication_and_edits_keep_a_consistent_selection(): void
    {
        app(ImportLpkCatalog::class)->run(LpkDataset::read(['lt', 'en', 'ru']));
        $employer = $this->employer();
        Sanctum::actingAs($employer);
        $choice = CatalogOccupation::find('251203');
        $form = $this->complete();
        unset($form['category_id']);
        $form['profession_code'] = '251203';
        $drafts = self::API.'/drafts';
        $draft = $this->postJson($drafts, ['form' => $form])->assertCreated()
            ->assertJsonPath('data.form.category_id', $choice->ids['category_id'])
            ->assertJsonPath('data.form.subcategory_id', $choice->ids['subcategory_id'])
            ->assertJsonPath('data.form.profession_id', $choice->ids['profession_id'])->json('data.id');
        $this->patchJson($drafts.'/'.$draft, ['revision' => 1, 'form' => ['subcategory_code' => '2512', 'profession_code' => '251901']])
            ->assertUnprocessable()->assertJsonValidationErrors('form.profession_id');
        $job = $this->postJson($drafts.'/'.$draft.'/publish', ['revision' => 1])->assertOk()->json('data.published_job.id');
        $edit = self::API.'/jobs/'.$job;
        $this->getJson($edit)->assertOk()->assertJsonPath('data.form.profession_id', $choice->ids['profession_id']);
        $this->postJson($edit.'/duplicate')->assertCreated()->assertJsonPath('data.form.profession_id', $choice->ids['profession_id']);
        $jobs = '/api/v1/public/jobs?';
        foreach (['profession_code=251203', 'subcategory_code=2512', 'category_key=technology', 'q=251203', 'q=razrabotchik', 'q=programuotojas', 'q=Software+developer'] as $query) {
            $this->getJson($jobs.$query, ['Accept-Language' => 'lt'])->assertOk()->assertJsonPath('meta.total', 1)
                ->assertJsonPath('data.0.id', $job)->assertJsonPath('data.0.profession.code', '251203')
                ->assertJsonPath('data.0.profession.name', 'Programinės įrangos kūrėjas')
                ->assertJsonPath('data.0.subcategory.code', '2512');
        }
        $this->getJson($jobs.'profession_code=251901&subcategory_code=2512')->assertUnprocessable();
        $revision = $this->postJson($drafts, ['job_id' => $job, 'form' => ['subcategory_code' => '2240']])->assertCreated()
            ->assertJsonPath('data.form.profession_id', null)->json('data.id');
        $this->postJson($drafts.'/'.$revision.'/publish', ['revision' => 1, 'intent' => 'save'])->assertOk();
        $this->getJson($jobs.'subcategory_code=2240')->assertOk()->assertJsonPath('data.0.id', $job)
            ->assertJsonMissingPath('data.0.profession');
        Sanctum::actingAs($this->employer());
        $this->postJson($edit.'/duplicate')->assertNotFound();
    }

    private function complete(): array
    {
        return [
            'title' => 'Platform engineer',
            'category_id' => Category::factory()->create()->id,
            'job_type_id' => JobType::factory()->create()->id,
            'language' => 'en', 'work_format' => 'remote', 'career_level' => 'senior',
            'description' => ['type' => 'doc', 'content' => [[
                'type' => 'paragraph',
                'content' => [['type' => 'text', 'text' => 'Build and maintain reliable software for our recruitment and analytics platform.']],
            ]]],
            'openings' => 3, 'priority' => 'high',
        ];
    }
}
