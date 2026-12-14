<?php

namespace Tests\Feature\Database;

use App\Models\Applications\Application;
use App\Models\Jobs\JobListing;
use App\Models\TalentPools\RecruitmentTalentEntry;
use App\Models\TalentPools\RecruitmentTalentList;
use App\Models\Users\User;
use Database\Seeders\TalentPoolSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class TalentPoolSeederTest extends TestCase
{
    use RefreshDatabase;

    private const string PATH = '/api/v1/employer/talent-pool';

    public function test_seed_targets_the_development_employer_and_preserves_a_manual_edit(): void
    {
        Mail::fake();
        $other = $this->employer();
        JobListing::factory()->for($other->company)->create();
        $employer = $this->employer(['email' => config('identity.development_sign_in.employer.email')]);
        JobListing::factory()->for($employer->company)->create();

        $this->seed(TalentPoolSeeder::class);

        Sanctum::actingAs($employer);
        $lists = $this->getJson(self::PATH)->assertOk()->assertJsonCount(3, 'data')->json('data');
        $applications = [];
        foreach ($lists as $list) {
            $entries = $this->getJson(self::PATH.'/'.$list['id'])->assertOk()->assertJsonCount(2, 'data')->json('data');
            foreach ($entries as $entry) {
                $applications[] = $entry['application_id'];
                $this->assertSame('submitted_application', $entry['processing_basis']);
                $this->assertNotEmpty($entry['note']);
                $this->assertNotEmpty($entry['tags']);
            }
        }
        $this->assertCount(6, array_unique($applications));
        $this->getJson('/api/v1/employer/applications/'.$applications[0])->assertOk();

        $listPath = self::PATH.'/'.$lists[0]['id'];
        $this->putJson($listPath.'/applications/'.$applications[0], [
            'note' => 'Updated by a recruiter', 'retain_until' => now()->addMonth()->toDateString(),
        ])->assertOk()->assertJsonPath('data.note', 'Updated by a recruiter');

        $this->seed(TalentPoolSeeder::class);

        $this->getJson($listPath)->assertOk()->assertJsonCount(2, 'data')->assertJsonFragment([
            'application_id' => $applications[0], 'note' => 'Updated by a recruiter',
        ]);
        $this->assertDatabaseCount(RecruitmentTalentList::class, 3);
        $this->assertDatabaseCount(RecruitmentTalentEntry::class, 6);
        $this->assertDatabaseCount(Application::class, 6);
        $this->assertSame(6, User::query()->candidates()->whereHas('applications')->count());
        Mail::assertNothingSent();

        Sanctum::actingAs($other);
        $this->getJson(self::PATH)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($listPath)->assertNotFound();
    }

    public function test_production_seeding_is_disabled_even_with_force(): void
    {
        $employer = $this->employer(['email' => config('identity.development_sign_in.employer.email')]);
        JobListing::factory()->for($employer->company)->create();
        $this->app['env'] = 'production';

        $this->artisan('db:seed', ['--class' => TalentPoolSeeder::class, '--force' => true])->assertSuccessful();

        $this->assertDatabaseCount(User::class, 1);
        $this->assertDatabaseCount(RecruitmentTalentList::class, 0);
        $this->assertDatabaseCount(Application::class, 0);
    }
}
