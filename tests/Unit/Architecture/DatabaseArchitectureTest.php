<?php

namespace Tests\Unit\Architecture;

use JobBoard\Architecture\DatabaseArchitecture;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3).'/tools/architecture/database.php';

final class DatabaseArchitectureTest extends TestCase
{
    public function test_it_reads_executable_blade_expressions_and_locates_them_in_the_template(): void
    {
        $findings = (new DatabaseArchitecture(['jobs' => true]))->inspect('resources/views/example.blade.php', <<<'BLADE'
            <p>DB::table('jobs')</p>
            {{-- {{ DB::table('jobs')->get() }} --}}
            @verbatim
                {!! DB::raw('template example') !!}
            @endverbatim
            <x-mail::message :copyright="DB::connection()->select('fixture expression')">
                {{ \App\Models\Jobs\JobListing::query()->where('unknown_alias.id', 1)->count() }}
                @php
                    $table = DB::table('jobs as listing');
                @endphp
            </x-mail::message>
            BLADE);

        self::assertSame(['raw', 'table', 'table'], array_column($findings, 'rule'));
        self::assertSame([6, 7, 9], array_column($findings, 'line'));
    }

    public function test_it_resolves_facade_classes_and_eloquent_models_held_in_variables(): void
    {
        $findings = (new DatabaseArchitecture(['jobs' => true]))->inspect('app/Queries/Example.php', <<<'SOURCE'
            <?php

            use App\Models\Jobs\JobListing;
            use Illuminate\Support\Facades\DB as Database;

            $database = Database::class;
            $database::table('jobs');
            $database::connection()->select('fixture');
            $database::transaction(fn () => null);

            $jobs = JobListing::class;
            $jobs::query()->where('unknown_alias.id', 1);
            $jobs::query()->where('id', 1)->get();
            SOURCE);

        self::assertSame(['table', 'raw', 'table'], array_column($findings, 'rule'));
    }

    public function test_it_rejects_resolved_table_names_in_validation_assertions_and_relation_queries(): void
    {
        $findings = (new DatabaseArchitecture(['jobs' => true]))->inspect('app/Queries/Example.php', <<<'SOURCE'
            <?php

            use App\Models\Jobs\JobListing;
            use Illuminate\Validation\Rule;

            $table = 'jo'.'bs';
            $model = JobListing::class;
            Rule::exists($table, 'id');
            Rule::exists($model, 'id');
            $this->assertDatabaseHas($table, ['id' => 1]);
            $this->assertDatabaseHas($model, ['id' => 1]);
            $relation->from($table);
            $relation->join($table, fn ($join) => $join);
            SOURCE);

        self::assertSame(['validation', 'table', 'table', 'join'], array_column($findings, 'rule'));
    }

    public function test_it_reports_resolved_calls_and_query_scope(): void
    {
        $rule = new DatabaseArchitecture(['jobs' => true]);
        $findings = $rule->inspect('app/Queries/Example.php', <<<'SOURCE'
            <?php

            namespace Example;

            use Illuminate\Support\Facades\DB as Database;
            use Illuminate\Database\Query\Builder as BaseBuilder;
            use Illuminate\Validation\Rule as Validate;

            final class Search
            {
                public function read(BaseBuilder $query): void
                {
                    $connection = Database::connection();
                    $connection->select('fixture');
                    $pdo = Database::connection()->getPdo();
                    $pdo->prepare('fixture');
                    Database::table('jobs as t')->join('jobs', 't.id', '=', 'jobs.id')->whereRaw('fixture');
                    $query->whereColumn('id', 'jobs.id');
                    Validate::exists('jobs', 'id');
                }
            }
            SOURCE);

        self::assertContains('builder', array_column($findings, 'rule'));
        self::assertSame(4, count(array_filter($findings, fn (array $finding): bool => $finding['rule'] === 'raw')));
        self::assertContains('join', array_column($findings, 'rule'));
        self::assertContains('validation', array_column($findings, 'rule'));
        self::assertContains('table', array_column($findings, 'rule'));
        self::assertContains('Example\\Search', array_column($findings, 'class'));
        self::assertContains('read', array_column($findings, 'method'));
    }

    public function test_it_accepts_schema_and_framework_relationships(): void
    {
        $rule = new DatabaseArchitecture(['jobs' => true]);

        self::assertSame([], $rule->inspect('database/migrations/example.php', <<<'SOURCE'
            <?php

            use Illuminate\Database\Schema\Blueprint;
            use Illuminate\Support\Facades\Schema;

            Schema::table('jobs', fn (Blueprint $table) => $table->index('title'));
            SOURCE));
        self::assertSame([], $rule->inspect('app/Queries/Example.php', <<<'SOURCE'
            <?php

            use App\Models\Jobs\JobListing;
            use Database\Factories\Users\UserFactory;
            use Illuminate\Database\Eloquent\Builder;
            use Illuminate\Support\Facades\DB;
            use Illuminate\Validation\Rule;

            DB::transaction(fn () => JobListing::query()->withCount('applications')->get());
            (new JobListing)->getConnection()->transaction(fn () => JobListing::query()->get());
            (new JobListing)->getConnection()->afterCommit(fn () => JobListing::query()->get());
            function values(UserFactory $factory): array { return $factory->demo()->raw(); }
            Rule::exists(JobListing::class, 'id');
            collect(['a', 'b'])->join(', ');
            SOURCE));
    }

