<?php

namespace Tests\Feature\Database;

use App\Models\Applications\Application;
use App\Models\Users\User;
use Database\Seeders\HiringScenarioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class HiringScenarioSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_local_sample_can_be_opened_in_the_two_hiring_workspaces(): void
    {
        Storage::fake('local');
        Mail::fake();
        $this->seed(HiringScenarioSeeder::class);

        $application = Application::query()->sole();
        Storage::disk('local')->assertExists($application->resumeVersion->path);
        Mail::assertNothingSent();

        Sanctum::actingAs($application->user);
        $this->getJson('/api/v1/candidate/applications')->assertOk()->assertJsonPath('data.0.id', $application->id);
        $this->getJson('/api/v1/candidate/interviews')->assertOk()->assertJsonCount(1, 'data');

        Sanctum::actingAs($application->job->company->user);
        $this->getJson("/api/v1/employer/applications/{$application->id}/offers")
            ->assertOk()->assertJsonPath('data.0.status', 'draft');
        $this->getJson('/api/v1/employer/messages')->assertOk()->assertJsonCount(1);
    }

    public function test_the_sample_disables_itself_outside_local_or_testing(): void
    {
        $this->app['env'] = 'production';
        $this->artisan('db:seed', ['--class' => HiringScenarioSeeder::class, '--force' => true])->assertSuccessful();

        $this->assertSame(0, User::count());
        $this->assertSame(0, Application::count());
    }
}
