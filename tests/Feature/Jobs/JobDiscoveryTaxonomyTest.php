<?php

namespace Tests\Feature\Jobs;

use App\Models\JobCategories\Category;
use App\Models\Jobs\JobListing;
use App\Rules\Jobs\JobFormRules;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class JobDiscoveryTaxonomyTest extends TestCase
{
    use RefreshDatabase;

    public function test_mixed_branches_share_count_order_and_pagination(): void
    {
        $catalog = app(ReferenceCatalog::class);
        $category = Category::factory()->create(['name' => 'Research']);
        $root = $catalog->write('categories', $category->id, []);
        $direct = $catalog->write('professions', null, ['name' => 'Lead researcher', 'parent_id' => $root->registry_id]);

        for ($number = 1; $number <= 25; $number++) {
            $branch = $catalog->write('subcategories', null, ['name' => 'Research field '.$number, 'parent_id' => $root->registry_id]);
            $job = JobListing::factory()->published()->for($category)->create([
                'title' => $number <= 2 ? 'Senior lead researcher' : 'Research assistant',
            ]);
            $job->jobFormDetails()->create(['data' => ['subcategory_id' => (string) $branch->id]]);
        }

        JobListing::factory()->draft()->for($category)->create(['title' => 'Lead researcher']);
        JobListing::factory()->published()->create(['title' => 'Lead researcher']);

        $base = '/api/v1/public/job-discovery/categories/'.$category->id;
        $first = $this->getJson($base)->assertOk()->assertJsonCount(24, 'data.children')->assertJsonPath('data.last_page', 2)
            ->assertJsonPath('data.children.0.id', (int) $direct->id)->assertJsonPath('data.children.0.kind', 'professions')
            ->assertJsonPath('data.children.0.jobs_count', 2)->json('data.children');
        $second = $this->getJson($base.'?page=2')->assertOk()->assertJsonCount(2, 'data.children')->json('data.children');

        self::assertEmpty(array_intersect(array_column($first, 'id'), array_column($second, 'id')));
        self::assertSame(array_fill(0, 25, 1), array_column([...array_slice($first, 1), ...$second], 'jobs_count'));
    }

    public function test_all_requested_languages_match_nested_codes_regardless_of_other_properties(): void
    {
        $category = Category::factory()->create();
        $other = JobListing::factory()->published()->for($category)->create();
        $other->jobFormDetails()->create(['data' => ['languages' => [['language' => 'en', 'level' => 'C1']]]]);
        $matching = JobListing::factory()->published()->for($category)->create();
        $languages = array_fill(0, JobFormRules::MAX_LANGUAGES, ['language' => 'en', 'level' => 'B2', 'required' => false]);
        $languages[array_key_last($languages)] = ['language' => 'lt', 'level' => 'C2', 'required' => true];
        $matching->jobFormDetails()->create(['data' => ['languages' => $languages]]);

        $params = http_build_query(['category_id' => $category->id, 'languages' => ['en', 'lt']]);
        $this->getJson('/api/v1/public/jobs?'.$params)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $matching->id);
    }

    public function test_profession_matches_active_localized_position_names_as_literal_text(): void
    {
        $catalog = app(ReferenceCatalog::class);
        $category = Category::factory()->create(['name' => 'Analysis']);
        $root = $catalog->write('categories', $category->id, []);
        $profession = $catalog->write('professions', null, ['name' => 'Systems Analyst', 'parent_id' => $root->registry_id]);
        $catalog->write('positions', null, [
            'name' => 'Technical Auditor', 'parent_id' => $profession->id, 'labels' => ['lt' => 'Auditas 100%_A'],
        ]);
        $catalog->write('positions', null, ['name' => 'Retired Title', 'parent_id' => $profession->id, 'active' => false]);
        $vacancy = JobListing::factory()->published()->for($category)->create(['title' => 'Vyresnysis auditas 100%_a']);
        JobListing::factory()->published()->for($category)->create(['title' => 'Vyresnysis auditas 10021a']);
        JobListing::factory()->published()->for($category)->create(['title' => 'Retired Title']);

        $this->getJson('/api/v1/public/jobs?profession_id='.$profession->id)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $vacancy->id);
        $this->getJson('/api/v1/public/job-discovery/categories/'.$category->id)->assertOk()
            ->assertJsonPath('data.children.0.id', (int) $profession->id)->assertJsonPath('data.children.0.jobs_count', 1);
    }

    public function test_many_professions_and_positions_still_count_only_their_own_jobs(): void
    {
        $catalog = app(ReferenceCatalog::class);
        $category = Category::factory()->create();
        $root = $catalog->write('categories', $category->id, []);
        $professions = collect(range(101, 140))->map(fn (int $number) => $catalog->write('professions', null, [
            'name' => 'Profession '.$number,
            'parent_id' => $root->registry_id,
        ]));
        $last = $professions->last();
        foreach (range(201, 240) as $number) {
            $catalog->write('positions', null, ['name' => 'Position '.$number, 'parent_id' => $last->id]);
        }
        $firstMatch = JobListing::factory()->published()->for($category)->create(['title' => 'Profession 101']);
        $lastMatch = JobListing::factory()->published()->for($category)->create(['title' => 'Position 240']);
        JobListing::factory()->published()->create(['title' => 'Position 240']);

        $branches = $this->getJson('/api/v1/public/job-discovery/categories/'.$category->id)
            ->assertOk()->assertJsonCount(2, 'data.children')->json('data.children');
        self::assertEqualsCanonicalizing([(int) $professions->first()->id, (int) $last->id], array_column($branches, 'id'));
        self::assertSame([1, 1], array_column($branches, 'jobs_count'));
        $this->getJson('/api/v1/public/jobs?category_id='.$category->id.'&profession_id='.$last->id)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $lastMatch->id);
        $this->getJson('/api/v1/public/jobs?category_id='.$category->id.'&profession_id='.$professions->first()->id)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $firstMatch->id);
    }
}
