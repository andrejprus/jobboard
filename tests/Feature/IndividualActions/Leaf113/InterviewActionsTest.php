<?php

namespace Tests\Feature\IndividualActions\Leaf113;

use App\Models\Applications\Application;
use App\Models\Jobs\JobListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class InterviewActionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_interview_mutations_keep_one_event_per_effective_change(): void
    {
        $owner = $this->employer();
        $candidate = $this->seeker();
        $job = JobListing::factory()->for($owner->company)->create();
        $application = Application::factory()->for($job, 'job')->for($candidate)->create();
        $base = '/api/v1/employer/interviews';
        $schedule = [
            'starts_at' => now()->addDay()->toIso8601String(),
            'ends_at' => now()->addDay()->addHour()->toIso8601String(),
            'format' => 'remote',
            'location' => 'https://meeting.example/interview',
        ];

        Sanctum::actingAs($owner);
        $id = $this->postJson($base, ['application_id' => $application->id, ...$schedule])->assertCreated()->json('data.id');
        $this->postJson($base, ['application_id' => $application->id, ...$schedule])
            ->assertUnprocessable()->assertJsonValidationErrors('starts_at');
        $this->patchJson("$base/$id", ['status' => 'completed'])->assertConflict();

        $updated = [
            ...$schedule,
            'starts_at' => now()->addDays(2)->toIso8601String(),
            'ends_at' => now()->addDays(2)->addHour()->toIso8601String(),
        ];
        $this->patchJson("$base/$id", $updated)->assertOk()->assertJsonPath('data.status', 'invited');
        $this->patchJson("$base/$id", $updated)->assertOk()->assertJsonPath('data.status', 'invited');

        Sanctum::actingAs($candidate);
        $candidateUrl = "/api/v1/candidate/interviews/$id";
        $this->patchJson($candidateUrl, ['status' => 'accepted'])->assertOk();
        $this->patchJson($candidateUrl, ['status' => 'accepted'])->assertOk();

        Sanctum::actingAs($this->employer());
        $this->patchJson("$base/$id", ['status' => 'cancelled'])->assertNotFound();

        Sanctum::actingAs($owner);
        $this->patchJson("$base/$id", ['status' => 'cancelled'])->assertOk();
        $this->patchJson("$base/$id", ['status' => 'cancelled'])->assertOk();

        $events = DB::table('recruitment_activities')->where('subject_type', 'interview')->where('subject_id', $id)
            ->orderBy('id')->pluck('action')->all();
        $this->assertSame(['interview.scheduled', 'interview.rescheduled', 'interview.responded', 'interview.cancelled'], $events);
    }
}
