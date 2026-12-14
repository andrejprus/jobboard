<?php

namespace Tests\Feature\Jobs;

use App\Enums\Jobs\PartnerFeed;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobListing;
use App\Models\Jobs\PartnerVacancy;
use App\Models\Jobs\UztVacancy;
use App\Models\Skills\Skill;
use App\Queries\Jobs\PublicHomeQuery;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

final class PublicHomeTest extends TestCase
{
    use RefreshDatabase;

    public function test_shortcut_totals_follow_the_public_search_across_all_sources_and_immediate_withdrawals(): void
    {
        $this->travelTo(now()->parse('2026-12-13 12:00:00 UTC'));
        $catalog = app(ReferenceCatalog::class);
        $root = $catalog->write('categories', null, ['name' => 'Energy']);
        $role = $catalog->write('professions', null, ['name' => 'Engineer', 'parent_id' => $root->registry_id,
            'labels' => ['en' => 'Engineer', 'lt' => 'Inžinierius']]);
        $local = JobListing::factory()->published()->create(['category_id' => $root->id, 'published_at' => now()->subHours(6)]);
        $local->jobFormDetails()->create(['data' => ['profession_id' => $role->id, 'work_format' => 'remote',
            'salary' => ['visible' => true, 'currency' => 'EUR', 'period' => 'monthly', 'min' => '2100']]]);
        $legacy = JobListing::factory()->published()->create(['category_id' => $root->id,
            'published_at' => null, 'created_at' => now()->subDays(5)]);
        $legacy->jobFormDetails()->create(['data' => ['profession_id' => $role->id,
            'salary' => ['visible' => false, 'currency' => 'EUR', 'min' => '1400']]]);
        $closed = JobListing::factory()->published()->create(['category_id' => $root->id, 'closed_at' => now()]);
        $closed->jobFormDetails()->create(['data' => ['profession_id' => $role->id, 'work_format' => 'remote']]);

        $shared = ['title' => 'Energy systems', 'employer' => 'Energy team', 'listed' => true,
            'profession_id' => $role->id, 'expires_on' => '2026-12-13'];
        $uzt = UztVacancy::query()->create($shared + ['number' => 'DV-1101', 'summary' => 'Energy', 'municipality' => 'Kaunas',
            'published_on' => '2026-12-12', 'pay' => 1800, 'facts' => ['work_mode' => 'remote']]);
        $lv = PartnerVacancy::query()->forceCreate($shared + ['feed' => PartnerFeed::Nva, 'number' => 'LV-2',
            'original_id' => '2', 'generation' => (string) Str::uuid(), 'published_on' => '2026-12-04', 'pay_min' => 1600]);
        PartnerVacancy::query()->forceCreate($shared + ['feed' => PartnerFeed::JobStream, 'number' => 'SE-3', 'original_id' => '3',
            'generation' => (string) Str::uuid(), 'published_on' => '2026-12-06', 'facts' => ['work_mode' => 'remote']]);

        $home = $this->getJson('/api/v1/public/home', ['Accept-Language' => 'lt'])->assertOk()
            ->assertJsonPath('data.total_jobs', 5)
            ->assertJsonPath('data.quick_counts', ['today' => 2, 'week' => 4, 'salary' => 3, 'remote' => 3])
            ->assertJsonPath('data.popular_professions', [['id' => $role->id, 'name' => 'Inžinierius', 'jobs_count' => 5]]);
        foreach (['today' => ['published_within' => 1], 'week' => ['published_within' => 7],
            'salary' => ['has_salary' => 1], 'remote' => ['work_mode' => 'remote']] as $key => $query) {
            $search = $this->getJson(route('audience.public.jobs.index', $query, false))->assertOk();
            $this->assertSame($search->json('meta.total') + $search->json('partners.total') + $search->json('uzt.total'),
                $home->json('data.quick_counts.'.$key), $key);
        }

        $local->update(['expires_at' => now()]);
        $uzt->update(['listed' => false]);
        $lv->forceFill(['listed' => false])->save();
        $this->getJson('/api/v1/public/home', ['Accept-Language' => 'en'])->assertOk()
            ->assertJsonPath('data.quick_counts', ['today' => 0, 'week' => 2, 'salary' => 0, 'remote' => 1])
            ->assertJsonPath('data.popular_professions', [['id' => $role->id, 'name' => 'Engineer', 'jobs_count' => 2]]);
        $legacy->update(['paused_at' => now()]);
        $this->getJson('/api/v1/public/home')->assertOk()->assertJsonCount(0, 'data.latest_jobs')
            ->assertJsonPath('data.quick_counts', ['today' => 0, 'week' => 1, 'salary' => 0, 'remote' => 1])
            ->assertJsonPath('data.popular_professions.0.id', $role->id)
            ->assertJsonPath('data.popular_professions.0.jobs_count', 1);
    }

