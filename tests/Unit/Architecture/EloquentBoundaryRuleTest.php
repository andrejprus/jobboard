<?php

namespace Tests\Unit\Architecture;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\Architecture\EloquentBoundaryRule;

/** @extends RuleTestCase<EloquentBoundaryRule> */
final class EloquentBoundaryRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return new EloquentBoundaryRule;
    }

    public function test_it_checks_scoped_builder_types_including_dynamic_calls_and_keeps_framework_aggregates(): void
    {
        $path = sys_get_temp_dir().'/jobboard-rule-'.bin2hex(random_bytes(12)).'.php';
        try {
            file_put_contents($path, <<<'SUBJECT'
                <?php
                use App\Models\Jobs\JobListing;
                use Illuminate\Database\ConnectionInterface as Storage;
                use Illuminate\Database\Eloquent\Builder as Query;
                use Illuminate\Support\Collection;
                use Illuminate\Validation\Rule;
                function sample(Query $jobs, Storage $source, Collection $labels): void
                {
                    $op = 'left'.'Join';
                    $jobs->{$op}('jobs', 'a', '=', 'b');
                    $jobs->where('alias.title', 'PHP');
                    $database = $source;
                    $database->select('fixture');
                    $source->table('jobs');
                    Rule::exists('jobs', 'id');
                    $jobs->toBase();
                    $labels->join(', ');
                    $jobs->whereHas('company')->withCount('applications')->count();
                    Rule::exists(JobListing::class, 'id');
                    $source->transaction(static fn () => null);
                }
                SUBJECT);
            $this->analyse([$path], [
                [EloquentBoundaryRule::JOINS, 10],
                [EloquentBoundaryRule::TABLES, 11],
                [EloquentBoundaryRule::RAW, 13],
                [EloquentBoundaryRule::TABLES, 14],
                [EloquentBoundaryRule::VALIDATION, 15],
                [EloquentBoundaryRule::BUILDER, 16],
            ]);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
