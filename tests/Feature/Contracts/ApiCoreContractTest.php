<?php

namespace Tests\Feature\Contracts;

use App\Http\Middleware\Identity\EnsureAccountIsActive;
use App\Models\Applications\Application;
use App\Models\AtsPipeline\RecruitmentCase;
use App\Models\AtsPipeline\RecruitmentStageTransition;
use App\Models\Companies\CompanyProfile;
use App\Models\Interviews\RecruitmentInterview;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobListing;
use App\Models\Messaging\Conversation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use stdClass;
use Tests\TestCase;

final class ApiCoreContractTest extends TestCase
{
    use RefreshDatabase;

    private const PUBLIC_ACCOUNT_OPERATIONS = [
        'account.register.candidate',
        'account.register.employer',
        'account.login',
        'account.password.request',
        'account.password.update',
        'account.tokens.store',
        'auth.register.candidate',
        'auth.register.employer',
        'auth.login',
        'auth.sign-in-options',
        'auth.password.request',
        'auth.password.update',
        'auth.tokens.store',
    ];

    private const PRIMITIVES = ['array', 'boolean', 'integer', 'null', 'number', 'object', 'string'];

    private ?stdClass $coreContract = null;

    public function test_every_versioned_route_has_the_correct_audience_middleware(): void
    {
        $inventory = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/')) {
                continue;
            }

            [, , $audience] = explode('/', $route->uri(), 4);
            $name = $route->getName();
            $middleware = $route->gatherMiddleware();
            $roles = array_values(array_filter($middleware, static fn (string $item): bool => str_starts_with($item, 'role:')));
            if ($audience === 'config') {
                $this->assertContains($name, ['config.pages.job-details', 'config.public', 'config.theme'], $route->uri());
                $this->assertContains('api', $middleware, $name);
                $this->assertNotContains('auth:sanctum', $middleware, $name);
                $this->assertNotContains(EnsureAccountIsActive::class, $middleware, $name);
                $this->assertSame([], $roles, $name);
                $this->assertSame(['GET', 'HEAD'], $route->methods(), $name);

                continue;
            }
            $taxonomy = in_array($audience, ['job-categories', 'professions', 'skills', 'industries'], true);
            if ($taxonomy || in_array($audience, ['countries', 'regions', 'cities', 'locations'], true)) {
                $this->assertIsString($name, $route->uri());
                $this->assertStringStartsWith($taxonomy ? 'taxonomy.' : 'geography.', $name);
                $this->assertContains('api', $middleware, $name);
                $this->assertNotContains('auth:sanctum', $middleware, $name);
                $this->assertNotContains(EnsureAccountIsActive::class, $middleware, $name);
                $this->assertSame([], $roles, $name);
                $this->assertSame(['GET', 'HEAD'], $route->methods(), $name);

                continue;
            }
            $inventory[] = $audience;

            $this->assertContains($audience, ['account', 'auth', 'public', 'candidate', 'employer', 'admin'], $route->uri());
            $this->assertIsString($name, $route->uri());
            $prefix = in_array($audience, ['account', 'auth'], true) ? "{$audience}." : "audience.{$audience}.";
            $this->assertStringStartsWith($prefix, $name);
            $this->assertContains('api', $middleware, $name);

            if ($audience === 'public' || in_array($name, self::PUBLIC_ACCOUNT_OPERATIONS, true)) {
                $this->assertNotContains('auth:sanctum', $middleware, $name);
                $this->assertNotContains(EnsureAccountIsActive::class, $middleware, $name);
            } else {
                $this->assertContains('auth:sanctum', $middleware, $name);
                $this->assertContains(EnsureAccountIsActive::class, $middleware, $name);
            }

