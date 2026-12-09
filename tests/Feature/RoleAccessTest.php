<?php

namespace Tests\Feature;

use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Notifications\ResumeAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return list<array{0: string, 1: string}>
     */
    private function employerRoutes(JobListing $job, Company $company, ResumeAlert $alert): array
    {
        return [
            ['GET', '/api/candidates'],
            ['GET', "/api/jobs/{$job->id}/matches"],
            ['GET', '/api/alerts'],
            ['POST', '/api/alerts'],
            ['DELETE', "/api/alerts/{$alert->id}"],
            ['GET', '/api/employer/applications'],
            ['POST', '/api/companies'],
            ['PUT', "/api/companies/{$company->id}"],
            ['POST', '/api/jobs'],
            ['PUT', "/api/jobs/{$job->id}"],
            ['DELETE', "/api/jobs/{$job->id}"],
            ['POST', '/api/conversations'],
        ];
    }

    public function test_regression_employer_routes_reject_seekers_and_guests(): void
    {
        $owner = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create();
        $alert = ResumeAlert::factory()->for($owner)->create();
        $routes = $this->employerRoutes($job, $owner->company, $alert);

        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri)->assertUnauthorized();
        }

        Sanctum::actingAs($this->seeker());
        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri)
                ->assertForbidden()
                ->assertExactJson(['message' => 'This action is only available to employers.']);
        }

        $this->assertModelExists($job);
        $this->assertModelExists($alert);
    }

    public function test_seeker_routes_reject_employers_and_guests(): void
    {
        $job = JobListing::factory()->create();
        $routes = [['POST', "/api/jobs/{$job->id}/apply"], ['GET', '/api/seeker/applications']];

        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri)->assertUnauthorized();
        }

        Sanctum::actingAs($this->employer());
        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri)
                ->assertForbidden()
                ->assertExactJson(['message' => 'This action is only available to seekers.']);
        }
    }

    public function test_shared_authenticated_routes_are_open_to_both_roles(): void
    {
        foreach ([$this->seeker(), $this->employer()] as $user) {
            Sanctum::actingAs($user);
            $this->getJson('/api/user')->assertOk()->assertJsonPath('id', $user->id);
            $this->getJson('/api/conversations')->assertOk();
            $this->getJson('/api/skills')->assertOk();
            $this->postJson('/api/profile/skills', ['skills' => []])->assertOk();
        }
    }
}
