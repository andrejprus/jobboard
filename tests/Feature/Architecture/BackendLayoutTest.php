<?php

namespace Tests\Feature\Architecture;

use App\Models\Audit\AuditLog;
use App\Models\Jobs\JobListing;
use App\Models\Moderation\Report;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

final class BackendLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_operations_and_adapters_live_in_their_layer_and_module(): void
    {
        foreach ([
            'App\\Actions\\Jobs\\PublishJobForm',
            'App\\Queries\\Applications\\ApplicationQuery',
            'App\\Services\\CompanyTeams\\CompanyAccess',
            'App\\Enums\\Identity\\Cabinet',
            'App\\Http\\Controllers\\Jobs\\JobController',
            'App\\Http\\Requests\\Identity\\LoginRequest',
            'App\\Http\\Resources\\Resumes\\Candidate\\ResumeResource',
            'App\\Models\\Jobs\\JobListing',
            'App\\Models\\Users\\User',
        ] as $class) {
            self::assertTrue(class_exists($class), $class);
        }
        self::assertDirectoryDoesNotExist(app_path('Modules'));
    }

    public function test_existing_discriminators_and_discovery_resolve_to_reorganized_classes(): void
    {
        $userClass = 'App\\Models\\Users\\User';
        $jobClass = 'App\\Models\\Jobs\\JobListing';
        $modelTypes = ['App\\Models\\User' => $userClass, 'App\\Models\\JobListing' => $jobClass];
        foreach ($modelTypes as $storedType => $class) {
            self::assertSame($class, Relation::getMorphedModel($storedType));
            self::assertSame($storedType, (new $class)->getMorphClass());
            self::assertSame($class, $class::factory()->modelName());
        }
        self::assertInstanceOf('App\\Policies\\Jobs\\JobListingPolicy', Gate::getPolicyFor($jobClass));
    }

    public function test_rows_with_legacy_model_types_still_resolve_and_authenticate(): void
    {
        $user = $this->seeker();
        $job = JobListing::factory()->create();
        $report = Report::factory()->create(['reportable_type' => 'App\\Models\\JobListing', 'reportable_id' => $job->id]);
        $audit = AuditLog::factory()->create(['subject_type' => 'App\\Models\\User', 'subject_id' => $user->id]);

        self::assertTrue($report->reportable->is($job));
        self::assertTrue($audit->subject->is($user));

        $secret = str_repeat('a', 48);
        $tokenId = DB::table('personal_access_tokens')->insertGetId([
            'tokenable_type' => 'App\\Models\\User', 'tokenable_id' => $user->id,
            'name' => 'Legacy fixture', 'token' => hash('sha256', $secret), 'abilities' => '["*"]',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->withToken($tokenId.'|'.$secret)->getJson('/api/v1/account/me')
            ->assertOk()->assertJsonPath('data.id', $user->id);
    }
}
