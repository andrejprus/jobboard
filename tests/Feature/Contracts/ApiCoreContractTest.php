<?php

namespace Tests\Feature\Contracts;

use App\Http\Middleware\Identity\EnsureAccountIsActive;
use App\Models\Applications\Application;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
            if (in_array($audience, ['countries', 'regions', 'cities', 'locations'], true)) {
                $this->assertIsString($name, $route->uri());
                $this->assertStringStartsWith('geography.', $name);
                $this->assertContains('api', $middleware, $name);
                $this->assertNotContains('auth:sanctum', $middleware, $name);
                $this->assertNotContains(EnsureAccountIsActive::class, $middleware, $name);
                $this->assertSame([], $roles, $name);
                $this->assertSame(['GET', 'HEAD'], $route->methods(), $name);

                continue;
            }
            $inventory[] = $audience;

            $this->assertContains($audience, ['account', 'public', 'candidate', 'employer', 'admin'], $route->uri());
            $this->assertIsString($name, $route->uri());
            $this->assertStringStartsWith($audience === 'account' ? 'account.' : "audience.{$audience}.", $name);
            $this->assertContains('api', $middleware, $name);

            if ($audience === 'public' || in_array($name, self::PUBLIC_ACCOUNT_OPERATIONS, true)) {
                $this->assertNotContains('auth:sanctum', $middleware, $name);
                $this->assertNotContains(EnsureAccountIsActive::class, $middleware, $name);
            } else {
                $this->assertContains('auth:sanctum', $middleware, $name);
                $this->assertContains(EnsureAccountIsActive::class, $middleware, $name);
            }

            $this->assertSame(in_array($audience, ['public', 'account'], true) ? [] : ["role:{$audience}"], $roles, $name);
            if ($audience === 'public') {
                $this->assertSame(['GET', 'HEAD'], $route->methods(), $name);
            }
        }

        $this->assertCount(5, array_unique($inventory));
        foreach (self::PUBLIC_ACCOUNT_OPERATIONS as $name) {
            $this->assertSame(['POST'], Route::getRoutes()->getByName($name)?->methods(), $name);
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
        $this->assertDatabaseMissing('recruitment_cases', ['application_id' => $application->id]);
        $this->contractRequest('audience.employer.applications.move', $params, ['stage_key' => 'review'])
            ->assertJsonPath('data.stage_key', 'review')->assertJsonPath('data.status', 'reviewed');
        $this->contractRequest('audience.employer.applications.move', $params, ['stage_key' => 'review']);
        $this->assertSame(1, DB::table('recruitment_stage_transitions')->where('application_id', $application->id)->count());

        $this->postJson($move, ['stage_key' => 'interview'])->assertMethodNotAllowed();
        $this->postJson(route('audience.employer.applications.notes.store', $params, false), ['body' => 'Internal fixture note.'])->assertCreated();
        $this->contractRequest('audience.employer.applications.show', $params)->assertJsonPath('data.notes.0.body', 'Internal fixture note.');

        Sanctum::actingAs($this->seeker());
        $this->patchJson($withdraw)->assertNotFound();
        Sanctum::actingAs($candidate);
        $this->contractRequest('audience.candidate.applications.index')
            ->assertJsonPath('data.0.history.0.status', 'sent')
            ->assertJsonPath('data.0.history.1.status', 'reviewed')
            ->assertJsonMissingPath('data.0.notes')
            ->assertJsonMissingPath('data.0.history.1.actor_id');
        $this->contractRequest('audience.candidate.applications.withdraw', ['id' => $application->id])
            ->assertJsonPath('data.status', 'withdrawn')->assertJsonPath('data.can_withdraw', false);
        $this->contractRequest('audience.candidate.applications.withdraw', ['id' => $application->id])
            ->assertJsonCount(3, 'data.history');

        Sanctum::actingAs($owner);
        $this->patchJson($move, ['stage_key' => 'interview'])->assertConflict();
        $this->assertDatabaseHas('recruitment_cases', ['application_id' => $application->id, 'stage_key' => 'review']);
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
        return $this->coreContract ??= json_decode(file_get_contents(base_path('docs/api-contracts/core.json')), flags: JSON_THROW_ON_ERROR);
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
