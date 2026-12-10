<?php

namespace Tests\Feature\Jobs;

use App\Models\Applications\Application;
use App\Models\Jobs\JobListing;
use App\Models\Skills\Skill;
use App\Models\Users\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class JobCardTest extends TestCase
{
    use RefreshDatabase;

    private const STATES = '/api/v1/candidate/jobs/card-states';

    public function test_card_facts_are_shared_across_public_collections_and_hide_unpublished_salary(): void
    {
        $job = JobListing::factory()->create(['title' => 'Card showcase', 'published_at' => now()->subDay()]);
        $job->company->forceFill(['verified_at' => now()])->save();
        $job->skills()->attach(Skill::factory()->create(['name' => 'Test skill']));
        $form = $job->jobFormDetails()->create(['data' => [
            'work_format' => 'hybrid', 'career_level' => 'senior', 'summary' => 'Short public summary',
            'contact' => ['visibility' => 'private', 'email' => 'private@example.test'],
            'salary' => ['visible' => true, 'min' => '2500.01', 'max' => '3000', 'currency' => 'EUR', 'period' => 'monthly', 'basis' => 'gross'],
        ]]);
        $slug = $job->company->slug;
        foreach ([
            '/api/v1/public/jobs?q=Card%20showcase' => 'data.0',
            '/api/v1/public/home' => 'data.latest_jobs.0',
            '/api/v1/public/companies/'.$slug => 'data.jobs.0',
        ] as $url => $path) {
            $this->getJson($url)->assertOk()
                ->assertJsonPath($path.'.company.verified', true)
                ->assertJsonPath($path.'.card.work_format', 'hybrid')
                ->assertJsonPath($path.'.card.experience.label', 'Senior')
                ->assertJsonPath($path.'.card.summary', 'Short public summary')
                ->assertJsonPath($path.'.card.is_new', true)
                ->assertJsonPath($path.'.card.salary.min', '2500.01')
                ->assertJsonPath($path.'.card.salary.period', 'monthly')
                ->assertJsonPath($path.'.card.salary.basis', 'gross')
                ->assertJsonPath($path.'.card.primary_skills.0.name', 'Test skill')
                ->assertJsonMissingPath($path.'.card.contact')
                ->assertJsonMissingPath($path.'.application');
        }

        $form->update(['data' => ['salary' => ['visible' => false, 'currency' => 'EUR', 'min' => '9400']]]);
        $this->getJson('/api/v1/public/jobs?q=Card%20showcase')->assertOk()
            ->assertJsonPath('data.0.card.salary', null)->assertJsonPath('data.0.salary_range', null);
    }

    public function test_card_states_are_bounded_and_only_expose_the_own_application_and_favorite(): void
    {
        $owner = User::factory()->seeker()->create();
        $other = User::factory()->seeker()->create();
        [$applied, $foreign, $hidden] = JobListing::factory()->count(3)->create()->all();
        $hidden->forceFill(['moderation_status' => 'hidden'])->save();
        $application = Application::factory()->for($owner)->for($applied, 'job')->create(['status' => 'interview']);
        Application::factory()->for($other)->for($foreign, 'job')->create(['status' => 'rejected']);
        DB::table('candidate_favorites')->insert(['job_id' => $applied->id, 'user_id' => $owner->id, 'created_at' => now()]);
        $query = self::STATES.'?'.http_build_query(['job_ids' => [$applied->id, $foreign->id, $hidden->id]]);

        $this->getJson($query)->assertUnauthorized();
        $this->actingAs(User::factory()->employer()->create())->getJson($query)->assertForbidden();
        $this->actingAs($owner)->getJson($query)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0', ['id' => $applied->id, 'is_favorite' => true, 'application' => ['id' => $application->id, 'status' => 'interview']])
            ->assertJsonPath('data.1', ['id' => $foreign->id, 'is_favorite' => false, 'application' => null]);
        $this->getJson(self::STATES.'?'.http_build_query(['job_ids' => range(1, 21)]))
            ->assertUnprocessable()->assertJsonValidationErrors('job_ids');
    }
}
