<?php

namespace Tests\Feature\EnumModernization;

use App\Enums\Applications\ApplicationStatus;
use App\Enums\Interviews\InterviewFormat;
use App\Enums\Interviews\InterviewStatus;
use App\Enums\JobOffers\OfferStatus;
use App\Models\Applications\Application;
use App\Models\Interviews\RecruitmentInterview;
use App\Models\JobOffers\RecruitmentOffer;
use App\Models\Jobs\JobListing;
use App\Models\Notifications\RecruitmentActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class HiringEnumTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_pending_application_is_cast_and_keeps_its_api_value(): void
    {
        $application = Application::factory()->create(['status' => 'pending'])->fresh();

        $this->assertSame(ApplicationStatus::Pending, $application->status);
        $this->assertSame('pending', $application->toArray()['status']);
        $this->assertNull($application->public_status);
    }

    public function test_existing_interview_status_and_format_are_cast_without_changing_storage(): void
    {
        $interview = RecruitmentInterview::factory()->create(['status' => 'invited', 'format' => 'remote'])->fresh();

        $this->assertSame(InterviewStatus::Invited, $interview->status);
        $this->assertSame(InterviewFormat::Remote, $interview->format);
        $this->assertDatabaseHas(RecruitmentInterview::class, ['id' => $interview->id, 'status' => 'invited', 'format' => 'remote']);
    }

    public function test_expired_sent_offer_is_presented_as_expired_without_rewriting_history(): void
    {
        $offer = RecruitmentOffer::factory()->create(['status' => 'sent', 'expires_on' => now()->subDay()->toDateString()])->fresh();

        $this->assertSame(OfferStatus::Sent, $offer->status);
        $this->assertSame(OfferStatus::Expired, $offer->displayStatus());
        $this->assertDatabaseHas(RecruitmentOffer::class, ['id' => $offer->id, 'status' => 'sent']);
    }

    public function test_terminal_interview_status_can_be_repeated_but_not_reopened(): void
    {
        $owner = $this->employer();
        $candidate = $this->seeker();
        $job = JobListing::factory()->for($owner->company)->create();
        $application = Application::factory()->for($job, 'job')->for($candidate)->create();
        $interview = RecruitmentInterview::factory()->for($application)->create(['status' => 'cancelled']);
        $url = '/api/v1/employer/interviews/'.$interview->id;

        Sanctum::actingAs($owner);
        $this->patchJson($url, ['status' => 'completed'])->assertConflict();
        $this->patchJson($url, ['status' => 'cancelled'])->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->patchJson($url, [
            'status' => 'invited', 'format' => 'phone',
            'starts_at' => now()->addDay()->toIso8601String(), 'ends_at' => now()->addDay()->addHour()->toIso8601String(),
        ])->assertConflict();
        $this->assertDatabaseMissing(RecruitmentActivity::class, ['subject_type' => 'interview', 'subject_id' => $interview->id]);
    }

    public function test_task_status_is_validated_and_remains_a_scalar_in_write_and_filtering_paths(): void
    {
        Sanctum::actingAs($this->employer());
        $url = '/api/v1/employer/tasks';

        $this->postJson($url, ['title' => 'Invalid', 'status' => 'cancelled'])->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->postJson($url, ['title' => 'Follow up'])->assertCreated()->assertJsonPath('data.status', 'open');
        $this->postJson($url, ['title' => 'Archive notes', 'status' => 'done', 'priority' => 'high'])
            ->assertCreated()->assertJsonPath('data.priority', 'high');
        $this->getJson($url.'?status=done')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.status', 'done');
        $this->getJson($url.'?status=cancelled')->assertUnprocessable()->assertJsonValidationErrors('status');
    }
}
