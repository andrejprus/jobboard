<?php

namespace Tests\Feature;

use App\Filters\BooleanSearch;
use App\Filters\Candidates\DirectoryProfessionalFilters;
use App\Filters\Jobs\JobSearchFilters;
use App\Filters\JsonFlag;
use App\Http\Middleware\SystemHealth\RecordApiMetrics;
use App\Models\CandidateProfiles\Profile;
use App\Models\Companies\Company;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobListing;
use App\Models\Skills\Skill;
use App\Models\SystemHealth\ApiRequestMetric;
use App\Models\SystemHealth\FailedJob;
use App\Models\Users\User;
use App\Services\SystemHealth\SystemHealth;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

final class MysqlRuntimeTest extends TestCase
{
    public function test_mysql_and_mariadb_literal_patterns_keep_user_wildcards_and_backslashes_escaped(): void
    {
        foreach (['mysql', 'mariadb'] as $driver) {
            $query = Skill::on($driver);
            BooleanSearch::whereContains($query, 'name', 'AB_100%\\');
            BooleanSearch::whereStartsWith($query, 'name', 'C_1', 'or');
            BooleanSearch::whereCaseInsensitiveEquals($query, 'name', 'R%_2', 'or');
            self::assertSame(['%AB\\_100\\%\\\\%', 'C\\_1%', 'R\\%\\_2'], $query->getBindings());
        }
    }

    public function test_search_and_metrics_on_a_fresh_database(): void
    {
        $database = 'jobboard_test_'.bin2hex(random_bytes(10));
        $default = DB::getDefaultConnection();
        $mysql = getenv('JOBBOARD_MYSQL_RUNTIME') === '1';
        if ($mysql) {
            // This opt-in integration test never reads the application's database settings.
            $settings = ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 3306, 'username' => 'root',
                'password' => '', 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'strict' => true];
            config(['database.connections.runtime_control' => $settings + ['database' => ''],
                'database.connections.runtime' => $settings + ['database' => $database]]);
            Schema::connection('runtime_control')->createDatabase($database);
        } else {
            config(['database.connections.runtime' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        }

        try {
            DB::setDefaultConnection('runtime');
            $this->checkJobFilters();
            $this->checkCandidateFilters();
            $this->checkMetrics($mysql);
        } finally {
            DB::setDefaultConnection($default);
            DB::purge('runtime');
            if ($mysql) {
                Schema::connection('runtime_control')->dropDatabaseIfExists($database);
                DB::purge('runtime_control');
            }
        }
    }

    private function checkJobFilters(): void
    {
        Schema::create((new JobListing)->getTable(), static function (Blueprint $table): void {
            $table->id();
        });
        Schema::create((new JobFormDetails)->getTable(), static function (Blueprint $table): void {
            $table->unsignedBigInteger('job_id')->primary();
            $table->json('data');
            $table->bigInteger('salary_min_minor');
            $table->bigInteger('salary_max_minor')->nullable();
        });
        foreach ([true, 1, '1', false, 0, '0', null, '1abc', 'false', 2, 'true', [true]] as $index => $flag) {
            JobListing::query()->insert(['id' => $index + 1]);
            JobFormDetails::query()->insert(['job_id' => $index + 1, 'salary_min_minor' => 200000,
                'data' => json_encode(['salary' => ['visible' => $flag], 'location' => ['relocation' => $flag, 'visa_sponsorship' => $flag]], JSON_THROW_ON_ERROR)]);
        }
        self::assertSame([4, 5, 6], JsonFlag::enabled(JobFormDetails::query(), 'data->location->relocation', false)
            ->orderBy('job_id')->pluck('job_id')->all());
        foreach (['has_salary', 'relocation', 'visa_sponsorship'] as $filter) {
            $query = JobSearchFilters::apply(JobListing::query(), [$filter => true], ['country' => null, 'region' => null, 'city' => null]);
            self::assertSame([1, 2, 3], $query->orderBy('id')->pluck('id')->all(), $filter);
        }
    }

    private function checkCandidateFilters(): void
    {
        Schema::create((new User)->getTable(), static function (Blueprint $table): void {
            $table->id();
        });
        Schema::create((new Profile)->getTable(), static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->json('data');
        });
        foreach (['C_1 100% Remote', 'C01 100% Remote', 'C_1 1000 Remote'] as $index => $headline) {
            User::query()->insert(['id' => $index + 1]);
            Profile::query()->insert(['user_id' => $index + 1, 'data' => json_encode(['headline' => $headline], JSON_THROW_ON_ERROR)]);
        }
        $query = User::query();
        DirectoryProfessionalFilters::apply($query, new Company, ['headline' => 'C_1 100%']);
        self::assertSame([1], $query->pluck('id')->all());
    }

    private function checkMetrics(bool $mysql): void
    {
        Schema::create((new ApiRequestMetric)->getTable(), static function (Blueprint $table): void {
            $table->id();
            $table->dateTime('hour');
            $table->string('route', 200);
            $table->unsignedSmallInteger('status');
            foreach (['requests', 'duration_ms', 'sql_ms', 'slow_queries'] as $name) {
                $table->unsignedBigInteger($name);
            }
            $table->unique(['hour', 'route', 'status']);
        });
        Schema::create((new FailedJob)->getTable(), static function (Blueprint $table): void {
            $table->id();
            $table->string('queue');
            $table->dateTime('failed_at');
        });
        $this->freezeTime();
        foreach ([200, 200, 500] as $status) {
            (new RecordApiMetrics)->handle(Request::create('/'), static fn () => new Response('', $status));
        }
        $health = (new SystemHealth)->read();
        self::assertSame($mysql ? 'mysql' : 'sqlite', $health['database']['driver']);
        self::assertSame('ok', $health['database']['status']);
        if ($mysql) {
            self::assertGreaterThan(0, $health['database']['size_bytes']);
        }
        self::assertSame(3, $health['api']['requests']);
        self::assertSame(1, $health['api']['error_requests']);
        self::assertCount(1, $health['api']['routes']);
    }
}
