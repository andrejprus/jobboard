<?php

namespace Tests\Feature;

use App\Models\Companies\Company;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Models\Jobs\JobListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JobListingScopesTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_scope_excludes_closed_jobs(): void
    {
        $open = JobListing::factory()->create();
        JobListing::factory()->create(['status' => 'closed']);

        $this->assertSame([$open->id], JobListing::active()->pluck('id')->all());
    }

    public function test_filter_scope(): void
    {
        $category = Category::factory()->create();
        $type = JobType::factory()->create();
        $acme = Company::factory()->create(['name' => 'Acme Rockets']);
        $title = JobListing::factory()->create(['title' => 'Senior PHP Engineer', 'description' => 'x']);
        $description = JobListing::factory()->create(['title' => 'Engineer', 'description' => 'We use 100% PHP here', 'category_id' => $category->id]);
        $company = JobListing::factory()->for($acme)->create(['title' => 'Designer', 'description' => 'y', 'job_type_id' => $type->id]);

        $ids = fn (array $filters) => JobListing::filter($filters)->orderBy('id')->pluck('id')->all();

        $this->assertSame([$title->id, $description->id], $ids(['search' => 'php']));
        $this->assertSame([$company->id], $ids(['search' => 'rockets']));
        $this->assertSame([$description->id], $ids(['search' => '100%']));
        $this->assertSame([], $ids(['search' => '_%_%_%_%_%_%_%_%_%_%_%_%_%_%_%_%_%_%_%_%_%_%_%_%_%_%_%']));
        $this->assertSame([$description->id], $ids(['category_id' => $category->id]));
        $this->assertSame([$company->id], $ids(['type' => $type->id]));
        $this->assertSame([], $ids(['search' => 'php', 'type' => $type->id]));
        $this->assertSame([$title->id, $description->id, $company->id], $ids([]));
        $this->assertSame([$title->id, $description->id, $company->id], $ids(['search' => '', 'category_id' => null, 'type' => 0]));
    }
}
