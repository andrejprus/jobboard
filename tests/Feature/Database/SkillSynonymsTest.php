<?php

namespace Tests\Feature\Database;

use App\Models\Jobs\JobListing;
use App\Models\Skills\Skill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class SkillSynonymsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_aliases_find_the_canonical_skill_and_related_jobs_and_candidates(): void
    {
        $skill = Skill::factory()->create(['name' => 'JavaScript']);
        $job = JobListing::factory()->create(['title' => 'Platform engineer']);
        $job->skills()->attach($skill);
        $candidate = $this->seeker();
        $candidate->skills()->attach($skill);
        $unrelated = Skill::factory()->create(['name' => 'Rust']);
        JobListing::factory()->create(['title' => 'Systems engineer'])->skills()->attach($unrelated);
        $this->seeker()->skills()->attach($unrelated);
        $employer = $this->employer();
        $path = '/api/v1/admin/references/skills/'.$skill->id;

        Sanctum::actingAs($employer);
        $this->patchJson($path, ['synonyms' => ['ECMAScript']])->assertForbidden();

        Sanctum::actingAs($this->admin());
        $this->patchJson($path, ['synonyms' => ['ECMAScript', '  Java   Script  ']])
            ->assertOk()->assertJsonPath('data.synonyms', ['ECMAScript', 'Java Script']);
        $this->getJson('/api/v1/admin/references/skills')
            ->assertOk()->assertJsonPath('data.0.synonyms', ['ECMAScript', 'Java Script']);
        $this->patchJson($path, ['synonyms' => ['JAVA SCRIPT', 'java   script']])
            ->assertUnprocessable()->assertJsonValidationErrors(['synonyms.1']);
        $this->patchJson($path, ['active' => true])->assertOk()->assertJsonCount(2, 'data.synonyms');

        Sanctum::actingAs($employer);
        $this->getJson('/api/skills?query=ecmascript')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $skill->id);
        $this->getJson('/api/jobs?search=ecmascript')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $job->id);
        $this->getJson('/api/candidates?search=ecmascript')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $candidate->id);
        $this->getJson('/api/v1/public/references/skills')->assertOk()->assertJsonMissingPath('data.0.synonyms');

        Sanctum::actingAs($this->admin());
        $this->patchJson($path, ['synonyms' => []])->assertOk()->assertJsonPath('data.synonyms', []);
        $this->getJson('/api/skills?query=ecmascript')->assertOk()->assertJsonCount(0);
    }
}