    public function test_it_resolves_literal_dynamic_methods_and_chained_validation(): void
    {
        $rule = new DatabaseArchitecture(['jobs' => true]);
        $findings = $rule->inspect('app/Queries/Example.php', <<<'SOURCE'
            <?php

            use App\Models\Jobs\JobListing;
            use Illuminate\Support\Facades\DB as Database;
            use SanderMuller\FluentValidation\FluentRule as Fields;

            $method = 'sel'.'ect';
            $connection = Database::connection();
            $connection->{$method}('fixture');
            (new JobListing)->getConnection()->select('fixture');
            $table = 'jobs';
            $jobs = JobListing::query();
            $jobs->join($table, function ($join): void {});
            $jobs->from($table);
            Fields::integer()->nullable()->exists('jobs', 'id');
            Fields::integer()->nullable()->exists(JobListing::class, 'id');
            JobListing::query()->where('status', 'active')->join($table, function ($join): void {});
            $column = $table.'.created_at';
            JobListing::query()->orderBy($column);
            mysqli_query($connection, 'fixture');
            collect(['a'])->join(', ');
            SOURCE);

        self::assertSame(['raw', 'raw', 'builder', 'join', 'table', 'validation', 'join', 'table', 'raw'], array_column($findings, 'rule'));
    }

    public function test_it_rejects_sqlite_pdo_subclasses_and_table_aliases_in_a_known_builder(): void
    {
        $rule = new DatabaseArchitecture;
        $findings = $rule->inspect('app/Queries/Example.php', <<<'SOURCE'
            <?php

            use App\Models\Jobs\JobListing;
            use Pdo\Sqlite as Connection;

            $sqlite = new Connection('sqlite::memory:');
            $sqlite->exec('fixture');
            JobListing::query()->where('listing.id', 1);
            JobListing::query()->where(['listing.id' => 1]);
            JobListing::query()->where([['listing.id', '=', 1]]);
            JobListing::query()->where(['action' => 'listing.assigned']);
            JobListing::query()->where([['action', '=', 'listing.assigned']]);
            JobListing::query()->where((new JobListing)->getQualifiedKeyName(), 1);
            (new JobListing)->setTable('alternative_jobs');
            $app->make('db')->connection()->getPdo();
            SOURCE);

        self::assertSame(['raw', 'raw', 'table', 'table', 'table', 'table', 'raw'], array_column($findings, 'rule'));
    }

    public function test_it_checks_schema_lookups_and_methods_that_forward_table_identifiers(): void
    {
        $findings = (new DatabaseArchitecture(['jobs' => true]))->inspect('app/Actions/Example.php', <<<'SOURCE'
            <?php
            use Illuminate\Support\Facades\Schema as Structure;
            use App\Models\Jobs\JobListing;
            class Access {
                public function available(): bool {
                    $name = 'jo'.'bs';
                    return $this->installed($name) && self::present('jobs') && Structure::hasColumn('jobs', 'created_at');
                }
                private function installed(string $name): bool { return Structure::hasTable($name); }
                private static function present(string $table): bool { return Structure::hasIndex($table, ['id']); }
                private function model(): bool { return $this->installed((new JobListing)->getTable()); }
            }
            SOURCE);
        self::assertSame(['table', 'table', 'table'], array_column($findings, 'rule'));
        self::assertSame(['available'], array_values(array_unique(array_column($findings, 'method'))));
    }

    public function test_it_resolves_callable_facades_and_dynamic_raw_expressions_without_flagging_factories(): void
    {
        $findings = (new DatabaseArchitecture)->inspect('app/Queries/Example.php', <<<'SOURCE'
            <?php
            use Illuminate\Support\Facades\DB as Store;
            use App\Models\Jobs\JobListing;
            use Database\Factories\UserFactory;
            function execute(UserFactory $factory): void {
                $read = [Store::class, 'se'.'lect'];
                $read('fixture');
                call_user_func([Store::class, 'table'], 'jobs');
                $query = JobListing::query();
                $op = 'where'.'Raw';
                call_user_func_array([$query, $op], ['example']);
                $factory->raw();
            }
            SOURCE);
        self::assertSame(['raw', 'table', 'raw'], array_column($findings, 'rule'));
    }

    public function test_it_disallows_generated_sql_expressions_in_schema_without_rejecting_schema_builder_itself(): void
    {
        $findings = (new DatabaseArchitecture)->inspect('database/migrations/example.php', <<<'SOURCE'
            <?php
            use Illuminate\Support\Facades\Schema;
            use Illuminate\Database\Schema\Blueprint;
            Schema::table('jobs', function (Blueprint $table): void {
                $table->string('name')->index();
                $table->string('summary')->virtualAs('fixture expression');
                $table->string('stored_summary')->storedAs('fixture expression');
            });
            SOURCE);
        self::assertSame(['raw', 'raw'], array_column($findings, 'rule'));
    }
}
