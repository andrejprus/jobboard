<?php

namespace Tests\Feature\Cabinets\Employer;

use App\Models\CandidateProfiles\Profile;
use App\Models\JobCategories\JobType;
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

    public function test_saved_search_uses_the_same_conditions_and_limits_as_live_search(): void
    {
        Sanctum::actingAs($this->employer());

        foreach ([
            [['salary_max' => '100'], 'currency'],
            [['salary_max' => '100.1', 'currency' => 'JPY'], 'salary_max'],
            [['experience' => 6, 'experience_max' => 5], 'experience_max'],
            [['skills' => [0]], 'skills.0'],
            [['skills' => range(1, 51)], 'skills'],
        ] as [$filters, $path]) {
            $this->getJson(self::API.'/candidate-search?'.http_build_query($filters))
                ->assertUnprocessable()->assertJsonValidationErrors($path);
            $this->postJson(self::API.'/saved-searches', ['name' => 'Search', 'filters' => $filters])
                ->assertUnprocessable()->assertJsonValidationErrors('filters.'.$path);
        }

        $filters = ['salary_max' => '100.01', 'currency' => 'EUR', 'skills' => [1], 'has_resume' => false];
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

    private function reference(string $kind, string $code, ?int $native = null): void
    {
        DB::table('reference_entries')->insertOrIgnore(['kind' => $kind, 'code' => $code, 'name' => $code,
            'active' => true, 'native_id' => $native]);
    }
}
