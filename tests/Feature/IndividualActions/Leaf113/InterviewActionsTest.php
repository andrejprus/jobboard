<?php

namespace Tests\Feature\IndividualActions\Leaf113;

use App\Enums\CompanyTeams\TeamMemberRole;
use App\Models\Applications\Application;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Interviews\RecruitmentInterview;
use App\Models\Jobs\JobListing;
use App\Models\Notifications\CabinetNotification;
use App\Models\Notifications\RecruitmentActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class InterviewActionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_employer_interview_pages_keep_upcoming_dates_first_and_break_ties_by_id(): void
    {
        $this->travelTo(now()->startOfHour());
        $owner = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create();
        $application = Application::factory()->for($job, 'job')->create();
        $past = RecruitmentInterview::factory()->for($application)->create(['starts_at' => now()->subDay()]);
        $sameTime = RecruitmentInterview::factory()->for($application)->count(31)->create(['starts_at' => now()]);

        Sanctum::actingAs($owner);
        $path = '/api/v1/employer/interviews';
        $firstPage = $this->getJson($path)->assertOk()->json('data');
        $secondPage = $this->getJson($path.'?page=2')->assertOk()->json('data');

        self::assertSame($sameTime->take(30)->modelKeys(), array_column($firstPage, 'id'));
        self::assertSame([$sameTime->last()->id, $past->id], array_column($secondPage, 'id'));
    }

    public function test_calendar_uses_the_viewers_local_day_independently_of_list_pagination(): void
    {
        $this->travelTo(now()->setDate(2027, 1, 1));
        $owner = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create();
        $application = Application::factory()->for($job, 'job')->for($this->seeker())->create();
        Sanctum::actingAs($owner);
        $base = '/api/v1/employer/interviews';
        $id = $this->postJson($base, ['application_id' => $application->id, 'title' => 'Evening call', 'interview_type' => 'phone',
            'starts_at' => '2027-01-31T23:30:00Z', 'ends_at' => '2027-02-01T00:30:00Z', 'timezone' => 'America/New_York'])->assertCreated()->json('data.id');

        $this->getJson($base.'/calendar?month=2027-02&view_timezone=Europe%2FVilnius')->assertOk()
            ->assertJsonPath('data.0', ['date' => '2027-02-01', 'count' => 1]);
        $this->getJson($base.'/calendar?month=2027-02&view_timezone=UTC')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($base.'?from=2027-02-01&to=2027-02-01&view_timezone=Europe%2FVilnius')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($base.'/calendar?month=2027-13')->assertUnprocessable()->assertJsonValidationErrors('month');

        Sanctum::actingAs($this->employer());
        $this->getJson($base.'/calendar?month=2027-02&view_timezone=Europe%2FVilnius&application_id='.$application->id)
            ->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($base.'/'.$id.'/history')->assertNotFound();
    }

    public function test_interview_form_checks_participants_and_formats_and_records_history(): void
    {
        $owner = $this->employer();
        $interviewer = $this->employerWithoutCompany();
        $candidate = $this->seeker();
        $job = JobListing::factory()->for($owner->company)->create();
        $member = CompanyMember::factory()->for($owner->company)->for($interviewer)->create(['role' => TeamMemberRole::Interviewer]);
        $member->jobs()->attach($job);
        $first = Application::factory()->for($job, 'job')->for($candidate)->create();
        $second = Application::factory()->for($job, 'job')->for($this->seeker())->create();
        $base = '/api/v1/employer/interviews';
        $start = now()->addDays(3)->setTimezone('Europe/Vilnius');
        $input = ['application_id' => $first->id, 'title' => 'Technical interview', 'interview_type' => 'online',
            'starts_at' => $start->toIso8601String(), 'ends_at' => $start->copy()->addHour()->toIso8601String(),
            'timezone' => 'Europe/Vilnius', 'meeting_url' => 'http://meeting.example/interview', 'interviewers' => [$interviewer->id],
            'description' => str_repeat('a', 5000), 'candidate_message' => 'Please bring an example project.'];

        Sanctum::actingAs($owner);
        foreach (['timezone' => 'Europe/Unknown', 'title' => '', 'meeting_url' => 'javascript:alert(1)',
            'starts_at' => $start->format('Y-m-d H:i:s'), 'ends_at' => $start->toIso8601String()] as $field => $value) {
            $this->postJson($base, [$field => $value] + $input)->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->postJson($base, ['interview_type' => 'onsite', 'meeting_url' => null] + $input)
            ->assertUnprocessable()->assertJsonValidationErrors('location');
        $this->postJson($base, ['interviewers' => [$this->employer()->id]] + $input)
            ->assertUnprocessable()->assertJsonValidationErrors('interviewers');
        $id = $this->postJson($base, $input)->assertCreated()->assertJsonPath('data.interview_type', 'online')
            ->assertJsonPath('data.title', $input['title'])->assertJsonPath('data.timezone', 'Europe/Vilnius')
            ->assertJsonPath('data.starts_at', $start->copy()->utc()->toIso8601String())->json('data.id');

        $this->postJson($base, ['application_id' => $second->id, 'organizer_id' => $interviewer->id] + $input)
            ->assertUnprocessable()->assertJsonValidationErrors('starts_at');
        $this->assertDatabaseHas(CabinetNotification::class, ['user_id' => $candidate->id, 'message' => $input['candidate_message']]);

        Sanctum::actingAs($candidate);
        $this->getJson('/api/v1/candidate/interviews')->assertOk()->assertJsonPath('data.0.meeting_url', $input['meeting_url'])
            ->assertJsonPath('data.0.candidate_message', $input['candidate_message'])->assertJsonMissingPath('data.0.interviewers');
        $this->patchJson('/api/v1/candidate/interviews/'.$id, ['status' => 'accepted'])->assertOk();
        $this->getJson($base.'/'.$id.'/history')->assertForbidden();

        Sanctum::actingAs($owner);
        unset($input['application_id']);
        $this->patchJson($base.'/'.$id, ['starts_at' => $start->copy()->addDay()->toIso8601String(),
            'ends_at' => $start->copy()->addDay()->addHour()->toIso8601String()] + $input)
            ->assertOk()->assertJsonPath('data.status', 'invited');
        $this->patchJson($base.'/'.$id, ['status' => 'cancelled'])->assertOk();
        $this->getJson($base.'/'.$id.'/history')->assertOk()->assertJsonPath('data.0.action', 'interview.cancelled')
            ->assertJsonPath('data.1.action', 'interview.rescheduled')
            ->assertJsonPath('data.1.previous_starts_at', $start->copy()->utc()->toIso8601String())
            ->assertJsonPath('data.2.status', 'accepted')->assertJsonMissingPath('data.1.candidate_message');
    }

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

        $events = RecruitmentActivity::query()->where('subject_type', 'interview')->where('subject_id', $id)
            ->orderBy('id')->pluck('action')->all();
        $this->assertSame(['interview.scheduled', 'interview.rescheduled', 'interview.responded', 'interview.cancelled'], $events);
    }
}