    public function test_professions_are_ranked_by_available_jobs_and_exclude_disabled_branches(): void
    {
        $catalog = app(ReferenceCatalog::class);
        $category = $catalog->write('categories', null, ['name' => 'Design']);
        $branch = $catalog->write('subcategories', null, ['name' => 'Print', 'parent_id' => $category->registry_id]);
        $roles = [];
        foreach (range(1, 12) as $number) {
            $role = $catalog->write('professions', null, ['name' => 'Designer '.$number,
                'parent_id' => $number === 12 ? $branch->id : $category->registry_id]);
            $this->assertIsInt($role->id);
            $roles[] = $role->id;
            $jobs = JobListing::factory()->published()->count($number)->create(['category_id' => $category->id]);
            foreach ($jobs as $job) {
                $job->jobFormDetails()->create(['data' => ['profession_id' => $role->id]]);
            }
        }
        ReferenceEntry::query()->findOrFail($branch->id)->forceFill(['active' => false])->save();
        $results = $this->getJson('/api/v1/public/home')->assertOk()->assertJsonCount(10, 'data.popular_professions')
            ->json('data.popular_professions');
        $this->assertSame(array_reverse(array_slice($roles, 1, 10)), array_column($results, 'id'));
        $this->assertSame(range(11, 2), array_column($results, 'jobs_count'));
    }

    public function test_profession_shortcuts_count_legacy_titles_exactly_as_their_search_links_do(): void
    {
        $catalog = app(ReferenceCatalog::class);
        $root = $catalog->write('categories', null, ['name' => 'Computing']);
        $developer = $catalog->write('professions', null, ['name' => 'Software developer', 'parent_id' => $root->registry_id]);
        $designer = $catalog->write('professions', null, ['name' => 'Product designer', 'parent_id' => $root->registry_id]);
        $catalog->write('positions', null, ['name' => 'Web programmer', 'parent_id' => $developer->id]);
        $positions = JobListing::factory()->published()->state(['category_id' => $root->id]);
        foreach ([$developer, $designer, $designer] as $role) {
            $job = $positions->create(['title' => 'Software developer']);
            $job->jobFormDetails()->create(['data' => ['profession_id' => $role->id]]);
        }
        $positions->create(['title' => 'Senior software developer']);
        $positions->create(['title' => 'Web programmer'])->jobFormDetails()->create(['data' => ['work_format' => 'remote']]);
        $positions->create(['title' => 'Web programmer', 'closed_at' => now()]);

        $items = $this->getJson('/api/v1/public/home')->assertOk()->json('data.popular_professions');
        $this->assertIsInt($developer->id);
        $this->assertIsInt($designer->id);
        $this->assertSame([$developer->id, $designer->id], array_column($items, 'id'));
        $this->assertSame([3, 2], array_column($items, 'jobs_count'));
        foreach ($items as $item) {
            $this->getJson(route('audience.public.jobs.index', ['profession_id' => $item['id']], false))
                ->assertOk()->assertJsonPath('meta.total', $item['jobs_count']);
        }
    }

    public function test_indexable_shortcuts_follow_the_same_publication_window_as_the_first_html(): void
    {
        $catalog = app(ReferenceCatalog::class);
        $category = $catalog->write('categories', null, ['name' => 'Research']);
        $role = $catalog->write('professions', null, ['name' => 'Researcher', 'parent_id' => $category->registry_id]);
        $job = JobListing::factory()->published()->create(['category_id' => $category->id, 'published_at' => now()->addDay()]);
        $job->jobFormDetails()->create(['data' => ['work_format' => 'remote', 'profession_id' => $role->id]]);
        $home = app(PublicHomeQuery::class);
        $before = $home->read('en', indexableOnly: true);
        $this->assertSame(0, $before['quick_counts']['remote']);
        $this->assertSame([], $before['popular_professions']);
        $job->update(['published_at' => now()->subMinute()]);
        $after = $home->read('en', indexableOnly: true);
        $this->assertSame(1, $after['quick_counts']['remote']);
        $this->assertSame($role->id, $after['popular_professions'][0]['id']);
    }

