<?php

namespace Tests\Feature\Cabinets\Employer;

use App\Models\Applications\Application;
use App\Models\AtsPipeline\RecruitmentCase;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\JobOffers\RecruitmentOffer;
use App\Models\Jobs\JobListing;
use App\Models\Messaging\Conversation;
use App\Models\Messaging\Message;
use App\Models\Tasks\RecruitmentTask;
use App\Services\Notifications\RecruitmentActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class EmployerDashboardTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/employer';

    public function test_publication_trend_counts_the_first_recorded_publication_in_each_month(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 15));
        $owner = $this->employer();
        $other = $this->employer();
        $company = $owner->company;
        $published = JobListing::factory()->for($company)->create([
            'published_at' => now()->subMonth(), 'views_count' => 8,
        ]);
        JobListing::factory()->for($company)->create(['published_at' => now()->subMonth(), 'archived_at' => now()]);
        JobListing::factory()->for($company)->create(['published_at' => now()->subMonths(7)]);
        JobListing::factory()->for($company)->create(['published_at' => null, 'is_draft' => true]);
        JobListing::factory()->for($other->company)->create(['published_at' => now()->subMonth()]);
        Application::factory()->for($published, 'job')->create();

        Sanctum::actingAs($owner);
        $this->getJson(self::API.'/dashboard')->assertOk()->assertJsonCount(6, 'data.insights.trend')
            ->assertJsonPath('data.insights.trend.4.month', '2026-11')
            ->assertJsonPath('data.insights.trend.4.publications', 2)
            ->assertJsonPath('data.insights.trend.5.publications', 0)
            ->assertJsonPath('data.insights.jobs.0.application_conversion_rate', 12.5);
    }

    public function test_dashboard_reports_only_active_company_and_current_permissions(): void
    {
        $owner = $this->employer();
        $other = $this->employer();
        $member = $this->employerWithoutCompany();
        $candidate = $this->seeker();
        $company = $owner->company;
        $job = JobListing::factory()->for($company)->create(['title' => 'Visible dashboard job', 'views_count' => 20]);
        foreach ([['paused_at' => now()], ['status' => 'closed'], ['is_draft' => true]] as $state) {
            JobListing::factory()->for($company)->create($state);
        }
        $foreign = JobListing::factory()->for($other->company)->create(['title' => 'Foreign dashboard job']);
        $application = Application::factory()->for($job, 'job')->for($candidate, 'user')->create(['status' => 'viewed']);
        $shortlisted = Application::factory()->for($job, 'job')->create(['status' => 'pending']);
        RecruitmentCase::query()->insert([
            'company_id' => $company->id, 'application_id' => $shortlisted->id,
            'stage_key' => 'shortlist', 'public_status' => 'pending', 'stage_changed_at' => now(),
        ]);
        $foreignApplication = Application::factory()->for($foreign, 'job')->create(['status' => 'pending']);
        RecruitmentOffer::factory()->for($application)->create(['company_id' => $company->id, 'title' => 'Visible offer']);
        RecruitmentOffer::factory()->for($foreignApplication)->create(['company_id' => $other->company->id, 'title' => 'Foreign offer']);
        RecruitmentActivity::record($company->id, $owner->id, 'application.assigned', 'application', $application->id);
        $chat = Conversation::query()->create([
            'employer_id' => $owner->id, 'seeker_id' => $candidate->id, 'job_listing_id' => $job->id, 'company_id' => $company->id,
        ]);
        Message::query()->create(['conversation_id' => $chat->id, 'sender_id' => $candidate->id, 'content' => 'Application update']);
        $contact = $this->seeker();
        $unbound = Conversation::query()->create(['employer_id' => $owner->id, 'seeker_id' => $contact->id]);
        Message::query()->create(['conversation_id' => $unbound->id, 'sender_id' => $contact->id, 'content' => 'Legacy update']);
        RecruitmentTask::query()->insert([
            'company_id' => $company->id, 'job_id' => $job->id, 'title' => 'Call applicant',
            'priority' => 'normal', 'status' => 'open', 'due_at' => now()->subDay(),
        ]);

        Sanctum::actingAs($owner);
        $this->getJson(self::API.'/dashboard')->assertOk()
            ->assertJsonPath('data.company.id', $company->id)
            ->assertJsonPath('data.vacancies', ['active' => 1, 'draft' => 1, 'paused' => 1, 'closed' => 1])
            ->assertJsonPath('data.hiring.reviewing', 1)->assertJsonPath('data.hiring.new_applications', 0)
            ->assertJsonPath('data.hiring.shortlisted', 1)
            ->assertJsonPath('data.operations.overdue_tasks', 1)
            ->assertJsonPath('data.operations.unread_messages', 1)
            ->assertJsonPath('data.insights.application_conversion_rate', 10)
            ->assertJsonPath('data.insights.jobs.0.id', $job->id)
            ->assertJsonPath('data.activity.0.action', 'application.assigned')
            ->assertDontSee('Foreign dashboard job');
        $this->getJson(self::API.'/offers')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Visible offer')->assertJsonMissingPath('data.0.terms');
        $this->getJson(self::API.'/messages?summary=1&company_id='.$company->id)->assertOk()->assertHeader('X-Unread-Count', '1');
        $this->getJson(self::API.'/dashboard?company_id='.$other->company->id)->assertForbidden();

        $membership = CompanyMember::factory()->for($company)->for($member)->create(['role' => 'viewer', 'active' => true]);
        $membership->jobs()->attach($job->id);
        Sanctum::actingAs($member);
        $this->getJson(self::API.'/dashboard?company_id='.$company->id)->assertOk()
            ->assertJsonPath('data.vacancies.active', 1)->assertJsonPath('data.vacancies.closed', 0)
            ->assertJsonPath('data.hiring', null)->assertJsonPath('data.insights', null)
            ->assertJsonPath('data.operations.overdue_tasks', null)->assertJsonPath('data.operations.unread_messages', 0);
        $this->getJson(self::API.'/offers?company_id='.$company->id)->assertForbidden();
    }

    public function test_company_saved_candidates_and_searches_are_personal_and_isolated(): void
    {
        $owner = $this->employer();
        $other = $this->employer();
        $candidate = $this->seeker();
        Sanctum::actingAs($owner);
        $path = self::API.'/favorite-candidates/'.$candidate->id;
        $this->putJson($path)->assertNoContent();
        $this->putJson($path)->assertNoContent();
        $this->getJson(self::API.'/favorite-candidates')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $candidate->id);
        $search = $this->postJson(self::API.'/saved-searches', [
            'name' => 'Designers', 'filters' => ['search' => 'design OR UX', 'salary_max' => '5000', 'currency' => 'EUR'],
        ])->assertCreated()->json('data.id');
        $this->postJson(self::API.'/saved-searches', ['name' => 'Invalid', 'filters' => ['unknown' => 'value']])->assertUnprocessable();
        $this->getJson(self::API.'/saved-searches')->assertOk()->assertJsonPath('data.0.filters.search', 'design OR UX');
        $this->getJson(self::API.'/saved-searches/'.$search)->assertOk()->assertJsonPath('data.filters.currency', 'EUR');
        $url = self::API.'/saved-searches/'.$search;
        $this->patchJson($url, ['name' => str_repeat('x', 151)])->assertJsonValidationErrors('name');
        $this->patchJson($url, ['name' => 'UX', 'filters' => []])->assertOk()
            ->assertJsonPath('data.name', 'UX')->assertJsonPath('data.filters.currency', 'EUR');
        $this->getJson($url)->assertOk()->assertJsonPath('data.name', 'UX')->assertJsonPath('data.filters.search', 'design OR UX');
        $this->deleteJson('/api/alerts/'.$search)->assertForbidden();

        Sanctum::actingAs($candidate);
        $this->patchJson('/api/v1/candidate/privacy', ['hidden_company_ids' => [$owner->company->id]])->assertOk();
        Sanctum::actingAs($owner);
        $this->getJson(self::API.'/favorite-candidates')->assertOk()->assertJsonCount(0, 'data');
        $this->putJson($path)->assertNotFound();

        Sanctum::actingAs($other);
        $this->getJson(self::API.'/saved-searches')->assertOk()->assertJsonCount(0, 'data');
        $this->patchJson(self::API.'/saved-searches/'.$search, ['name' => 'Forbidden'])->assertNotFound();
        $this->deleteJson(self::API.'/saved-searches/'.$search)->assertNotFound();
        $this->getJson(self::API.'/favorite-candidates?company_id='.$owner->company->id)->assertForbidden();

        CompanyMember::factory()->for($other->company, 'company')->for($owner)->create(['role' => 'hr_manager']);
        Sanctum::actingAs($owner);
        $this->getJson(self::API.'/saved-searches?company_id='.$other->company->id)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::API.'/saved-searches/'.$search.'?company_id='.$other->company->id)->assertNotFound();
        $this->patchJson($url.'?company_id='.$other->company->id, ['name' => 'Other company'])->assertNotFound();
        $this->deleteJson(self::API.'/saved-searches/'.$search)->assertNoContent();
    }

    public function test_dashboard_query_count_does_not_grow_with_each_vacancy_and_application(): void
    {
        $owner = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create();
        Application::factory()->for($job, 'job')->create();
        Sanctum::actingAs($owner);

        $measure = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            try {
                $this->getJson(self::API.'/dashboard')->assertOk();

                return count(DB::getQueryLog());
            } finally {
                DB::disableQueryLog();
            }
        };
        $measure();
        $single = $measure();
        JobListing::factory()->for($owner->company)->count(20)
            ->has(Application::factory()->count(3), 'applications')->create();
        $many = $measure();

        $this->assertSame($single, $many);
    }
}
