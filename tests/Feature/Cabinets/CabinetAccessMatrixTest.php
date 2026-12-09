<?php

namespace Tests\Feature\Cabinets;

use App\Http\Middleware\Identity\EnsureAccountIsActive;
use App\Models\Jobs\JobListing;
use App\Models\Notifications\ResumeAlert;
use App\Models\Users\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The access matrix of docs/cabinets/overview.md, asserted against real routes of every group.
 * The audience route files are empty skeletons, so probe routes with the very same middleware stack stand in for them.
 */
class CabinetAccessMatrixTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $stack = ['api', 'auth:sanctum', EnsureAccountIsActive::class];
        $ok = fn () => response()->json(['ok' => true]);

        Route::middleware([...$stack, 'role:candidate'])->get('/api/_probe/candidate', $ok);
        Route::middleware([...$stack, 'role:employer'])->get('/api/_probe/employer', $ok);
        Route::middleware([...$stack, 'role:admin'])->get('/api/_probe/admin', $ok);
        Route::middleware([...$stack, 'role:admin', 'can:admin.users'])->get('/api/_probe/admin/users', $ok);
        Route::middleware([...$stack, 'role:admin', 'can:admin.pii'])->get('/api/_probe/admin/pii', $ok);
        Route::middleware([...$stack, 'can:messages.own'])->get('/api/_probe/messages', $ok);
    }

    /**
     * @param  array<string, int>  $expected  status per actor: guest, candidate, employer, admin
     */
    private function assertMatrix(string $method, string $uri, array $expected, array $payload = []): void
    {
        $actors = [
            'guest' => null,
            'candidate' => $this->seeker(),
            'employer' => $this->employer(),
            'admin' => $this->admin(),
        ];

        foreach ($actors as $name => $user) {
            $this->app['auth']->forgetGuards();
            if ($user) {
                Sanctum::actingAs($user);
            }

            $this->json($method, $uri, $payload)->assertStatus($expected[$name]);
        }
    }

    public function test_public_routes_are_open_to_everybody(): void
    {
        foreach (['/api/jobs', '/api/companies', '/api/categories', '/api/job-types'] as $uri) {
            $this->assertMatrix('GET', $uri, ['guest' => 200, 'candidate' => 200, 'employer' => 200, 'admin' => 200]);
        }
    }

    public function test_shared_authenticated_routes_are_open_to_every_signed_in_cabinet(): void
    {
        foreach (['/api/user', '/api/conversations', '/api/skills'] as $uri) {
            $this->assertMatrix('GET', $uri, ['guest' => 401, 'candidate' => 200, 'employer' => 200, 'admin' => 200]);
        }
    }

    public function test_employer_routes_reject_candidates_and_admins_with_the_legacy_message(): void
    {
        $owner = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create();
        $alert = ResumeAlert::factory()->for($owner)->create();
        $routes = [
            ['GET', '/api/employer/applications'], ['GET', '/api/candidates'], ['GET', "/api/jobs/{$job->id}/matches"],
            ['GET', '/api/alerts'], ['POST', '/api/alerts'], ['DELETE', "/api/alerts/{$alert->id}"],
            ['POST', '/api/companies'], ['PUT', "/api/companies/{$owner->company->id}"],
            ['POST', '/api/jobs'], ['PUT', "/api/jobs/{$job->id}"], ['DELETE', "/api/jobs/{$job->id}"],
            ['POST', '/api/conversations'],
        ];

        foreach ([$this->seeker(), $this->admin(), $this->admin('moderator'), User::factory()->admin()->create(['role' => 'seeker'])] as $denied) {
            Sanctum::actingAs($denied);
            foreach ($routes as [$method, $uri]) {
                $this->json($method, $uri)
                    ->assertForbidden()
                    ->assertExactJson(['message' => 'This action is only available to employers.']);
            }
        }

        $this->assertModelExists($job);
        $this->assertModelExists($alert);
    }

    public function test_candidate_routes_reject_employers_and_admins_with_the_legacy_message(): void
    {
        $job = JobListing::factory()->create();
        $routes = [['POST', "/api/jobs/{$job->id}/apply"], ['GET', '/api/seeker/applications']];

        foreach ([$this->employer(), $this->admin(), User::factory()->admin()->create(['role' => 'seeker'])] as $denied) {
            Sanctum::actingAs($denied);
            foreach ($routes as [$method, $uri]) {
                $this->json($method, $uri)
                    ->assertForbidden()
                    ->assertExactJson(['message' => 'This action is only available to seekers.']);
            }
        }

        $this->assertDatabaseCount('applications', 0);
    }

    public function test_the_cabinet_probe_routes_admit_exactly_their_own_cabinet(): void
    {
        $this->assertMatrix('GET', '/api/_probe/candidate', ['guest' => 401, 'candidate' => 200, 'employer' => 403, 'admin' => 403]);
        $this->assertMatrix('GET', '/api/_probe/employer', ['guest' => 401, 'candidate' => 403, 'employer' => 200, 'admin' => 403]);
        $this->assertMatrix('GET', '/api/_probe/admin', ['guest' => 401, 'candidate' => 403, 'employer' => 403, 'admin' => 200]);
        $this->assertMatrix('GET', '/api/_probe/messages', ['guest' => 401, 'candidate' => 200, 'employer' => 200, 'admin' => 403]);

        Sanctum::actingAs($this->seeker());
        $this->getJson('/api/_probe/admin')->assertForbidden()->assertExactJson(['message' => 'This action is only available to administrators.']);
        $this->getJson('/api/_probe/candidate')->assertOk();
        Sanctum::actingAs($this->employer());
        $this->getJson('/api/_probe/candidate')->assertForbidden()->assertExactJson(['message' => 'This action is only available to candidates.']);
    }

    public function test_admin_abilities_follow_the_admin_level(): void
    {
        $this->assertMatrix('GET', '/api/_probe/admin/users', ['guest' => 401, 'candidate' => 403, 'employer' => 403, 'admin' => 200]);

        $expected = ['owner' => [200, 200], 'moderator' => [200, 403], 'technical' => [403, 403], 'analyst' => [403, 403]];
        foreach ($expected as $level => [$users, $pii]) {
            Sanctum::actingAs($this->admin($level));
            $this->getJson('/api/_probe/admin/users')->assertStatus($users);
            $this->getJson('/api/_probe/admin/pii')->assertStatus($pii);
        }

        // An admin without a level holds no ability at all.
        Sanctum::actingAs(User::factory()->admin()->create(['admin_level' => null]));
        $this->getJson('/api/_probe/admin')->assertOk();
        $this->getJson('/api/_probe/admin/users')->assertForbidden();
    }

    public function test_the_audience_route_groups_are_mounted_with_their_cabinet_middleware(): void
    {
        $routes = file_get_contents(base_path('routes/api.php'));

        foreach (['candidate', 'employer', 'admin'] as $audience) {
            $this->assertFileExists(base_path("routes/api/v1/audience/{$audience}.php"));
            $this->assertMatchesRegularExpression(
                "~Route::prefix\\('v1/{$audience}'\\)->middleware\\('role:{$audience}'\\)->name\\('audience\\.{$audience}\\.'\\)->group\\(base_path\\('routes/api/v1/audience/{$audience}\\.php'\\)\\);~",
                $routes,
            );
        }

        $this->assertFileExists(base_path('routes/api/v1/audience/public.php'));
        $this->assertStringContainsString("Route::prefix('v1/public')->name('audience.public.')->group(base_path('routes/api/v1/audience/public.php'));", $routes);
        $this->assertStringContainsString("Route::middleware(['auth:sanctum', EnsureAccountIsActive::class])->group(", $routes);
    }
}