            $this->assertSame(in_array($audience, ['public', 'account', 'auth'], true) ? [] : ["role:{$audience}"], $roles, $name);
            if ($audience === 'public') {
                if ($name === 'audience.public.contact.store') {
                    $this->assertSame(['POST'], $route->methods(), $name);
                    $this->assertContains('throttle:5,60', $middleware, $name);
                } elseif ($name === 'audience.public.vacancy-sources.refresh') {
                    $this->assertSame(['POST'], $route->methods(), $name);
                } else {
                    $this->assertSame(['GET', 'HEAD'], $route->methods(), $name);
                }
            }
        }

        $this->assertCount(6, array_unique($inventory));
        foreach (self::PUBLIC_ACCOUNT_OPERATIONS as $name) {
            $expected = $name === 'auth.sign-in-options' ? ['GET', 'HEAD'] : ['POST'];
            $this->assertSame($expected, Route::getRoutes()->getByName($name)?->methods(), $name);
        }
    }

    public function test_manifest_bindings_and_schema_definitions_reference_existing_contracts(): void
    {
        $contract = $this->contract();
        foreach ($contract->operations as $name => $operation) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, $name);
            $this->assertSame($operation->uri, $route->uri(), $name);
            $methods = $operation->method === 'GET' ? ['GET', 'HEAD'] : [$operation->method];
            $this->assertSame($methods, $route->methods(), $name);
            foreach ($operation->middleware ?? [] as $middleware) {
                $this->assertContains($middleware, $route->gatherMiddleware(), $name);
            }
            if (isset($operation->schema)) {
                $this->assertTrue(property_exists($contract->schemas, $operation->schema), $name);
            }
        }

        foreach ($contract->schemas as $name => $schema) {
            $this->assertSchemaDefinition($schema, [$name]);
        }
    }

    public function test_client_authentication_has_an_explicit_versioned_response(): void
    {
        $user = $this->seeker(['password' => 'client-schema-password']);
        $response = $this->contractRequest('account.tokens.store', body: [
            'email' => $user->email, 'password' => 'client-schema-password', 'device_name' => 'Contract fixture',
        ], status: 201);

        $this->withToken($response->json('data.token'));
        $this->contractRequest('account.me')->assertJsonPath('data.id', $user->id);
    }

    public function test_company_details_support_old_empty_profiles_and_exclude_private_office_fields_in_both_apis(): void
    {
        $company = $this->employer()->company;
        $versioned = fn () => $this->contractRequest('audience.public.companies.show', ['slug' => $company->slug]);
        $legacy = fn () => $this->getJson('/api/companies/'.$company->slug)->assertOk();
        $versioned()->assertJsonPath('data.profile', null);
        $legacy()->assertJsonPath('profile', null);

        $profile = $company->publicProfile()->create([
            'email' => 'private@employer.example', 'phone' => '+1 202 555 0199', 'office_address' => 'Private office',
            'legal_address' => 'Private address', 'legal_name' => 'Private name', 'registration_number' => 'Private identifier',
            'vat_number' => 'Private tax number', 'public_email' => 'careers@employer.example', 'postal_code' => '12345',
        ]);
        foreach ([[$versioned(), 'data.profile'], [$legacy(), 'profile']] as [$response, $prefix]) {
            $response->assertJsonPath($prefix.'.public_email', 'careers@employer.example')->assertJsonPath($prefix.'.postal_code', null);
            foreach (CompanyProfile::PUBLIC_DETAIL_FIELDS as $field) {
                $response->assertJsonPath($prefix.'.'.$field, null);
            }
            foreach (['office_address', 'legal_address', 'legal_name', 'registration_number', 'vat_number', 'phone', 'email', 'demo_profile_seeded_at'] as $private) {
                $response->assertJsonMissingPath($prefix.'.'.$private);
            }
        }
        $profile->update(['office_latitude' => 0, 'office_longitude' => 21.1318, 'public_address' => 'Meeting square']);
        foreach ([[$versioned(), 'data.profile'], [$legacy(), 'profile']] as [$response, $prefix]) {
            $response->assertJsonPath($prefix.'.office_latitude', 0)->assertJsonPath($prefix.'.office_longitude', 21.1318)
                ->assertJsonPath($prefix.'.postal_code', '12345');
        }
    }

    public function test_public_and_employer_job_resources_use_distinct_shapes_and_bound_page_sizes(): void
    {
        $owner = $this->employer();
        $anotherOwner = $this->employer();
        $jobs = JobListing::factory()->for($owner->company)->count(12)->create();
        $job = $jobs->first();
        $foreign = JobListing::factory()->for($anotherOwner->company)->create();
        $hidden = JobListing::factory()->for($owner->company)->create(['status' => 'closed', 'is_draft' => true]);
        $mine = ['company_id' => $owner->company->id];

        $public = $this->contractRequest('audience.public.jobs.index', $mine);
        $public->assertJsonCount(10, 'data')->assertJsonPath('meta.total', 12);
        $this->contractRequest('audience.public.jobs.show', ['slug' => $job->slug])->assertJsonPath('data.id', $job->id);
        $this->contractRequest('audience.public.companies.show', ['slug' => $owner->company->slug])
            ->assertJsonCount(10, 'data.jobs')->assertJsonPath('meta.jobs.total', 12);
        $this->getJson(route('audience.public.jobs.show', ['slug' => $hidden->slug], false))->assertNotFound();

        Sanctum::actingAs($owner);
        $owned = $this->contractRequest('audience.employer.jobs.index', [...$mine, 'per_page' => 50]);
        $owned->assertJsonCount(13, 'data')->assertJsonPath('meta.total', 13);
        $this->assertContains($hidden->id, array_column($owned->json('data'), 'id'));
        $this->assertNotContains($foreign->id, array_column($owned->json('data'), 'id'));
        $this->getJson(route('audience.employer.jobs.index', [...$mine, 'per_page' => 51], false))
            ->assertUnprocessable()->assertJsonValidationErrors('per_page');
        $this->getJson(route('audience.employer.jobs.index', ['company_id' => $anotherOwner->company->id], false))->assertForbidden();
    }

    public function test_dashboard_and_application_resources_project_the_audience_and_scope(): void
    {
        $owner = $this->employer();
        $anotherOwner = $this->employer();
        $candidate = $this->seeker();
        $job = JobListing::factory()->for($owner->company)->create();
        $foreignJob = JobListing::factory()->for($anotherOwner->company)->create();
        $current = Application::factory()->for($candidate, 'user')->for($job, 'job')->create();
        $ownForeignCompany = Application::factory()->for($candidate, 'user')->for($foreignJob, 'job')->create();
        Application::factory()->for($foreignJob, 'job')->create();

        $this->getJson(route('audience.candidate.dashboard', absolute: false))->assertUnauthorized();
        Sanctum::actingAs($candidate);
        $this->contractRequest('audience.candidate.dashboard')->assertJsonPath('data.stats.applications', 2);
        $candidateList = $this->contractRequest('audience.candidate.applications.index')->assertJsonCount(2, 'data');
        $this->assertEqualsCanonicalizing([$current->id, $ownForeignCompany->id], array_column($candidateList->json('data'), 'id'));
        $this->getJson(route('audience.employer.dashboard', absolute: false))->assertForbidden();

        Sanctum::actingAs($owner);
        $this->contractRequest('audience.employer.dashboard')->assertJsonPath('data.metrics.applications', 1)
            ->assertJsonStructure(['data' => ['company', 'role', 'metrics', 'latest_applications', 'can_manage_jobs']]);
        $this->contractRequest('audience.employer.applications.index')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $current->id);
        $this->contractRequest('audience.employer.applications.show', ['application' => $current->id])
            ->assertJsonPath('data.candidate.id', $candidate->id)->assertJsonPath('data.cover_letter', $current->cover_letter);
        $this->getJson(route('audience.employer.applications.show', ['application' => $ownForeignCompany->id], false))->assertNotFound();
        $this->getJson(route('audience.employer.applications.index', ['per_page' => 51], false))
            ->assertUnprocessable()->assertJsonValidationErrors('per_page');

        Sanctum::actingAs($this->admin('analyst'));
        $this->contractRequest('audience.admin.dashboard')->assertJsonPath('data.metrics.applications', 3)
            ->assertJsonMissingPath('data.technical');

        Sanctum::actingAs($this->admin('technical'));
        $this->contractRequest('audience.admin.dashboard')->assertJsonPath('data.technical.database.driver', 'sqlite')
            ->assertJsonCount(6, 'data.registration_trend');
    }

    public function test_public_job_details_exclude_internal_fields_from_the_structured_editor(): void
    {
        $job = JobListing::factory()->create(['screening_questions' => [
            ['id' => 'available', 'type' => 'boolean', 'label' => 'Are you available?', 'required' => true],
        ]]);
        JobFormDetails::create(['job_id' => $job->id, 'data' => [
            'department_id' => 999,
            'recruiter_id' => 999,
            'language' => 'en',
            'work_format' => 'hybrid',
            'location' => ['country' => 'LT', 'latitude' => 54.687, 'longitude' => 25.279],
            'salary' => ['min' => 2500, 'max' => 4000, 'visible' => false],
            'application' => ['method' => 'internal', 'external_url' => 'https://company.example/only-for-external'],
            'contact' => ['visibility' => 'hidden', 'email' => 'recruiter@example.test'],
        ]]);

        $this->contractRequest('audience.public.jobs.show', ['slug' => $job->slug])
            ->assertJsonPath('data.form.location.country', 'LT')
            ->assertJsonPath('data.form.salary', null)
            ->assertJsonPath('data.form.contact', null)
            ->assertJsonMissingPath('data.form.application.external_url')
            ->assertJsonPath('data.screening_questions.0', [
                'id' => 'available', 'label' => 'Are you available?', 'type' => 'boolean', 'required' => true,
            ]);
    }

    public function test_application_pages_and_dashboard_previews_bound_results_while_counting_the_entire_scope(): void
    {
        $owner = $this->employer();
        $candidate = $this->seeker();
        $jobs = JobListing::factory()->for($owner->company)->count(52)->create();
        foreach ($jobs as $job) {
            Application::factory()->for($candidate, 'user')->for($job, 'job')->create();
        }

        Sanctum::actingAs($candidate);
        $this->contractRequest('audience.candidate.dashboard')
            ->assertJsonCount(5, 'data.latest_applications')->assertJsonPath('data.stats.applications', 52);
        $this->contractRequest('audience.candidate.applications.index')
            ->assertJsonCount(20, 'data')->assertJsonPath('meta.total', 52);
        Sanctum::actingAs($owner);
        $this->contractRequest('audience.employer.dashboard')
            ->assertJsonCount(5, 'data.latest_applications')->assertJsonPath('data.metrics.applications', 52);
        $this->contractRequest('audience.employer.applications.index', ['per_page' => 50])
            ->assertJsonCount(50, 'data')->assertJsonPath('meta.total', 52);
    }

    public function test_stage_transitions_validate_the_tenant_and_preserve_candidate_history(): void
    {
        $owner = $this->employer();
        $other = $this->employer();
        $candidate = $this->seeker();
        $job = JobListing::factory()->for($owner->company)->create();
        $application = Application::factory()->for($candidate, 'user')->for($job, 'job')->create();
        $params = ['application' => $application->id];
        $move = route('audience.employer.applications.move', $params, false);
        $withdraw = route('audience.candidate.applications.withdraw', ['id' => $application->id], false);

        Sanctum::actingAs($other);
        $this->patchJson($move, ['stage_key' => 'review'])->assertNotFound();
        $this->patchJson($move.'?company_id='.$owner->company->id, ['stage_key' => 'review'])->assertForbidden();

        Sanctum::actingAs($owner);
        $this->patchJson($move, ['stage_key' => 'unconfigured'])->assertUnprocessable()->assertJsonValidationErrors('stage_key');
        $this->assertDatabaseMissing(RecruitmentCase::class, ['application_id' => $application->id]);
        $this->contractRequest('audience.employer.applications.move', $params, ['stage_key' => 'review'])
            ->assertJsonPath('data.stage_key', 'review')->assertJsonPath('data.status', 'reviewed');
        $this->contractRequest('audience.employer.pipeline', ['job_id' => $job->id])
            ->assertJsonPath('data.1.applications.0.allowed_stage_keys.0', 'new')
            ->assertJsonMissingPath('data.1.applications.0.candidate.email');
        $this->contractRequest('audience.employer.applications.move', $params, ['stage_key' => 'review']);
        $this->assertSame(1, RecruitmentStageTransition::query()->where('application_id', $application->id)->count());

        $this->postJson($move, ['stage_key' => 'interview'])->assertMethodNotAllowed();
        $this->postJson(route('audience.employer.applications.notes.store', $params, false), ['body' => 'Internal fixture note.'])->assertCreated();
        $this->contractRequest('audience.employer.applications.show', $params)->assertJsonPath('data.notes.0.body', 'Internal fixture note.');

        Sanctum::actingAs($this->seeker());
        $this->patchJson($withdraw)->assertNotFound();
        Sanctum::actingAs($candidate);
        $this->contractRequest('audience.candidate.applications.index')
            ->assertJsonPath('data.0.history.0.status', 'sent')
            ->assertJsonPath('data.0.history.1.status', 'reviewed')
            ->assertJsonPath('data.0.public_status', 'reviewing')
            ->assertJsonMissingPath('data.0.notes')
            ->assertJsonMissingPath('data.0.history.1.actor_id');
        $this->contractRequest('audience.candidate.applications.withdraw', ['id' => $application->id])
            ->assertJsonPath('data.status', 'withdrawn')->assertJsonPath('data.can_withdraw', false);
        $this->contractRequest('audience.candidate.applications.withdraw', ['id' => $application->id])
            ->assertJsonCount(3, 'data.history');

        Sanctum::actingAs($owner);
        $this->patchJson($move, ['stage_key' => 'interview'])->assertConflict();
        $this->assertDatabaseHas(RecruitmentCase::class, ['application_id' => $application->id, 'stage_key' => 'review']);
    }

    public function test_candidate_timeline_distinguishes_public_states_views_and_private_stages(): void
    {
        $owner = $this->employer();
        $candidate = $this->seeker();
        $job = JobListing::factory()->for($owner->company)->create();
        $application = Application::factory()->for($candidate, 'user')->for($job, 'job')->create([
            'created_at' => now()->subDay()->startOfSecond(),
            'updated_at' => now()->subDay()->startOfSecond(),
        ]);
        $otherCandidate = $this->seeker();
        $otherApplication = Application::factory()->for($otherCandidate, 'user')->for($job, 'job')->create();
        $conversation = Conversation::factory()->for($job, 'jobListing')->for($candidate, 'seeker')->for($owner, 'employer')->create();
        Conversation::factory()->for($job, 'jobListing')->for($otherCandidate, 'seeker')->for($owner, 'employer')->create();
        foreach (range(1, 4) as $days) {
            $interviews[] = RecruitmentInterview::factory()->for($application)->for($owner->company)->create(['starts_at' => now()->addDays($days)]);
        }
        RecruitmentInterview::factory()->for($otherApplication, 'application')->for($owner->company)->create(['starts_at' => now()->addHour()]);
        $params = ['application' => $application->id];
        $path = "/api/v1/candidate/applications/{$application->id}";
        $move = route('audience.employer.applications.move', $params, false);

        Sanctum::actingAs($owner);
        $this->travelTo(now()->startOfSecond());
        $viewedAt = now()->toIso8601String();
        $this->patchJson(route('audience.employer.applications.viewed', $params, false))->assertOk();
        $this->travel(1)->minute();
        $this->patchJson($move, ['stage_key' => 'shortlist'])->assertOk();
        $this->postJson(route('audience.employer.applications.notes.store', $params, false), ['body' => 'Internal fixture note.'])->assertCreated();

        Sanctum::actingAs($candidate);
        $this->contractRequest('audience.candidate.applications.show', ['id' => $application->id])
            ->assertJsonPath('data.status', 'viewed')
            ->assertJsonPath('data.public_status', 'submitted')
            ->assertJsonPath('data.updated_at', $viewedAt)
            ->assertJsonPath('data.public_timeline.0.status', 'submitted')
            ->assertJsonPath('data.public_timeline.1', ['status' => 'viewed', 'kind' => 'event', 'created_at' => $viewedAt])
            ->assertJsonCount(2, 'data.public_timeline')
            ->assertJsonCount(3, 'data.interviews')->assertJsonPath('data.interviews.0.id', $interviews[0]->id)
            ->assertJsonMissingPath('data.interviews.0.location')
            ->assertJsonCount(1, 'data.conversations')->assertJsonPath('data.conversations.0.id', $conversation->id)
            ->assertJsonMissingPath('data.notes')->assertJsonMissingPath('data.scorecards')
            ->assertJsonMissingPath('data.public_timeline.1.actor_id')->assertDontSee('Internal fixture note.');
        $this->getJson('/api/v1/candidate/applications')->assertOk()
            ->assertJsonPath('data.0.public_status', 'submitted')
            ->assertJsonMissingPath('data.0.stage_key');
        Sanctum::actingAs($otherCandidate);
        $this->getJson($path)->assertNotFound();

        Sanctum::actingAs($owner);
        $this->putJson(route('audience.employer.pipeline.stages.update', absolute: false), ['stages' => [
            ['key' => 'new', 'name' => 'New', 'public_status' => 'pending'],
            ['key' => 'shortlist', 'name' => 'Internal shortlist'],
            ['key' => 'candidate-shortlist', 'name' => 'Visible shortlist', 'public_status' => 'shortlisted'],
            ['key' => 'seen', 'name' => 'Record view', 'public_status' => 'viewed'],
            ['key' => 'reject', 'name' => 'Reject', 'public_status' => 'rejected'],
        ]])->assertOk();
        $this->travel(1)->minute();
        $shortlistedAt = now()->toIso8601String();
        $this->patchJson($move, ['stage_key' => 'candidate-shortlist'])->assertOk();
        Sanctum::actingAs($candidate);
        $this->getJson($path)->assertOk()
            ->assertJsonPath('data.public_status', 'shortlisted')
            ->assertJsonPath('data.updated_at', $shortlistedAt)
            ->assertJsonPath('data.public_timeline.2.kind', 'status')
            ->assertJsonPath('data.public_timeline.2.status', 'shortlisted')
            ->assertJsonPath('data.can_withdraw', true);
        Sanctum::actingAs($owner);
        $this->travel(1)->minute();
        $this->patchJson($move, ['stage_key' => 'seen'])->assertOk();
        Sanctum::actingAs($candidate);
        $this->getJson($path)->assertOk()
            ->assertJsonPath('data.public_status', 'shortlisted')
            ->assertJsonPath('data.public_timeline.3.status', 'viewed')
            ->assertJsonPath('data.public_timeline.3.kind', 'event');

        $this->travel(1)->minute();
        $this->patchJson($path.'/withdraw')->assertOk()
            ->assertJsonPath('data.public_status', 'withdrawn')
            ->assertJsonPath('data.public_timeline.4.status', 'withdrawn')
            ->assertJsonPath('data.can_withdraw', false);
        $this->patchJson($path.'/withdraw')->assertOk()->assertJsonCount(5, 'data.public_timeline');
        $job->forceFill(['paused_at' => now()])->save();
        $this->getJson($path)->assertOk()->assertJsonPath('data.job.id', $job->id)
            ->assertJsonPath('data.job_available', false)->assertJsonPath('data.public_status', 'withdrawn');

        Sanctum::actingAs($owner);
        $otherMove = route('audience.employer.applications.move', ['application' => $otherApplication->id], false);
        $this->patchJson($otherMove, ['stage_key' => 'reject'])->assertOk();
        $this->patchJson($otherMove, ['stage_key' => 'seen'])->assertOk()
            ->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.stage_key', 'reject');
        $this->patchJson($otherMove, ['stage_key' => 'seen'])->assertOk();
        self::assertSame(1, RecruitmentStageTransition::query()->where('application_id', $otherApplication->id)
            ->where('public_status', 'viewed')->count());
        Sanctum::actingAs($otherCandidate);
        $otherPath = "/api/v1/candidate/applications/{$otherApplication->id}";
        $this->getJson($otherPath)->assertOk()->assertJsonPath('data.public_status', 'rejected')->assertJsonPath('data.can_withdraw', false);
        $this->patchJson($otherPath.'/withdraw')->assertConflict();
    }

    public function test_job_lifecycle_hides_paused_and_archived_jobs_and_denies_invalid_publication(): void
    {
        $owner = $this->employer();
        $other = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create();
        $params = ['id' => $job->id];
        $action = route('audience.employer.jobs.action', $params, false);
        $public = route('audience.public.jobs.show', ['slug' => $job->slug], false);

        Sanctum::actingAs($other);
        $this->postJson($action, ['action' => 'archive'])->assertForbidden();
        Sanctum::actingAs($owner);
        $this->postJson($action, ['action' => 'invented'])->assertUnprocessable()->assertJsonValidationErrors('action');
        $this->contractRequest('audience.employer.jobs.action', $params, ['action' => 'pause'])->assertJsonPath('data.lifecycle', 'paused');
        $this->getJson($public)->assertNotFound();
        $this->contractRequest('audience.employer.jobs.action', $params, ['action' => 'publish'])->assertJsonPath('data.lifecycle', 'active');
        $this->getJson($public)->assertOk();
        $this->contractRequest('audience.employer.jobs.action', $params, ['action' => 'archive'])->assertJsonPath('data.lifecycle', 'archived');
        $this->postJson($action, ['action' => 'publish'])->assertUnprocessable();
        $this->getJson($public)->assertNotFound();
        $this->assertNotNull($job->fresh()->archived_at);
    }

    public function test_job_offer_contract_projects_only_the_authorized_version(): void
    {
        $owner = $this->employer();
        $candidate = $this->seeker();
        $job = JobListing::factory()->for($owner->company)->create();
        $application = Application::factory()->for($job, 'job')->for($candidate)->create();
        $params = ['application' => $application->id];
        $employer = 'audience.employer.applications.offers.';
        $seeker = 'audience.candidate.applications.offers.';
        $fields = ['title' => 'Engineer', 'terms' => 'Full-time employment', 'expires_on' => now()->addWeek()->toDateString()];

        Sanctum::actingAs($owner);
        $id = $this->contractRequest($employer.'store', $params, $fields, 201)->json('data.id');
        $this->contractRequest($employer.'index', $params)->assertJsonPath('data.0.status', 'draft');
        $params['offer'] = $id;
        $this->contractRequest($employer.'update', $params, [...$fields, 'revision' => 1]);
        foreach (['submit', 'approve', 'send'] as $index => $action) {
            $this->contractRequest($employer.'action', $params, ['action' => $action, 'revision' => $index + 2]);
        }

        Sanctum::actingAs($candidate);
        $this->contractRequest($seeker.'index', ['application' => $application->id])
            ->assertJsonPath('meta.can_respond', true)->assertJsonMissingPath('data.0.revision');
        $this->contractRequest($seeker.'respond', $params, ['response' => 'decline'])->assertJsonPath('data.status', 'declined');
    }

    public function test_candidate_search_and_contact_responses_match_their_contracts(): void
    {
        $candidate = $this->seeker();
        $owner = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create();
        Sanctum::actingAs($owner);
        $this->contractRequest('audience.employer.candidate-search')
            ->assertJsonPath('data.0.id', $candidate->id)->assertJsonMissingPath('data.0.email');
        $parameters = ['candidate' => $candidate->id];
        $this->contractRequest('audience.employer.candidates.invitation-jobs', $parameters)->assertJsonPath('data.0.id', $job->id);
        $this->contractRequest('audience.employer.candidates.invite', $parameters, ['job_id' => $job->id], 201);
        $this->contractRequest('audience.employer.candidates.invite', $parameters, ['job_id' => $job->id]);
        $message = ['seeker_id' => $candidate->id, 'message' => 'Contract fixture', 'client_nonce' => '98aff55f-fcea-49a2-8e63-68ea29c535dc'];
        $conversation = $this->contractRequest('audience.employer.messages.start', body: $message, status: 201)->json('conversation.id');
        $this->contractRequest('audience.employer.messages.start', body: $message)->assertJsonPath('conversation.id', $conversation);
    }

    public function test_interviews_publish_separate_employer_and_candidate_contracts(): void
    {
        $owner = $this->employer();
        $candidate = $this->seeker();
        $job = JobListing::factory()->for($owner->company)->create();
        $application = Application::factory()->for($job, 'job')->for($candidate)->create();
        $start = now()->addDays(2);
        $schedule = ['application_id' => $application->id, 'title' => 'First conversation', 'interview_type' => 'online',
            'meeting_url' => 'https://meeting.example/one', 'timezone' => 'Europe/Paris',
            'starts_at' => $start->toIso8601String(), 'ends_at' => $start->copy()->addHour()->toIso8601String()];

        Sanctum::actingAs($owner);
        $id = $this->contractRequest('audience.employer.interviews.store', body: $schedule, status: 201)->json('data.id');
        $this->contractRequest('audience.employer.interviews.index')->assertJsonPath('data.0.interviewers', []);
        $this->contractRequest('audience.employer.interviews.calendar', ['month' => $start->format('Y-m')])->assertJsonPath('data.0.count', 1);
        $this->contractRequest('audience.employer.interviews.history', ['interview' => $id])->assertJsonPath('data.0.action', 'interview.scheduled');
        Sanctum::actingAs($candidate);
        $this->contractRequest('audience.candidate.interviews.index')->assertJsonMissingPath('data.0.interviewers')->assertJsonPath('data.0.meeting_url', $schedule['meeting_url']);
        $this->contractRequest('audience.candidate.interviews.respond', ['interview' => $id], ['status' => 'accepted'])
            ->assertJsonPath('data.status', 'accepted');
    }

    private function contractRequest(string $operationName, array $routeParameters = [], array $body = [], int $status = 200): TestResponse
    {
        $contract = $this->contract();
        $operation = $contract->operations->{$operationName};
        $response = $this->json($operation->method, route($operationName, $routeParameters, false), $body)->assertStatus($status);
        $decoded = json_decode($response->getContent(), flags: JSON_THROW_ON_ERROR);
        $this->assertSchema($contract->schemas->{$operation->schema}, $decoded, $operationName);

        return $response;
    }

    private function contract(): stdClass
    {
        return $this->coreContract ??= json_decode(file_get_contents(base_path('resources/contracts/core.json')), flags: JSON_THROW_ON_ERROR);
    }

    private function assertSchemaDefinition(mixed $schema, array $seen): void
    {
        if (is_string($schema)) {
            foreach (explode('|', $schema) as $type) {
                if (str_starts_with($type, '@')) {
                    $this->assertSchemaReference(substr($type, 1), $seen);
                } else {
                    $this->assertContains($type, self::PRIMITIVES);
                }
            }

            return;
        }
        if (is_array($schema)) {
            $this->assertContains(count($schema), [1, 2]);
            if (count($schema) === 2) {
                $this->assertIsInt($schema[1]);
                $this->assertGreaterThanOrEqual(0, $schema[1]);
            }
            $this->assertSchemaDefinition($schema[0], $seen);

            return;
        }

        $this->assertInstanceOf(stdClass::class, $schema);
        foreach (get_object_vars($schema) as $property => $field) {
            if ($property === '$extends') {
                $this->assertIsString($field);
                $this->assertInstanceOf(stdClass::class, $this->contract()->schemas->{$field} ?? null);
                $this->assertSchemaReference($field, $seen);
            } else {
                $this->assertSchemaDefinition($field, $seen);
            }
        }
    }

    private function assertSchemaReference(string $name, array $seen): void
    {
        $schemas = $this->contract()->schemas;
        $this->assertTrue(property_exists($schemas, $name), 'Undefined schema '.$name);
        $this->assertNotContains($name, $seen, 'Cyclic schema reference '.$name);
        $this->assertSchemaDefinition($schemas->{$name}, [...$seen, $name]);
    }

    private function assertSchema(mixed $schema, mixed $value, string $path): void
    {
        if (is_string($schema)) {
            $reference = null;
            foreach (explode('|', $schema) as $type) {
                if (str_starts_with($type, '@')) {
                    $reference = substr($type, 1);
                } elseif ($this->isType($type, $value)) {
                    $this->addToAssertionCount(1);

                    return;
                }
            }
            if ($reference !== null) {
                $this->assertSchema($this->contract()->schemas->{$reference}, $value, $path);

                return;
            }
            $this->fail($path.' expected '.$schema.', got '.get_debug_type($value));
        }
        if (is_array($schema)) {
            $this->assertIsArray($value, $path);
            if (isset($schema[1])) {
                $this->assertLessThanOrEqual($schema[1], count($value), $path);
            }
            foreach ($value as $index => $item) {
                $this->assertSchema($schema[0], $item, $path.'.'.$index);
            }

            return;
        }

        $properties = $this->schemaProperties($schema);
        $this->assertInstanceOf(stdClass::class, $value, $path);
        $unknownProperties = array_diff(array_keys(get_object_vars($value)), array_map(fn (string $key): string => rtrim($key, '?'), array_keys($properties)));
        $this->assertSame([], array_values($unknownProperties), 'Unexpected fields at '.$path);
        foreach ($properties as $key => $field) {
            $property = rtrim($key, '?');
            if (str_ends_with($key, '?') && ! property_exists($value, $property)) {
                continue;
            }
            $propertyPath = $path.'.'.$property;
            $this->assertTrue(property_exists($value, $property), 'Missing field '.$propertyPath);
            $this->assertSchema($field, $value->{$property}, $propertyPath);
        }
    }

    private function schemaProperties(stdClass $schema): array
    {
        $properties = get_object_vars($schema);
        if (isset($properties['$extends'])) {
            $base = $this->contract()->schemas->{$properties['$extends']};
            unset($properties['$extends']);
            $properties = [...$this->schemaProperties($base), ...$properties];
        }

        return $properties;
    }

    private function isType(string $type, mixed $value): bool
    {
        return match ($type) {
            'array' => is_array($value),
            'boolean' => is_bool($value),
            'integer' => is_int($value),
            'null' => $value === null,
            'number' => is_int($value) || is_float($value),
            'object' => $value instanceof stdClass,
            'string' => is_string($value),
            default => false,
        };
    }
}
