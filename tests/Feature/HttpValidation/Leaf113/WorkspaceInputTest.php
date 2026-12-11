<?php

namespace Tests\Feature\HttpValidation\Leaf113;

use App\Actions\Interviews\ScheduleInterview;
use App\Data\Interviews\InterviewSchedule;
use App\Enums\Interviews\InterviewFormat;
use App\Models\Applications\Application;
use App\Models\Interviews\RecruitmentInterview;
use App\Models\Jobs\JobListing;
use App\Models\Messaging\Conversation;
use App\Services\Recruitment\RecruitmentScope;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class WorkspaceInputTest extends TestCase
{
    use RefreshDatabase;

    public function test_candidate_lists_reject_invalid_pages_and_use_the_validated_page(): void
    {
        $candidate = $this->seeker();
        Sanctum::actingAs($candidate);

        foreach (['applications', 'interviews'] as $list) {
            $this->getJson('/api/v1/candidate/'.$list.'?page[]=2')->assertUnprocessable()
                ->assertJsonValidationErrors('page');
            $this->getJson('/api/v1/candidate/'.$list.'?page=1000001')->assertUnprocessable()
                ->assertJsonValidationErrors('page');
            $this->getJson('/api/v1/candidate/'.$list.'?page=2')->assertOk()->assertJsonPath('meta.current_page', 2);
        }
    }

    public function test_employer_lists_reject_a_malformed_page_and_preserve_explicit_company_access(): void
    {
        $owner = $this->employer();
        $other = $this->employer();
        Sanctum::actingAs($owner);

        foreach (['applications', 'pipeline', 'interviews', 'team', 'tasks', 'talent-pool'] as $list) {
            $this->getJson('/api/v1/employer/'.$list.'?include=applications')->assertUnprocessable()
                ->assertJsonValidationErrors('include');
            $this->getJson('/api/v1/employer/'.$list.'?page=-1')->assertUnprocessable()
                ->assertJsonValidationErrors('page');
        }

        $this->getJson('/api/v1/employer/team?company_id='.$owner->company->id.'&page=3')
            ->assertOk()->assertJsonPath('meta.current_page', 3);
        $this->getJson('/api/v1/employer/team?company_id='.$other->company->id)->assertForbidden();
        $this->getJson('/api/v1/employer/team?company_id[]=1')->assertUnprocessable()
            ->assertJsonValidationErrors('company_id');
    }

    public function test_foreign_company_is_rejected_before_chat_validates_referenced_records(): void
    {
        $other = $this->employer();
        Sanctum::actingAs($this->employer());

        foreach ([$this->seeker()->id, 999999] as $candidate) {
            $this->postJson('/api/v1/employer/messages', [
                'company_id' => $other->company->id,
                'seeker_id' => $candidate,
                'message' => 'Hello',
            ])->assertForbidden();
        }
    }

    public function test_attachment_links_use_the_validated_explicit_employer_company(): void
    {
        Storage::fake('local');
        $owner = $this->employer();
        $thread = Conversation::factory()->create([
            'employer_id' => $owner->id,
            'company_id' => $owner->company->id,
            'company_bound' => true,
        ]);
        $inbox = '/api/v1/employer/messages';
        $url = $inbox.'/'.$thread->id;
        $query = '?company_id=%2B'.$owner->company->id;
        Sanctum::actingAs($owner);

        $message = $this->post($url.$query, ['attachments' => [UploadedFile::fake()->image('Diagram.png', 10, 10)]], [
            'Accept' => 'application/json',
        ])->assertCreated();
        $download = $url.'/attachments/'.$message->json('attachments.0.id');
        $explicit = $download.'?company_id='.$owner->company->id;
        $message->assertJsonPath('attachments.0.download_url', $explicit);
        $this->getJson($url.'/history'.$query)->assertOk()->assertJsonPath('data.0.attachments.0.download_url', $explicit);
        $this->getJson($inbox.$query)->assertOk()->assertJsonPath('0.messages.0.attachments.0.download_url', $explicit);
        $this->getJson($url)->assertOk()->assertJsonPath('0.attachments.0.download_url', $download);

        Sanctum::actingAs($thread->seeker);
        $this->getJson('/api/v1/candidate/messages/'.$thread->id.'/history'.$query)->assertOk()->assertJsonPath(
            'data.0.attachments.0.download_url', str_replace('/employer/', '/candidate/', $download),
        );
    }

    public function test_interview_period_is_rechecked_when_a_schedule_reaches_the_action(): void
    {
        $owner = $this->employer();
        $application = Application::factory()->for(JobListing::factory()->for($owner->company), 'job')->create();
        $start = CarbonImmutable::now()->addDay();
        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/employer/interviews', [
            'application_id' => $application->id,
            'starts_at' => $start->toIso8601String(),
            'ends_at' => $start->setTimezone('+02:00')->toIso8601String(),
            'format' => 'remote',
        ], ['Accept-Language' => 'ru'])->assertUnprocessable()
            ->assertJsonValidationErrors('ends_at')
            ->assertJsonPath('errors.ends_at.0', 'Собеседование должно заканчиваться позже начала.');

        try {
            app(ScheduleInterview::class)->handle(
                new RecruitmentScope($owner->company, $owner),
                $application->id,
                new InterviewSchedule($start, $start->subHour(), InterviewFormat::Remote),
            );
            $this->fail('The scheduling action accepted a reversed period.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('ends_at', $error->errors());
        }
        $this->assertDatabaseEmpty(RecruitmentInterview::class);
    }

    public function test_offer_listing_validates_pages_in_both_audiences(): void
    {
        $owner = $this->employer();
        $record = Application::factory()->for(JobListing::factory()->for($owner->company), 'job')->create();
        $path = '/applications/'.$record->id.'/offers';

        foreach (['candidate' => $record->user, 'employer' => $owner] as $audience => $actor) {
            Sanctum::actingAs($actor);
            $this->getJson('/api/v1/'.$audience.$path.'?page=false')->assertUnprocessable()
                ->assertJsonValidationErrors('page');
            $this->getJson('/api/v1/'.$audience.$path.'?page=2')->assertOk()->assertJsonPath('meta.current_page', 2);
        }
    }
}
