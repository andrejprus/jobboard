<?php

namespace Tests\Feature\Cabinets\Employer;

use App\Models\CandidateProfiles\Profile;
use App\Models\JobCategories\JobType;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobListing;
use App\Models\Messaging\ChatContactBlock;
use App\Models\Resumes\Resume;
use App\Models\Resumes\ResumeGrant;
use App\Models\Skills\Skill;
use App\Models\Users\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class CandidateSearchCenterTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/employer';

    public function test_search_cards_project_scoped_actions_and_only_visible_professional_facts(): void
    {
        $skill = Skill::factory()->create();
        $candidate = $this->profile('Cloud Architect', ['experience_years' => 8, 'phone' => '+12025550000',
            'job_preferences' => ['expected_salary_min' => '3000', 'expected_salary_currency' => 'EUR', 'expected_salary_period' => 'month', 'availability_date' => '2027-03-01']]);
        $candidate->skills()->attach($skill);
        $owner = $this->employer();
        JobListing::factory()->for($owner->company)->create();
        Sanctum::actingAs($owner);
        $this->putJson(self::API.'/favorite-candidates/'.$candidate->id)->assertNoContent();

        $url = self::API.'/candidate-search?skills='.$skill->id;
        $this->getJson($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.0.preferences.minimum_salary', '3000')
            ->assertJsonPath('data.0.preferences.salary_period', 'monthly')
            ->assertJsonPath('data.0.preferences.available_from', '2027-03-01')
            ->assertJsonPath('data.0.search_actions', ['is_favorite' => true, 'can_message' => true, 'can_invite' => true])
            ->assertJsonPath('data.0.matched_skill_ids', [$skill->id])
            ->assertJsonMissingPath('data.0.email')->assertJsonMissingPath('data.0.phone')->assertJsonMissingPath('data.0.resumes');

        $candidate->settings()->create(['data' => ['field_visibility' => ['salary_expectations' => 'private', 'work_history' => 'private']]]);
        ChatContactBlock::query()->insert(['blocker_id' => $candidate->id, 'blocked_id' => $owner->id, 'created_at' => now()]);
        $this->getJson($url)->assertOk()->assertJsonMissingPath('data.0.preferences.minimum_salary')
            ->assertJsonMissingPath('data.0.profile.experience_years')
            ->assertJsonPath('data.0.search_actions', ['is_favorite' => true, 'can_message' => false, 'can_invite' => false]);
        $this->postJson(self::API.'/messages', ['seeker_id' => $candidate->id, 'message' => 'Hello'])->assertForbidden();
        $candidate->settings()->update(['data' => ['profile_audience' => 'private']]);
        $this->getJson(self::API.'/candidates/'.$candidate->id)->assertNotFound();
    }

    public function test_invitation_options_exclude_foreign_draft_and_unavailable_jobs(): void
    {
        $owner = $this->employer();
        $candidate = $this->profile('Engineer');
        $job = JobListing::factory()->for($owner->company)->create();
        $draft = JobListing::factory()->for($owner->company)->create(['is_draft' => true]);
        $external = JobListing::factory()->for($owner->company)->create();
        JobFormDetails::query()->create(['job_id' => $external->id, 'data' => ['application' => ['method' => 'external']]]);
        $deadline = JobListing::factory()->for($owner->company)->create();
        JobFormDetails::query()->create(['job_id' => $deadline->id, 'data' => ['conditions' => ['application_deadline' => now()->subDay()->toIso8601String()]]]);
        JobListing::factory()->for($this->employer()->company)->create();
        Sanctum::actingAs($owner);

        $url = self::API.'/candidates/'.$candidate->id;
        $this->getJson($url.'/invitation-jobs')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $job->id);
        foreach ([$draft, $external, $deadline] as $unavailable) {
            $this->postJson($url.'/invite', ['job_id' => $unavailable->id])->assertUnprocessable();
        }
        ChatContactBlock::query()->insert(['blocker_id' => $candidate->id, 'blocked_id' => $owner->id, 'created_at' => now()]);
        $this->postJson($url.'/invite', ['job_id' => $job->id])->assertForbidden();
    }

    public function test_card_action_queries_are_bounded_by_page_and_not_candidate_count(): void
    {
        $owner = $this->employer();
        JobListing::factory()->for($owner->company)->create();
        $this->profile('Cloud Architect');
        Sanctum::actingAs($owner);
        $url = self::API.'/candidate-search?headline=Cloud';
        $this->getJson($url)->assertOk();

        DB::enableQueryLog();
        try {
            DB::flushQueryLog();
            $this->getJson($url)->assertOk()->assertJsonCount(1, 'data');
            $one = count(DB::getQueryLog());
            for ($index = 0; $index < 12; $index++) {
                $this->profile('Cloud Architect');
            }
            DB::flushQueryLog();
            $this->getJson($url)->assertOk()->assertJsonCount(13, 'data');
            self::assertSame($one, count(DB::getQueryLog()));
        } finally {
            DB::disableQueryLog();
        }
    }

    public function test_invitation_deadlines_keep_dates_and_local_timestamp_offsets(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 11)->setTime(12, 0));
        $owner = $this->employer();
        $candidate = $this->profile('Engineer');
        $day = now()->toDateString();
        $conditions = [
            'Closed by offset' => $day.'T13:00:00+02:00',
            'Invalid date' => '2026-02-31',
            'Open by offset' => $day.'T09:00:00-04:00',
            'Until tonight' => $day,
        ];
        $jobs = [];
        foreach ($conditions as $title => $deadline) {
            $job = JobListing::factory()->for($owner->company)->create(['title' => $title]);
            $job->jobFormDetails()->create(['data' => ['conditions' => ['application_deadline' => $deadline]]]);
            $jobs[$title] = $job;
        }
        Sanctum::actingAs($owner);

        $url = self::API.'/candidates/'.$candidate->id.'/invitation-jobs';
        $this->getJson($url)->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $jobs['Open by offset']->id)
            ->assertJsonPath('data.1.id', $jobs['Until tonight']->id);
        $jobs['Open by offset']->jobFormDetails()->firstOrFail()->update([
            'data' => ['conditions' => ['application_deadline' => $conditions['Closed by offset']]],
        ]);
        $this->getJson($url)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $jobs['Until tonight']->id);
    }

    public function test_boolean_grouping_literal_phrases_and_negation_respect_visibility(): void
    {
        $visible = $this->profile('Backend engineer PHP');
        $this->profile('Backend engineer PHP trainee');
        $engineer = $this->profile('Software Engineer Vue');
        $this->profile('Programmer Vue');
        $hidden = $this->profile('Backend engineer PHP');
        $owner = $this->employer();
        $hidden->settings()->create(['data' => ['hidden_company_ids' => [$owner->company->id]]]);
        Sanctum::actingAs($owner);

        $this->assertEqualsCanonicalizing([$visible->id, $engineer->id], $this->ids([
            'search_mode' => 'boolean', 'search' => '(PHP OR Vue) AND NOT (trainee OR "Programmer")',
        ]));
        $this->assertSame([$engineer->id], $this->ids([
            'search_mode' => 'boolean', 'search' => '"Software Engineer"',
        ]));
        $this->assertSame([], $this->ids(['search_mode' => 'keyword', 'search' => 'PHP OR Vue']));
    }

    public function test_deep_boolean_query_preserves_visibility_and_supports_nested_negation(): void
    {
        $visible = $this->profile('Frontend engineer Vue');
        $hidden = $this->profile('Frontend engineer Vue');
        $other = $this->profile('Frontend engineer Vue trainee');
        $owner = $this->employer();
        $hidden->settings()->create(['data' => ['hidden_company_ids' => [$owner->company->id]]]);
        Sanctum::actingAs($owner);

        foreach ([
            'Python OR (Frontend AND (Swift OR (Vue AND (Kotlin OR (Engineer AND (React OR (Vue AND NOT trainee)))))))',
            'NOT NOT NOT NOT NOT NOT NOT NOT "engineer Vue"',
            '((Vue OR Perl) AND (Php OR Frontend) AND ((Vue AND Developer) OR (Engineer AND Vue))) OR ((Ruby OR Java) AND (Python OR Kotlin) AND ((Swift AND Engineer) OR (Backend AND Scala)))',
            '((PHP AND Vue) OR (Engineer AND (Vue OR (Ruby AND ("100%" OR (Qt AND (Vue OR (C AND Frontend))))))))',
        ] as $index => $search) {
            $this->assertEqualsCanonicalizing($index === 0 ? [$visible->id] : [$visible->id, $other->id],
                $this->ids(['search_mode' => 'boolean', 'search' => $search]));
        }
    }

    public function test_invalid_boolean_queries_fail_for_lookup_and_saved_search_with_localized_errors(): void
    {
        Sanctum::actingAs($this->employer());
        foreach (['PHP OR', '(PHP AND Vue', '""', 'NOT )', 'PHP AND OR Vue', '((((((((((PHP))))))))))',
            implode(' OR ', array_fill(0, 20, 'PHP'))] as $input) {
            $filter = ['search_mode' => 'boolean', 'search' => $input];
            $this->getJson(self::API.'/candidate-search?'.http_build_query($filter), ['Accept-Language' => 'ru'])
                ->assertUnprocessable()->assertJsonValidationErrors('search');
            $this->postJson(self::API.'/saved-searches', ['name' => 'Search', 'filters' => $filter])
                ->assertUnprocessable()->assertJsonValidationErrors('filters.search');
        }
    }

    public function test_saved_search_and_live_search_share_validation_for_every_selected_skill(): void
    {
        Sanctum::actingAs($this->employer());

        foreach ([
            [['salary_max' => '100'], 'currency'],
            [['salary_max' => '100.1', 'currency' => 'JPY'], 'salary_max'],
            [['experience' => 6, 'experience_max' => 5], 'experience_max'],
            [['skills' => [0]], 'skills.0'],
        ] as [$filters, $path]) {
            $this->getJson(self::API.'/candidate-search?'.http_build_query($filters))
                ->assertUnprocessable()->assertJsonValidationErrors($path);
            $this->postJson(self::API.'/saved-searches', ['name' => 'Search', 'filters' => $filters])
                ->assertUnprocessable()->assertJsonValidationErrors('filters.'.$path);
        }

        $skills = Skill::factory()->count(51)->create()->modelKeys();
        $filters = ['salary_max' => '100.01', 'currency' => 'EUR', 'skills' => $skills, 'has_resume' => false];
        $this->getJson(self::API.'/candidate-search?'.http_build_query($filters))->assertOk();
        $response = $this->postJson(self::API.'/saved-searches', ['name' => 'Search', 'filters' => $filters])
            ->assertCreated()->assertJsonCount(count($filters), 'data.filters');
        foreach ($filters as $field => $value) {
            $response->assertJsonPath('data.filters.'.$field, $value);
        }
    }

    public function test_professional_filters_require_matching_records_and_authorized_documents(): void
    {
        $skill = Skill::factory()->create();
        $workType = JobType::factory()->create();
        $this->reference('languages', 'en');
        $this->reference('employment_types', 'full-test', $workType->id);
        $owner = $this->employer();
        $candidate = $this->profile('Cloud Architect', [
            'specialization' => 'Distributed platforms', 'experience_years' => 8,
            'job_preferences' => [
                'preferred_employment_types' => [$workType->id], 'availability_date' => '2027-03-01',
                'willing_to_relocate' => true, 'expected_salary_min' => '3000',
                'expected_salary_period' => 'month', 'expected_salary_currency' => 'EUR',
            ],
        ]);
        $candidate->careerProfile->forceFill(['updated_at' => '2027-02-01 12:00:00'])->save();
        $candidate->skills()->attach($skill);
        foreach ([
            ['skill', ['skill_id' => $skill->id, 'proficiency' => 'advanced']],
            ['language', ['language_code' => 'en', 'proficiency' => 'C1']],
            ['language', ['language_code' => 'de', 'proficiency' => 'C2']],
            ['portfolio', ['title' => 'Company portal', 'visibility' => 'employers']],
        ] as [$type, $data]) {
            $candidate->careerEntries()->create(compact('type', 'data'));
        }
        $resume = Resume::factory()->for($candidate, 'owner')->create(['visibility' => 'discoverable']);
        $version = $resume->versions()->create(['version' => 1, 'format' => 'pdf', 'path' => 'private/test.pdf',
            'original_name' => 'test.pdf', 'size_bytes' => 100]);
        Sanctum::actingAs($owner);

        $filters = ['headline' => 'Cloud', 'specialization' => 'Distributed', 'experience' => 7, 'experience_max' => 9,
            'skills' => [$skill->id], 'skill_level' => 'intermediate', 'language_code' => 'en', 'language_level' => 'B2',
            'employment_type_id' => $workType->id, 'updated_since' => '2027-02-01', 'available_by' => '2027-03-01',
            'salary_max' => '3300', 'currency' => 'EUR', 'relocate' => 1, 'has_portfolio' => 1];
        $this->assertSame([$candidate->id], $this->ids($filters));
        foreach (['skill_level' => 'expert', 'language_level' => 'C2', 'experience_max' => 7,
            'updated_since' => '2027-02-02', 'currency' => 'USD', 'has_portfolio' => 0] as $field => $value) {
            $this->assertSame([], $this->ids([$field => $value] + $filters), $field);
        }
        $this->assertSame([], $this->ids(['has_resume' => 1] + $filters));
        ResumeGrant::query()->create(['resume_version_id' => $version->id, 'company_id' => $owner->company->id]);
        $this->assertSame([$candidate->id], $this->ids(['has_resume' => 1] + $filters));

        $candidate->settings()->create(['data' => ['field_visibility' => ['portfolio' => 'private', 'resume' => 'private', 'salary_expectations' => 'private']]]);
        foreach (['has_portfolio' => 0, 'has_resume' => 0, 'salary_max' => 3300] as $field => $value) {
            $this->assertSame([], $this->ids([$field => $value, 'headline' => 'Cloud', 'currency' => 'EUR']));
        }
    }

    public function test_comparison_and_personal_candidate_lists_refresh_privacy_and_scope(): void
    {
        $owner = $this->employer();
        $other = $this->employer();
        $first = $this->profile('Systems Engineer');
        $second = $this->profile('Product Engineer');
        Sanctum::actingAs($owner);
        $list = $this->postJson(self::API.'/candidate-lists', ['name' => 'Engineering'])
            ->assertCreated()->json('data.id');
        $members = self::API.'/candidate-lists/'.$list.'/candidates';
        $ids = [$first->id, $second->id];
        $this->putJson($members, ['candidate_ids' => $ids])->assertNoContent();
        $this->putJson($members, ['candidate_ids' => $ids])->assertNoContent();
        $this->getJson(self::API.'/candidate-lists/'.$list)->assertOk()->assertJsonCount(2, 'data');
        $this->assertEqualsCanonicalizing($ids, $this->ids(['compare_ids' => $ids]));
        $this->getJson(self::API.'/candidate-search?'.http_build_query(['compare_ids' => array_fill(0, 5, $first->id)]))
            ->assertUnprocessable();
        $first->settings()->create(['data' => ['profile_audience' => 'private']]);
        $this->assertSame([$second->id], $this->ids(['compare_ids' => $ids]));
        $this->getJson(self::API.'/candidate-lists/'.$list)->assertOk()->assertJsonCount(1, 'data');
        $this->putJson($members, ['candidate_ids' => [$first->id]])->assertNotFound();
        $this->deleteJson($members.'/'.$first->id)->assertNoContent();

        Sanctum::actingAs($other);
        $this->getJson(self::API.'/candidate-lists/'.$list)->assertNotFound();
        $this->putJson($members, ['candidate_ids' => [$second->id]])->assertNotFound();
        $this->getJson(self::API.'/candidate-lists?company_id='.$owner->company->id)->assertForbidden();
    }

    private function profile(string $headline, array $data = []): User
    {
        $candidate = $this->seeker();
        Profile::query()->create(['user_id' => $candidate->id, 'data' => ['headline' => $headline, ...$data]]);

        return $candidate;
    }

    private function ids(array $filters): array
    {
        return array_column($this->getJson(self::API.'/candidate-search?'.http_build_query($filters))->assertOk()->json('data'), 'id');
    }

    public function test_search_by_proficiency_cannot_reveal_hidden_skills_even_without_a_skill_filter(): void
    {
        $candidate = $this->profile('Cloud Architect');
        $skill = Skill::factory()->create();
        $candidate->skills()->attach($skill);
        $candidate->careerEntries()->create(['type' => 'skill', 'data' => ['skill_id' => $skill->id, 'proficiency' => 'expert']]);
        Sanctum::actingAs($this->employer());

        $url = self::API.'/candidate-search?skill_level=advanced';
        $this->getJson($url)->assertOk()->assertJsonCount(1, 'data');
        $this->reference('skills', 'cloud-platform', $skill->id);
        $skill->referenceEntry()->update(['active' => false]);
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'data');
        $skill->referenceEntry()->update(['active' => true]);
        $this->getJson($url)->assertOk()->assertJsonCount(1, 'data');
    }

    private function reference(string $kind, string $code, ?int $native = null): void
    {
        ReferenceEntry::query()->insertOrIgnore(['kind' => $kind, 'code' => $code, 'name' => $code,
            'active' => true, 'native_id' => $native]);
    }
}
