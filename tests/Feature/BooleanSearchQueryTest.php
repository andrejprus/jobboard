<?php

namespace Tests\Feature;

use App\Filters\BooleanSearch;
use App\Models\Skills\Skill;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BooleanSearchQueryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['PHP', 'Laravel PHP', 'Vue', 'React', 'WordPress PHP', '100% Remote', '100 Remote', 'snake_case', 'snakeXcase', 'back\\slash'] as $name) {
            Skill::factory()->create(['name' => $name]);
        }
    }

    /**
     * @return list<string>
     */
    private function names(Builder $query): array
    {
        return $query->orderBy('name')->pluck('name')->all();
    }

    private function search(string $search): array
    {
        return $this->names(BooleanSearch::apply(
            Skill::query(),
            $search,
            fn (Builder $q, string $term) => BooleanSearch::whereContains($q, 'skills.name', $term),
        ));
    }

    public function test_where_contains_is_case_insensitive_and_matches_wildcards_literally(): void
    {
        $this->assertSame(['Laravel PHP', 'PHP', 'WordPress PHP'], $this->names(BooleanSearch::whereContains(Skill::query(), 'name', 'php')));
        $this->assertSame(['100% Remote'], $this->names(BooleanSearch::whereContains(Skill::query(), 'name', '100%')));
        $this->assertSame(['snake_case'], $this->names(BooleanSearch::whereContains(Skill::query(), 'name', 'e_c')));
        $this->assertSame(['back\\slash'], $this->names(BooleanSearch::whereContains(Skill::query(), 'name', 'k\\s')));
    }

    public function test_where_contains_supports_or_chaining_and_wraps_the_column(): void
    {
        $query = BooleanSearch::whereContains(Skill::query(), 'skills.name', 'Vue');
        BooleanSearch::whereContains($query, 'skills.name', 'React', 'or');

        $this->assertSame(['React', 'Vue'], $this->names($query));
        $this->assertStringContainsString('"skills"."name" LIKE ? ESCAPE \'\\\' or "skills"."name" LIKE ? ESCAPE', $query->toSql());
        $this->assertSame(['%Vue%', '%React%'], $query->getBindings());
    }

    public function test_apply_combines_groups_with_or_and_terms_with_and_not(): void
    {
        $this->assertSame(['Laravel PHP'], $this->search('PHP AND Laravel'));
        $this->assertSame(['React', 'Vue'], $this->search('Vue OR React'));
        $this->assertSame(['Laravel PHP', 'PHP'], $this->search('PHP NOT WordPress'));
        $this->assertSame(['Laravel PHP', 'PHP'], $this->search('PHP -WordPress'));
        $this->assertSame(['100 Remote', '100% Remote', 'Laravel PHP', 'PHP'], $this->search('remote OR php -wordpress'));
        $this->assertSame(['100% Remote'], $this->search('"100% Remote"'));
        $this->assertSame([], $this->search('Vue AND React'));
    }

    public function test_apply_with_only_exclusions_returns_everything_else(): void
    {
        $this->assertSame(['100 Remote', '100% Remote', 'React', 'Vue', 'back\\slash', 'snakeXcase', 'snake_case'], $this->search('-php'));
    }

    public function test_apply_with_an_empty_query_leaves_the_query_untouched(): void
    {
        $query = Skill::query();

        $this->assertSame($query, BooleanSearch::apply($query, '  AND ', fn () => $this->fail('no term expected')));
        $this->assertSame([], $query->getQuery()->wheres);
        $this->assertCount(10, $query->get());
    }
}
