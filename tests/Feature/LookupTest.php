<?php

namespace Tests\Feature;

use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LookupTest extends TestCase
{
    use RefreshDatabase;

    public function test_categories_are_public(): void
    {
        $categories = Category::factory()->count(3)->sequence(
            ['name' => 'Transport', 'slug' => 'transport'],
            ['name' => 'Accounting', 'slug' => 'accounting'],
            ['name' => 'Logistics', 'slug' => 'logistics'],
        )->create();

        $this->getJson('/api/categories')
            ->assertOk()
            ->assertJsonCount(3)
            ->assertJsonStructure([['id', 'name', 'slug']])
            ->assertJsonPath('*.name', ['Accounting', 'Logistics', 'Transport'])
            ->assertJsonPath('*.id', [$categories[1]->id, $categories[2]->id, $categories[0]->id]);
    }

    public function test_job_types_are_public(): void
    {
        $types = JobType::factory()->count(2)->create();

        $this->getJson('/api/job-types')
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonStructure([['id', 'name', 'slug']])
            ->assertJsonPath('1.slug', $types[1]->slug);
    }
}