    public function test_home_counts_and_ranks_only_available_jobs(): void
    {
        $category = Category::factory()->create(['name' => 'Engineering']);
        $older = JobListing::factory()->for($category)->create([
            'title' => 'Older vacancy', 'country' => 'LT', 'city' => 'Vilnius', 'published_at' => now()->subDays(3),
        ]);
        $latest = JobListing::factory()->for($category)->create([
            'title' => 'Latest vacancy', 'company_id' => $older->company_id, 'country' => 'LT', 'city' => 'Vilnius',
            'created_at' => now()->subDays(7), 'published_at' => now()->subDay(),
            'description' => str_repeat('a', 2000),
        ]);
        JobListing::factory()->for($category)->create(['title' => 'Hidden vacancy', 'moderation_status' => 'hidden']);
        JobListing::factory()->for($category)->create(['title' => 'Expired vacancy', 'expires_at' => now()->subDay()]);

        $this->getJson('/api/v1/public/home')->assertOk()
            ->assertJsonPath('data.total_jobs', 2)
            ->assertJsonPath('data.total_hiring_companies', 1)
            ->assertJsonCount(2, 'data.latest_jobs')
            ->assertJsonPath('data.latest_jobs.0.id', $latest->id)
            ->assertJsonPath('data.latest_jobs.0.description', str_repeat('a', 1000))
            ->assertJsonMissingPath('data.latest_jobs.0.screening_questions')
            ->assertJsonPath('data.categories.0.jobs_count', 2)
            ->assertJsonPath('data.companies.0.jobs_count', 2)
            ->assertJsonPath('data.cities.0.name', 'Vilnius')
            ->assertJsonPath('data.cities.0.jobs_count', 2)
            ->assertJsonMissing(['title' => 'Hidden vacancy'])
            ->assertJsonMissing(['title' => 'Expired vacancy']);
    }

    public function test_catalog_filters_home_search_and_preserves_legacy_terms(): void
    {
        $category = Category::factory()->create();
        $type = JobType::factory()->create();
        $matches = JobListing::factory()->for($category)->for($type, 'jobType')->create(['title' => 'Platform engineer']);
        $matches->jobFormDetails()->create(['data' => ['work_format' => 'onsite']]);
        $matches->skills()->attach(Skill::factory()->create(['name' => 'Pipeline Telemetry Fixture'])->id);
        $remote = JobListing::factory()->for($category)->for($type, 'jobType')->create(['title' => 'Platform tester']);
        $remote->jobFormDetails()->create(['data' => ['work_format' => 'remote']]);

        $this->getJson('/api/v1/public/jobs?'.http_build_query([
            'q' => 'Platform', 'category_id' => $category->id, 'employment_type' => $type->id, 'work_mode' => 'office',
        ]))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $matches->id);
        $this->getJson('/api/jobs?search=Platform')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/public/jobs?'.http_build_query(['q' => 'Pipeline Telemetry Fixture']))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $matches->id);
        $this->getJson('/api/v1/public/jobs?'.http_build_query([
            'q' => str_repeat('x', 151), 'category_id' => 99999, 'employment_type' => 99999, 'work_mode' => 'unknown',
        ]))->assertUnprocessable()->assertJsonValidationErrors(['q', 'category_id', 'employment_type', 'work_mode']);
    }

    public function test_home_returns_empty_counts_when_nothing_can_be_published(): void
    {
        JobListing::factory()->create(['moderation_status' => 'hidden']);
        JobListing::factory()->create(['expires_at' => now()->subDay()]);

        $this->getJson('/api/v1/public/home')->assertOk()
            ->assertJsonPath('data.total_jobs', 0)
            ->assertJsonPath('data.total_hiring_companies', 0)
            ->assertJsonPath('data.quick_counts', ['today' => 0, 'week' => 0, 'salary' => 0, 'remote' => 0])
            ->assertJsonPath('data.popular_professions', [])
            ->assertJsonCount(0, 'data.latest_jobs')
            ->assertJsonCount(0, 'data.categories')
            ->assertJsonCount(0, 'data.companies')
            ->assertJsonCount(0, 'data.cities');
    }
}
