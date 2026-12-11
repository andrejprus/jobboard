<?php

namespace Tests\Feature\Cabinets\Candidate;

use App\Enums\Notifications\CandidateActivityKind;
use App\Models\Applications\Application;
use App\Models\CandidateProfiles\Profile;
use App\Models\JobOffers\RecruitmentOffer;
use App\Models\Jobs\JobListing;
use App\Models\Notifications\CabinetNotification;
use App\Models\Resumes\Resume;
use App\Models\Resumes\ResumeVersion;
use App\Models\SavedSearches\SavedSearch;
use App\Services\Notifications\CandidateActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class CandidateDashboardTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/candidate';

    public function test_dashboard_and_offer_inbox_use_only_the_candidates_visible_records(): void
    {
        $candidate = $this->seeker();
        $other = $this->seeker();
        $employer = $this->employer();
        $company = $employer->company;
        $job = JobListing::factory()->for($company)->create();
        $active = Application::factory()->for($candidate)->for($job, 'job')->create(['status' => 'reviewed']);
        $rejected = Application::factory()->for($candidate)->create(['status' => 'rejected']);
        $otherApplication = Application::factory()->for($other)->for($job, 'job')->create();
        $sent = RecruitmentOffer::factory()->for($active, 'application')->for($company)->create([
            'title' => 'Sent offer', 'status' => 'sent', 'sent_at' => now(), 'terms' => 'Detailed terms',
        ]);
        RecruitmentOffer::factory()->for($rejected, 'application')->create(['title' => 'Draft offer']);
        $foreign = RecruitmentOffer::factory()->for($otherApplication, 'application')->for($company)->create([
            'title' => 'Other account offer', 'status' => 'sent', 'sent_at' => now(),
        ]);
        CabinetNotification::query()->insert([
            ['user_id' => $candidate->id, 'title' => 'Own notice', 'message' => 'Private notice body', 'created_at' => now()],
            ['user_id' => $other->id, 'title' => 'Other account notice', 'message' => 'Other body', 'created_at' => now()],
        ]);
        foreach ([$candidate, $candidate, $other] as $account) {
            CandidateActivity::record($account, CandidateActivityKind::ProfileView, $employer, $company);
            CandidateActivity::record($account, CandidateActivityKind::ResumeView, $employer, $company);
        }
        CandidateActivity::record($candidate, CandidateActivityKind::ResumeDownload, $employer, $company);

        Sanctum::actingAs($candidate);
        $this->getJson(self::API.'/dashboard')->assertOk()
            ->assertJsonPath('data.stats.active_applications', 1)
            ->assertJsonPath('data.stats.open_offers', 1)
            ->assertJsonPath('data.stats.unread_notifications', 1)
            ->assertJsonPath('data.stats.profile_views', 1)
            ->assertJsonPath('data.stats.resume_views', 2)
            ->assertJsonPath('data.stats.resume_downloads', 1)
            ->assertJsonPath('data.resume_guidance.0', 'add_resume')
            ->assertJsonCount(1, 'data.latest_offers')
            ->assertJsonPath('data.latest_offers.0.id', $sent->id)
            ->assertJsonMissingPath('data.latest_offers.0.terms')
            ->assertJsonCount(1, 'data.recent_notifications')
            ->assertJsonPath('data.recent_notifications.0.title', 'Own notice')
            ->assertJsonMissingPath('data.recent_notifications.0.message');
        $this->getJson(self::API.'/offers')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.application_id', $active->id);
        $this->getJson(self::API.'/offers?offer_id='.$foreign->id)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::API.'/offers?offer_id=0')->assertUnprocessable();
        $this->getJson(self::API.'/applications/'.$active->id.'/offers?offer_id='.$sent->id)->assertOk()
            ->assertJsonPath('data.0.terms', 'Detailed terms');
        $this->getJson(self::API.'/applications/'.$active->id.'/offers?offer_id='.$foreign->id)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::API.'/statistics')->assertOk()->assertJsonPath('data.resume_views', 2);

        Sanctum::actingAs($employer);
        $this->getJson(self::API.'/dashboard')->assertForbidden();
        $this->getJson(self::API.'/offers')->assertForbidden();
        $this->getJson(self::API.'/statistics')->assertForbidden();
    }

    public function test_profile_completion_omits_personal_details_and_resume_hints_follow_existing_versions(): void
    {
        $candidate = $this->seeker();
        Profile::query()->create(['user_id' => $candidate->id, 'data' => [
            'country' => 'LT', 'city' => 'Vilnius', 'phone' => '+37060000000', 'headline' => 'Backend engineer',
        ]]);
        $resume = Resume::factory()->for($candidate, 'owner')->create();
        ResumeVersion::factory()->for($resume)->create();
        Sanctum::actingAs($candidate);
        $this->getJson(self::API.'/dashboard')->assertOk()->assertJsonPath('data.completion.percent', 22)
            ->assertJsonPath('data.completion.missing', ['summary', 'profession', 'skills', 'experience', 'education', 'languages', 'preferences'])
            ->assertJsonPath('data.resume_guidance.0', 'choose_default');
    }

    public function test_saved_matches_use_the_publication_date_of_a_draft_published_after_the_search(): void
    {
        $candidate = $this->seeker();
        $saved = SavedSearch::query()->create(['user_id' => $candidate->id, 'title' => 'Platform', 'filters' => ['search' => 'Platform']]);
        SavedSearch::query()->create(['user_id' => $this->seeker()->id, 'title' => 'Other account', 'filters' => ['search' => 'Unrelated']]);
        $published = JobListing::factory()->create(['title' => 'Platform engineer', 'created_at' => now()->subDay(), 'published_at' => now()->addSecond()]);
        JobListing::factory()->create(['title' => 'Platform engineer opening', 'created_at' => now()->subDay(), 'published_at' => now()->subHour()]);
        JobListing::factory()->create(['title' => 'Unrelated analyst', 'published_at' => now()->addSecond()]);
        Sanctum::actingAs($candidate);

        $this->getJson(self::API.'/dashboard')->assertOk()->assertJsonPath('data.stats.saved_matches', 1)
            ->assertJsonPath('data.saved_matches.0.id', $published->id)
            ->assertJsonCount(1, 'data.saved_searches')
            ->assertJsonPath('data.saved_searches.0.id', $saved->id)
            ->assertJsonPath('data.saved_searches.0.filters.search', 'Platform');
        $this->getJson(self::API.'/saved-matches')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $published->id);
    }

    public function test_history_filters_agree_with_dashboard_counts_and_keep_account_isolation(): void
    {
        $candidate = $this->seeker();
        $reviewed = Application::factory()->for($candidate)->create(['status' => 'reviewed']);
        $pending = Application::factory()->for($candidate)->create(['status' => 'pending']);
        $closed = Application::factory()->for($candidate)->for(JobListing::factory()->create(['status' => 'closed', 'archived_at' => now()]), 'job')
            ->create(['status' => 'reviewed', 'created_at' => now()->addSecond()]);
        Application::factory()->for($candidate)->create(['status' => 'reviewed', 'withdrawn_at' => now()]);
        $foreign = Application::factory()->for($this->seeker())->create(['status' => 'reviewed']);

        Sanctum::actingAs($candidate);
        $this->getJson(self::API.'/dashboard')->assertOk()
            ->assertJsonPath('data.stats.active_applications', 2)
            ->assertJsonPath('data.stats.in_review', 1)
            ->assertJsonPath('data.latest_applications.0.id', $closed->id)
            ->assertJsonPath('data.latest_applications.0.job_available', false)
            ->assertJsonStructure(['data' => ['latest_applications' => [['public_status', 'updated_at']]]]);
        $this->getJson(self::API.'/applications?status_group=active')->assertOk()
            ->assertJsonPath('meta.total', 2)->assertJsonFragment(['id' => $pending->id]);
        $this->getJson(self::API.'/applications?status_group=in_review')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $reviewed->id);
        $this->getJson(self::API.'/applications?application_id='.$closed->id)->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $closed->id);
        $this->getJson(self::API.'/applications?application_id='.$foreign->id)->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson(self::API.'/applications?status_group=invalid')->assertUnprocessable();
    }

    public function test_application_invitations_keep_the_summary_and_add_a_shared_vacancy_card(): void
    {
        $candidate = $this->seeker();
        $other = $this->seeker();
        $employer = $this->employer();
        $job = JobListing::factory()->for($employer->company)->create();
        $otherJob = JobListing::factory()->for($employer->company)->create();
        $job->jobFormDetails()->create(['data' => ['summary' => 'Build hiring tools', 'work_format' => 'hybrid']]);

        for ($invitation = 0; $invitation < 2; $invitation++) {
            CandidateActivity::record($candidate, CandidateActivityKind::ApplicationInvite, $employer, $job->company, $job->id);
        }
        CandidateActivity::record($other, CandidateActivityKind::ApplicationInvite, $employer, $otherJob->company, $otherJob->id);

        $this->actingAs($candidate)->getJson(self::API.'/dashboard')->assertOk()
            ->assertJsonCount(1, 'data.application_invitations')
            ->assertJsonPath('data.application_invitations.0.company', $job->company->name)
            ->assertJsonPath('data.application_invitations.0.title', $job->title)
            ->assertJsonPath('data.application_invitations.0.vacancy.id', $job->id)
            ->assertJsonPath('data.application_invitations.0.vacancy.card.work_format', 'hybrid')
            ->assertJsonPath('data.application_invitations.0.vacancy.card.summary', 'Build hiring tools');
    }
}
