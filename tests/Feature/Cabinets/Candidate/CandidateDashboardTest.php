<?php

namespace Tests\Feature\Cabinets\Candidate;

use App\Models\Applications\Application;
use App\Models\CandidateProfiles\Profile;
use App\Models\JobOffers\RecruitmentOffer;
use App\Models\Jobs\JobListing;
use App\Models\Resumes\Resume;
use App\Models\Resumes\ResumeVersion;
use App\Models\SavedSearches\SavedSearch;
use App\Services\Notifications\CandidateActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
        DB::table('cabinet_notifications')->insert([
            ['user_id' => $candidate->id, 'title' => 'Own notice', 'message' => 'Private notice body', 'created_at' => now()],
            ['user_id' => $other->id, 'title' => 'Other account notice', 'message' => 'Other body', 'created_at' => now()],
        ]);
        foreach ([$candidate, $candidate, $other] as $account) {
            CandidateActivity::record($account, \App\Enums\Notifications\CandidateActivityKind::ProfileView, $employer, $company);
            CandidateActivity::record($account, \App\Enums\Notifications\CandidateActivityKind::ResumeView, $employer, $company);
        }
        CandidateActivity::record($candidate, \App\Enums\Notifications\CandidateActivityKind::ResumeDownload, $employer, $company);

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
        SavedSearch::query()->create(['user_id' => $candidate->id, 'title' => 'Platform', 'filters' => ['search' => 'Platform']]);
        $published = JobListing::factory()->create(['title' => 'Platform engineer', 'created_at' => now()->subDay(), 'published_at' => now()->addSecond()]);
        JobListing::factory()->create(['title' => 'Platform engineer opening', 'created_at' => now()->subDay(), 'published_at' => now()->subHour()]);
        Sanctum::actingAs($candidate);

        $this->getJson(self::API.'/dashboard')->assertOk()->assertJsonPath('data.stats.saved_matches', 1)
            ->assertJsonPath('data.saved_matches.0.id', $published->id);
    }
}
