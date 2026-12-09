<?php

namespace Tests\Feature;

use App\Models\Skills\Skill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SkillAndProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_skill_index_searches_by_name_and_returns_at_most_twenty(): void
    {
        foreach (range(1, 25) as $i) {
            Skill::factory()->create(['name' => sprintf('Skill %02d', $i)]);
        }
        Skill::factory()->create(['name' => 'C#']);
        Skill::factory()->create(['name' => 'C++']);
        Skill::factory()->create(['name' => '100% Uptime']);
        Sanctum::actingAs($this->seeker());

        $this->getJson('/api/skills')->assertOk()->assertJsonCount(20);
        $this->getJson('/api/skills?query=skill 0')->assertOk()->assertJsonCount(9)->assertJsonPath('0.name', 'Skill 01');
        $this->getJson('/api/skills?'.http_build_query(['query' => 'C#']))->assertOk()->assertJsonCount(1)->assertJsonPath('0.name', 'C#');
        $this->getJson('/api/skills?'.http_build_query(['query' => 'C++']))->assertOk()->assertJsonCount(1)->assertJsonPath('0.name', 'C++');
        $this->getJson('/api/skills?'.http_build_query(['query' => '%']))->assertOk()->assertJsonCount(1)->assertJsonPath('0.name', '100% Uptime');
        $this->getJson('/api/skills?query[]=x')->assertUnprocessable()->assertJsonValidationErrors(['query']);
        $this->getJson('/api/skills?query=C')
            ->assertOk()
            ->assertJsonStructure([['id', 'name']]);
    }

    public function test_skill_store_creates_a_unique_skill(): void
    {
        Sanctum::actingAs($this->employer());
        $this->postJson('/api/skills', ['name' => 'Rust'])->assertForbidden();
        Sanctum::actingAs($this->admin());

        $this->postJson('/api/skills', ['name' => 'Rust'])
            ->assertCreated()
            ->assertJsonPath('name', 'Rust');
        $this->assertDatabaseHas('skills', ['name' => 'Rust']);

        $this->postJson('/api/skills', ['name' => 'Rust'])->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->postJson('/api/skills', [])->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->assertSame(1, Skill::count());
    }

    public function test_skill_routes_require_authentication(): void
    {
        $this->getJson('/api/skills')->assertUnauthorized();
        $this->postJson('/api/skills', ['name' => 'Go'])->assertUnauthorized();
        $this->assertSame(0, Skill::count());
    }

    public function test_update_skills_replaces_the_users_skills_and_returns_them(): void
    {
        $seeker = $this->seeker();
        [$php, $vue, $go] = [
            Skill::factory()->create(['name' => 'PHP']),
            Skill::factory()->create(['name' => 'Vue']),
            Skill::factory()->create(['name' => 'Go']),
        ];
        $seeker->skills()->attach($go);
        Sanctum::actingAs($seeker);

        $this->postJson('/api/profile/skills', ['skills' => [$vue->id, $php->id]])
            ->assertOk()
            ->assertExactJson([
                'message' => 'Skills updated successfully.',
                'skills' => [['id' => $php->id, 'name' => 'PHP'], ['id' => $vue->id, 'name' => 'Vue']],
            ]);
        $this->assertEqualsCanonicalizing([$php->id, $vue->id], $seeker->skills()->pluck('skills.id')->all());

        $this->postJson('/api/profile/skills', ['skills' => []])
            ->assertOk()
            ->assertJsonPath('skills', []);
        $this->assertSame(0, $seeker->skills()->count());
    }

    public function test_update_skills_validates_input(): void
    {
        $seeker = $this->seeker();
        $skill = Skill::factory()->create();
        $seeker->skills()->attach($skill);
        Sanctum::actingAs($seeker);

        $this->postJson('/api/profile/skills', [])->assertUnprocessable()->assertJsonValidationErrors(['skills']);
        $this->postJson('/api/profile/skills', ['skills' => 'php'])->assertUnprocessable()->assertJsonValidationErrors(['skills']);
        $this->postJson('/api/profile/skills', ['skills' => [999]])->assertUnprocessable()->assertJsonValidationErrors(['skills.0']);

        // A rejected request leaves the existing skills alone.
        $this->assertSame([$skill->id], $seeker->skills()->pluck('skills.id')->all());
    }

    public function test_update_skills_requires_authentication(): void
    {
        $this->postJson('/api/profile/skills', ['skills' => []])->assertUnauthorized();
    }
}
