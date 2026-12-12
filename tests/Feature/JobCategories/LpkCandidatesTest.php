<?php

namespace Tests\Feature\JobCategories;

use App\Actions\CandidateProfiles\IndexProfileOccupations;
use App\Actions\JobCategories\ImportLpkCatalog;
use App\Data\Candidates\CandidateMatches;
use App\Enums\JobCategories\OccupationLinkKind;
use App\Http\Resources\Candidates\CandidateMatchResource;
use App\Http\Resources\Candidates\CandidatePublicResource;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobListing;
use App\Models\Skills\Skill;
use App\Queries\CandidateProfiles\ProfileEntries;
use App\Queries\Candidates\CandidateDirectory;
use App\Services\JobCategories\LpkDataset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class LpkCandidatesTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/candidate';

    private const EMPLOYER = '/api/v1/employer';

    protected function setUp(): void
    {
        parent::setUp();
        app(ImportLpkCatalog::class)->run(LpkDataset::read(['lt', 'en', 'ru']));
    }

    private function code(string $code): ReferenceEntry
    {
        return ReferenceEntry::query()->fromLpk()->where('code', $code)->sole();
    }

    public function test_candidate_profile_work_and_preferences_round_trip_including_zeros_and_unoccupied_groups(): void
    {
        $candidate = $this->seeker();
        Sanctum::actingAs($candidate);
        $url = self::API.'/profile';
        $this->patchJson($url, ['profession_code' => '251203', 'profession' => 'My own job title'])->assertOk()
            ->assertJsonPath('data.profile.profession_code', '251203')
            ->assertJsonPath('data.profile.subcategory_code', '2512')
            ->assertJsonPath('data.profile.category_key', 'technology');
        $this->patchJson($url, ['profession_code' => '251901', 'subcategory_code' => '2512'])
            ->assertUnprocessable()->assertJsonValidationErrors('profession_code');
        $this->getJson($url)->assertOk()->assertJsonPath('data.profile.profession_code', '251203');
        $this->patchJson($url, ['subcategory_code' => '2240'])->assertOk()
            ->assertJsonPath('data.profile.subcategory_code', '2240')
            ->assertJsonPath('data.profile.profession_code', null);
        $this->patchJson($url, ['profession_code' => '011001'])->assertOk()
            ->assertJsonPath('data.profile.subcategory_code', '0110')
            ->assertJsonPath('data.profile.profession', 'My own job title');
        $this->patchJson(self::API.'/preferences', ['desired_profession_codes' => ['251203', '011001'], 'desired_subcategory_codes' => ['2240']])
            ->assertOk()->assertJsonPath('data.desired_profession_codes', ['251203', '011001']);
        $this->patchJson(self::API.'/preferences', ['desired_profession_codes' => ['2512']])->assertUnprocessable();
        $this->getJson(self::API.'/preferences')->assertOk()->assertJsonPath('data.desired_subcategory_codes', ['2240']);
        $this->assertSame(5, $candidate->careerProfile()->sole()->occupationReferences()->count());

        $work = ['company_name' => 'Studio', 'job_title' => 'Custom role', 'start_date' => '2025-01-01', 'profession_code' => '251203'];
        $id = $this->postJson($url.'/entries', ['type' => 'work', 'data' => $work])->assertCreated()
            ->assertJsonPath('data.details.profession_code', '251203')->assertJsonPath('data.details.subcategory_code', '2512')->json('data.id');
        $this->patchJson($url.'/entries/'.$id, ['data' => ['subcategory_code' => '2512', 'profession_code' => '251901']])->assertUnprocessable();
        $this->patchJson($url.'/entries/'.$id, ['data' => ['profession_code' => '251901']])->assertOk()
            ->assertJsonPath('data.details.subcategory_code', '2519');
        Sanctum::actingAs($this->seeker());
        $this->patchJson($url.'/entries/'.$id, ['data' => ['profession_code' => '251203']])->assertNotFound();
    }

    public function test_locale_independent_directory_and_saved_search_keep_visibility_and_codes(): void
    {
        $candidate = $this->seeker();
        Sanctum::actingAs($candidate);
        $this->patchJson(self::API.'/profile', ['profession_code' => '251203', 'additional_profession_codes' => ['251901']])->assertOk();
        $this->patchJson(self::API.'/preferences', ['desired_profession_codes' => ['011001']])->assertOk();
        $employer = $this->employer();
        Sanctum::actingAs($employer);
        $url = self::EMPLOYER.'/candidate-search?';
        foreach (['category_key=technology', 'subcategory_code=2512', 'profession_code=251203', 'profession_code=251901', 'profession_code=011001', 'subcategory_code=0110',
            'search=251203', 'search=programuotojas', 'search=razrabotchik', 'search=Software+developer', 'profession=Software+developer'] as $query) {
            $this->getJson($url.$query, ['Accept-Language' => 'en'])->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $candidate->id)
                ->assertJsonPath('data.0.profile.profession_label', 'Software developer')
                ->assertJsonMissingPath('data.0.profile.desired_profession_codes');
        }
        $this->getJson($url.'profession_code=251901&subcategory_code=2512')->assertUnprocessable()->assertJsonValidationErrors('profession_code');
        $this->postJson(self::EMPLOYER.'/saved-searches', ['name' => 'Test', 'filters' => ['profession_code' => '251901', 'subcategory_code' => '2512']])
            ->assertUnprocessable()->assertJsonValidationErrors('filters.profession_code');
        $this->postJson(self::EMPLOYER.'/saved-searches', ['name' => 'Test', 'filters' => ['profession_code' => '011001', 'subcategory_code' => '0110']])
            ->assertCreated()->assertJsonPath('data.filters.profession_code', '011001')->assertJsonPath('data.filters.subcategory_code', '0110');
        $candidate->settings()->updateOrCreate([], ['data' => ['profile_audience' => 'private']]);
        $this->getJson($url.'search=251203')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_occupation_enables_both_sides_of_matching_without_overlapping_titles_or_skills(): void
    {
        $candidate = $this->seeker();
        $employer = $this->employer();
        $category = $this->code('technology');
        $job = JobListing::factory()->for($employer->company)->create(['title' => 'Creative role', 'category_id' => $category->native_id, 'country' => null, 'city' => null]);
        $job->jobFormDetails()->updateOrCreate([], ['data' => ['profession_id' => $this->code('251203')->id, 'subcategory_id' => $this->code('2512')->id]]);
        Sanctum::actingAs($candidate);
        $this->patchJson(self::API.'/preferences', ['desired_profession_codes' => ['251203']])->assertOk();
        $this->getJson(self::API.'/recommendations')->assertOk()->assertJsonPath('data.0.id', $job->id);
        Sanctum::actingAs($employer);
        $this->getJson(self::EMPLOYER.'/jobs/'.$job->id.'/matches')->assertOk()->assertJsonPath('candidates.data.0.id', $candidate->id)
            ->assertJsonPath('candidates.data.0.matching.criteria.occupation.score', 1);
        Sanctum::actingAs($candidate);
        $this->patchJson(self::API.'/preferences', ['desired_profession_codes' => []])->assertOk();
        $this->assertSame(0, $candidate->careerProfile()->sole()->occupationReferences()->count());
        Sanctum::actingAs($employer);
        $this->getJson(self::EMPLOYER.'/jobs/'.$job->id.'/matches')->assertOk()->assertJsonCount(0, 'candidates.data');
    }

    public function test_preferences_and_standalone_groups_count_towards_completion_and_onboarding(): void
    {
        Sanctum::actingAs($this->seeker());
        $this->patchJson(self::API.'/profile', ['subcategory_code' => '2240'])->assertOk();
        foreach ([
            ['desired_profession_codes' => ['251203']],
            ['desired_profession_codes' => [], 'desired_subcategory_codes' => ['0110']],
        ] as $preferences) {
            $this->patchJson(self::API.'/preferences', $preferences)->assertOk();
            $missing = $this->getJson(self::API.'/profile')->assertOk()->json('data.completion.missing');
            $this->assertNotContains('preferences', $missing);
            $this->assertNotContains('profession', $missing);
            $this->getJson(self::API.'/onboarding')->assertOk()
                ->assertJsonPath('data.steps.1.status', 'done')
                ->assertJsonPath('data.steps.4.status', 'done');
        }
    }

    public function test_current_and_legacy_desired_categories_are_searchable_but_never_exposed_as_primary_profile_data(): void
    {
        $technology = $this->code('technology');
        $other = $this->code('0110')->parent()->sole();
        $candidate = $this->seeker();
        $legacy = $this->seeker();
        $legacyProfile = $legacy->careerProfile()->create(['data' => [
            'profession' => 'Distributed systems contractor',
            'additional_professions' => ['Technical writer'],
            'preferences' => ['category_ids' => [(string) $technology->native_id], 'desired_positions' => ['Legacy position']],
        ]]);
        $legacyProfile->occupationReferences()->detach();
        app(IndexProfileOccupations::class)->rebuild();
        Sanctum::actingAs($candidate);
        $this->patchJson(self::API.'/preferences', ['desired_categories' => [$technology->native_id]])->assertOk();
        $employer = $this->employer();
        Sanctum::actingAs($employer);
        $path = self::EMPLOYER.'/candidate-search?category_key=technology';
        $matches = $this->getJson($path)->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonMissingPath('data.0.profile.category_key')->assertJsonMissingPath('data.1.profile.category_key')
            ->assertJsonMissingPath('data.0.preferences.category_ids');
        $this->assertEqualsCanonicalizing([$candidate->id, $legacy->id], $matches->json('data.*.id'));
        $this->getJson(self::EMPLOYER.'/candidates/'.$legacy->id)->assertOk()
            ->assertJsonPath('data.profile.profession', 'Distributed systems contractor')
            ->assertJsonPath('data.profile.additional_professions.0', 'Technical writer');
        Sanctum::actingAs($candidate);
        $this->patchJson(self::API.'/preferences', ['desired_categories' => [$other->native_id]])->assertOk();
        Sanctum::actingAs($legacy);
        $this->patchJson(self::API.'/preferences', ['desired_categories' => [], 'desired_job_title' => null])->assertOk();
        $this->assertContains('preferences', $this->getJson(self::API.'/profile')->assertOk()->json('data.completion.missing'));
        Sanctum::actingAs($employer);
        $this->getJson($path)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::EMPLOYER.'/candidate-search?category_key='.$other->code)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $candidate->id);
        $card = self::EMPLOYER.'/candidates/'.$candidate->id;
        $this->getJson($card)->assertOk()->assertJsonPath('data.preferences.category_ids', [$other->native_id]);
        $other->forceFill(['active' => false])->save();
        $this->getJson($card)->assertOk()->assertJsonPath('data.preferences.category_ids', []);
        $this->getJson(self::EMPLOYER.'/candidate-search?category_key='.$other->code)->assertUnprocessable();
        Sanctum::actingAs($candidate);
        $this->getJson(self::API.'/preferences')->assertOk()->assertJsonPath('data.desired_categories', [$other->native_id]);
    }

    public function test_repeated_rebuild_resolves_references_for_a_whole_batch_without_writing_unchanged_profiles(): void
    {
        $category = $this->code('technology');
        $data = [
            'category_key' => $category->code, 'profession_code' => '011001',
            'additional_profession_codes' => ['251203'],
            'job_preferences' => ['desired_categories' => [$category->native_id], 'desired_subcategory_codes' => ['2240']],
        ];
        $profile = $this->seeker()->careerProfile()->create(['data' => $data]);
        $profile->occupationReferences()->detach();
        $index = app(IndexProfileOccupations::class);
        $index->rebuild();
        $this->assertEqualsCanonicalizing(['technology', '011001', '251203', '2240'], $profile->occupationReferences()->pluck('code')->all());
        $queries = 0;
        DB::listen(static function () use (&$queries): void {
            $queries++;
        });
        $index->rebuild();
        $initial = $queries;
        for ($entry = 1; $entry < 12; $entry++) {
            $this->seeker()->careerProfile()->create(['data' => $data]);
        }
        $queries = 0;
        $index->rebuild();
        $this->assertSame($initial, $queries);
    }

    public function test_history_is_localized_in_batches_and_hides_private_work_and_inactive_occupations(): void
    {
        $candidate = $this->seeker();
        $candidate->settings()->updateOrCreate([], ['data' => ['profile_audience' => 'public']]);
        Sanctum::actingAs($candidate);
        $work = ['job_title' => 'Authored title', 'company_name' => 'Studio', 'start_date' => '2025-01-01', 'profession_code' => '251203'];
        $url = self::API.'/profile/entries';
        $this->postJson($url, ['type' => 'work', 'data' => $work], ['Accept-Language' => 'en'])->assertCreated()
            ->assertJsonPath('data.catalog_labels.profession_code', 'Software developer');
        $this->getJson($url.'?type=work', ['Accept-Language' => 'lt'])->assertOk()
            ->assertJsonPath('data.0.catalog_labels.profession_code', 'Programinės įrangos kūrėjas')
            ->assertJsonPath('data.0.details.job_title', 'Authored title');
        $public = '/api/v1/public/candidates/'.$candidate->id;
        $employer = $this->employer();
        $employerCard = self::EMPLOYER.'/candidates/'.$candidate->id;
        Sanctum::actingAs($employer);
        foreach ([$public, $employerCard] as $path) {
            $this->getJson($path, ['Accept-Language' => 'en'])->assertOk()
                ->assertJsonPath('data.history.0.position', 'Authored title')
                ->assertJsonPath('data.history.0.category_key', 'technology')
                ->assertJsonPath('data.history.0.subcategory_code', '2512')
                ->assertJsonPath('data.history.0.profession_code', '251203')
                ->assertJsonPath('data.history.0.catalog_labels.category_key', 'IT, programming and data')
                ->assertJsonPath('data.history.0.catalog_labels.subcategory_code', 'Software developers')
                ->assertJsonPath('data.history.0.catalog_labels.profession_code', 'Software developer');
        }
        $queries = 0;
        DB::listen(static function () use (&$queries): void {
            $queries++;
        });
        $measure = function () use (&$queries, $candidate): int {
            $queries = 0;
            app(ProfileEntries::class)->paginate($candidate->id, 'work', 1);
            $record = app(CandidateDirectory::class)->details(null, $candidate->id);
            $count = $queries;
            (new CandidatePublicResource($record))->resolve(request());
            $this->assertSame($count, $queries);

            return $count;
        };
        $measure();
        $initial = $measure();
        $candidate->careerEntries()->createMany(array_fill(0, 12, [
            'type' => 'work',
            'data' => ['company' => 'Another studio', 'position' => 'Another title', 'subcategory_code' => '0110', 'profession_code' => '011001'],
        ]));
        $measure();
        $this->assertSame($initial, $measure());
        $this->code('2512')->forceFill(['active' => false])->save();
        foreach ([$public, $employerCard] as $path) {
            $result = $this->getJson($path, ['Accept-Language' => 'en'])->assertOk()->assertJsonCount(13, 'data.history')
                ->assertJsonMissing(['profession_code' => '251203'])->assertJsonMissing(['subcategory_code' => '2512'])
                ->assertJsonMissing(['profession_code' => 'Software developer']);
            $this->assertContains('011001', $result->json('data.history.*.profession_code'));
        }
        $candidate->settings()->updateOrCreate([], ['data' => ['profile_audience' => 'public', 'field_visibility' => ['work_history' => 'private']]]);
        foreach ([$public, $employerCard] as $path) {
            $this->getJson($path)->assertOk()->assertJsonCount(0, 'data.history')->assertJsonMissing(['position' => 'Authored title']);
        }
    }

    public function test_inactive_skills_do_not_surface_through_history_or_the_level_filter(): void
    {
        $candidate = $this->seeker();
        $candidate->settings()->updateOrCreate([], ['data' => ['profile_audience' => 'public']]);
        $skill = Skill::factory()->create();
        $other = Skill::factory()->create();
        $candidate->skills()->attach($skill);
        $reference = $skill->referenceEntry()->first() ?? new ReferenceEntry;
        $reference->forceFill([
            'kind' => 'skills', 'name' => $skill->name, 'native_id' => $skill->id, 'active' => true,
            'code' => 'skill-'.$skill->id, 'labels' => json_encode(['en' => 'Prototyping']),
        ])->save();
        $ids = ['skill_ids' => [$skill->id, $other->id]];
        $candidate->careerEntries()->createMany([
            ['type' => 'work', 'data' => ['company' => 'Studio', 'position' => 'Developer', 'profession_code' => '251203'] + $ids],
            ['type' => 'portfolio', 'data' => ['title' => 'Example', 'visibility' => 'public'] + $ids],
            ['type' => 'skill', 'data' => ['skill_id' => $skill->id, 'proficiency' => 'advanced']],
        ]);
        Sanctum::actingAs($this->employer());
        $search = self::EMPLOYER.'/candidate-search?skill_level=advanced';
        $this->getJson($search)->assertOk()->assertJsonCount(1, 'data');
        $public = '/api/v1/public/candidates/'.$candidate->id;
        $employer = self::EMPLOYER.'/candidates/'.$candidate->id;
        foreach ([$public, $employer] as $path) {
            $this->getJson($path)->assertOk()->assertJsonCount(2, 'data.history')
                ->assertJsonPath('data.history.0.skill_ids', $ids['skill_ids'])
                ->assertJsonPath('data.portfolio.0.details.skill_ids', $ids['skill_ids']);
        }
        $reference->forceFill(['active' => false])->save();
        foreach ([$public, $employer] as $path) {
            $this->getJson($path)->assertOk()->assertJsonCount(0, 'data.skills')->assertJsonCount(1, 'data.history')
                ->assertJsonPath('data.history.0.profession_code', '251203')
                ->assertJsonPath('data.history.0.skill_ids', [$other->id])
                ->assertJsonPath('data.portfolio.0.details.skill_ids', [$other->id]);
        }
        $this->getJson($search)->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_group_matching_includes_only_its_active_descendants_and_keeps_skill_only_matches(): void
    {
        $employer = $this->employer();
        $group = $this->code('2512');
        $job = JobListing::factory()->for($employer->company)->create([
            'category_id' => $this->code('technology')->native_id, 'country' => null, 'city' => null,
        ]);
        $job->jobFormDetails()->updateOrCreate([], ['data' => ['subcategory_id' => $group->id]]);
        $skill = Skill::factory()->create();
        $skillReference = $skill->referenceEntry()->first() ?? new ReferenceEntry;
        $skillReference->forceFill([
            'kind' => 'skills', 'name' => $skill->name, 'native_id' => $skill->id, 'active' => true,
            'code' => 'skill-'.$skill->id, 'labels' => json_encode(['en' => 'Prototyping', 'lt' => 'Prototipų kūrimas']),
        ])->save();
        $job->skills()->attach($skill);
        $desired = $this->seeker();
        $desired->careerProfile()->create(['data' => ['job_preferences' => ['desired_profession_codes' => ['251203']]]]);
        $additional = $this->seeker();
        $additional->careerProfile()->create(['data' => ['additional_profession_codes' => ['251203']]]);
        $additional->skills()->attach($skill);
        $other = $this->seeker();
        $other->careerProfile()->create(['data' => ['profession_code' => '251901']]);
        $other->skills()->attach($skill);
        $private = $this->seeker();
        $private->careerProfile()->create(['data' => ['profession_code' => '251203']]);
        $private->settings()->updateOrCreate([], ['data' => ['profile_audience' => 'private']]);
        Sanctum::actingAs($employer);
        $url = self::EMPLOYER.'/jobs/'.$job->id.'/matches';
        $this->getJson($url, ['Accept-Language' => 'en'])->assertOk()->assertJsonCount(3, 'candidates.data')
            ->assertJsonPath('criteria.listed_skills.0.name', 'Prototyping')
            ->assertJsonPath('candidates.data.0.id', $additional->id)
            ->assertJsonPath('candidates.data.0.matching.criteria.skills.score', 1)
            ->assertJsonPath('candidates.data.0.matching.criteria.skills.matched.0', 'Prototyping')
            ->assertJsonPath('candidates.data.1.id', $desired->id)
            ->assertJsonPath('candidates.data.1.matching.criteria.occupation.score', 1)
            ->assertJsonPath('candidates.data.1.matching.criteria.occupation.matched.0', 'Software developers')
            ->assertJsonMissingPath('candidates.data.1.profile.desired_profession_codes')
            ->assertJsonPath('candidates.data.2.id', $other->id)
            ->assertJsonPath('candidates.data.2.matching.criteria.occupation.score', 0);
        $this->code('251203')->forceFill(['active' => false])->save();
        $remaining = $this->getJson($url, ['Accept-Language' => 'lt'])->assertOk()->assertJsonCount(2, 'candidates.data')
            ->assertJsonPath('criteria.listed_skills.0.name', 'Prototipų kūrimas')
            ->assertJsonPath('candidates.data.0.skills.0.name', 'Prototipų kūrimas');
        $this->assertNotContains($desired->id, $remaining->json('candidates.data.*.id'));
        $skillReference->forceFill(['active' => false])->save();
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'criteria.listed_skills')->assertJsonCount(0, 'candidates.data');
    }

    public function test_explicit_related_occupations_are_a_separate_signal_only_while_active(): void
    {
        $employer = $this->employer();
        $target = $this->code('251203');
        $nearby = $this->code('251901');
        $job = JobListing::factory()->for($employer->company)->create([
            'category_id' => $this->code('technology')->native_id, 'country' => null, 'city' => null,
        ]);
        $job->jobFormDetails()->updateOrCreate([], ['data' => ['subcategory_id' => $target->parent_id, 'profession_id' => $target->id]]);
        $direct = $this->seeker();
        $direct->careerProfile()->create(['data' => ['profession_code' => $target->code]]);
        $related = $this->seeker();
        $related->careerProfile()->create(['data' => ['job_preferences' => ['desired_profession_codes' => [$nearby->code]]]]);
        Sanctum::actingAs($employer);
        $url = self::EMPLOYER.'/jobs/'.$job->id.'/matches';
        $this->getJson($url)->assertOk()->assertJsonCount(1, 'candidates.data');
        $target->occupationReferences()->attach($nearby->id, ['kind' => OccupationLinkKind::Related->value]);
        $this->getJson($url, ['Accept-Language' => 'en'])->assertOk()->assertJsonCount(2, 'candidates.data')
            ->assertJsonPath('candidates.data.0.id', $direct->id)
            ->assertJsonPath('candidates.data.0.matching.criteria.occupation.score', 1)
            ->assertJsonMissingPath('candidates.data.0.matching.criteria.occupation.related')
            ->assertJsonPath('candidates.data.1.id', $related->id)
            ->assertJsonPath('candidates.data.1.matching.criteria.occupation.score', 0)
            ->assertJsonPath('candidates.data.1.matching.criteria.occupation.matched', [])
            ->assertJsonPath('candidates.data.1.matching.criteria.occupation.related.0', 'Software developer')
            ->assertJsonMissing(['profession_code' => $nearby->code]);
        $target->occupationReferences()->updateExistingPivot($nearby->id, ['enabled' => false]);
        $this->getJson($url)->assertOk()->assertJsonCount(1, 'candidates.data');
        $nearby->occupationReferences()->attach($target->id, ['kind' => OccupationLinkKind::Related->value]);
        $this->getJson($url)->assertOk()->assertJsonCount(2, 'candidates.data');
        $this->code('2519')->forceFill(['active' => false])->save();
        $this->getJson($url)->assertOk()->assertJsonCount(1, 'candidates.data');
    }

    public function test_category_only_job_matches_desired_category_and_active_professions_in_the_same_branch(): void
    {
        $employer = $this->employer();
        $technology = $this->code('technology');
        $job = JobListing::factory()->for($employer->company)->create([
            'category_id' => $technology->native_id, 'country' => null, 'city' => null,
        ]);
        $this->seeker()->careerProfile()->create(['data' => ['job_preferences' => ['desired_categories' => [$technology->native_id]]]]);
        $this->seeker()->careerProfile()->create(['data' => ['profession_code' => '251203']]);
        $this->seeker()->careerProfile()->create(['data' => ['profession_code' => '011001']]);
        Sanctum::actingAs($employer);
        $url = self::EMPLOYER.'/jobs/'.$job->id.'/matches';
        $this->getJson($url, ['Accept-Language' => 'en'])->assertOk()->assertJsonCount(2, 'candidates.data')
            ->assertJsonPath('criteria.basis', 'occupation_and_skills')
            ->assertJsonPath('candidates.data.0.matching.criteria.occupation.matched.0', 'IT, programming and data')
            ->assertJsonPath('candidates.data.1.matching.criteria.occupation.score', 1)
            ->assertJsonPath('candidates.data.0.matching.percent', 25)
            ->assertJsonPath('candidates.data.1.matching.percent', 25);
        $technology->forceFill(['active' => false])->save();
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'candidates.data');
        $this->assertFalse(app(CandidateDirectory::class)->filtered($employer->company, ['profession_code' => '251203'], [])->exists());
    }

    public function test_matching_uses_the_same_number_of_queries_for_a_full_page_and_does_not_query_during_serialization(): void
    {
        $employer = $this->employer();
        $company = $employer->company;
        $target = $this->code('251203');
        $job = JobListing::factory()->for($company)->create([
            'category_id' => $this->code('technology')->native_id, 'country' => null, 'city' => null,
        ]);
        $job->jobFormDetails()->updateOrCreate([], ['data' => ['subcategory_id' => $target->parent_id, 'profession_id' => $target->id]]);
        $skill = Skill::factory()->create();
        $job->skills()->attach($skill);
        $addCandidate = function () use ($skill): void {
            $candidate = $this->seeker();
            $candidate->careerProfile()->create(['data' => ['profession_code' => '251203']]);
            $candidate->skills()->attach($skill);
        };
        $addCandidate();
        $queries = 0;
        DB::listen(static function () use (&$queries): void {
            $queries++;
        });
        $measure = function (int $expected) use (&$queries, $company, $job): int {
            $queries = 0;
            $directory = app(CandidateDirectory::class);
            $vacancy = $directory->job($job->id, withRequirements: true);
            $page = $directory->matching($company, $vacancy, 1);
            $this->assertCount($expected, $page);
            $count = $queries;
            $resource = new CandidateMatchResource(new CandidateMatches($company, $vacancy, $page));
            json_encode($resource, JSON_THROW_ON_ERROR);
            $this->assertSame($count, $queries);

            return $count;
        };
        $measure(1);
        $initial = $measure(1);
        for ($entry = 1; $entry < 16; $entry++) {
            $addCandidate();
        }
        $measure(15);
        $this->assertSame($initial, $measure(15));
        Sanctum::actingAs($employer);
        $url = self::EMPLOYER.'/jobs/'.$job->id.'/matches';
        $first = $this->getJson($url)->assertOk()->assertJsonCount(15, 'candidates.data')->json('candidates.data.*.id');
        $last = $this->getJson($url.'?page=2')->assertOk()->assertJsonCount(1, 'candidates.data')->json('candidates.data.0.id');
        $this->assertNotContains($last, $first);
    }
}
