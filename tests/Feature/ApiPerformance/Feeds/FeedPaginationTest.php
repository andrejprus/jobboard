<?php

namespace Tests\Feature\ApiPerformance\Feeds;

use App\Models\CompanyTeams\CompanyMember;
use App\Models\Jobs\JobListing;
use App\Models\Messaging\Conversation;
use App\Models\Messaging\Message;
use App\Models\Notifications\CabinetNotification;
use App\Models\Notifications\RecruitmentActivity;
use App\Models\Notifications\ResumeAlert;
use App\Support\SystemHealth\SqliteQueryPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class FeedPaginationTest extends TestCase
{
    use RefreshDatabase;

    public function test_inbox_preserves_its_array_and_scopes_threads_before_the_cursor_limit(): void
    {
        $owner = $this->employer();
        $staff = $this->employerWithoutCompany();
        $allowed = JobListing::factory()->for($owner->company)->create();
        $unassigned = JobListing::factory()->for($owner->company)->create();
        $member = CompanyMember::create([
            'company_id' => $owner->company->id, 'user_id' => $staff->id, 'role' => 'recruiter', 'active' => true, 'joined_at' => now(), 'permissions' => [],
        ]);
        $member->jobs()->attach($allowed);
        $threads = Conversation::factory()->for($allowed, 'jobListing')->count(3)->create([
            'employer_id' => $staff->id, 'company_bound' => true, 'company_id' => $owner->company->id, 'updated_at' => now(),
        ]);
        Conversation::factory()->for($unassigned, 'jobListing')->count(2)->create([
            'employer_id' => $staff->id, 'company_bound' => true, 'company_id' => $owner->company->id, 'updated_at' => now(),
        ]);
        $other = $this->employer();
        Conversation::factory()->for($allowed, 'jobListing')->create([
            'employer_id' => $staff->id, 'company_bound' => true, 'company_id' => $other->company->id, 'updated_at' => now(),
        ]);
        Sanctum::actingAs($staff);
        $base = '/api/v1/employer/messages';

        $first = $this->getJson($base.'?limit=2&company_id='.$owner->company->id)
            ->assertOk()->assertJsonCount(2)->assertJsonPath('0.id', $threads[2]->id)->assertJsonPath('1.id', $threads[1]->id);
        $next = $this->nextLink($first);
        $this->assertStringContainsString('company_id='.$owner->company->id, $next);
        $this->getJson($next)->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $threads[0]->id)->assertHeaderMissing('Link');

        $member->jobs()->detach($allowed);
        $this->getJson($next)->assertExactJson([]);
        $this->getJson($base.'?limit=51')->assertUnprocessable()->assertJsonValidationErrors('limit');
        $this->getJson($base.'?cursor=invalid')->assertUnprocessable()->assertJsonValidationErrors('cursor');
    }

    public function test_employer_inbox_query_budget_does_not_grow_with_companies(): void
    {
        $staff = $this->employerWithoutCompany();
        for ($i = 0; $i < 4; $i++) {
            $owner = $this->employer();
            $candidate = $this->seeker();
            $candidate->careerProfile()->create(['data' => ['avatar' => 'https://example.test/avatar.png']]);
            $job = JobListing::factory()->for($owner->company)->create();
            CompanyMember::create([
                'company_id' => $owner->company->id, 'user_id' => $staff->id, 'role' => 'hr_manager', 'active' => true, 'joined_at' => now(), 'permissions' => [],
            ]);
            $thread = Conversation::factory()->for($job, 'jobListing')->create([
                'employer_id' => $staff->id, 'seeker_id' => $candidate->id, 'company_id' => $owner->company->id, 'company_bound' => true,
            ]);
            Message::factory()->for($thread)->create(['sender_id' => $candidate->id]);
        }
        Sanctum::actingAs($staff);
        $endpoint = '/api/v1/employer/messages';
        $this->getJson("$endpoint?limit=1")->assertOk();

        DB::enableQueryLog();
        try {
            $this->getJson("$endpoint?limit=1")->assertOk();
            $small = count(DB::getQueryLog());
            DB::flushQueryLog();
            $feed = $this->getJson("$endpoint?limit=4")->assertOk()
                ->assertJsonCount(4)->assertJsonPath('0.contact.avatar_url', 'https://example.test/avatar.png');
            $this->assertSame($small, count(DB::getQueryLog()), 'SQL count grew with the number of threads and companies.');
            $this->assertSame(4, array_sum(array_column($feed->json(), 'unread_count')));
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    public function test_compatible_message_history_is_bounded_and_can_resume_after_the_first_page(): void
    {
        $thread = Conversation::factory()->create();
        $messages = Message::factory()->for($thread)->count(4)->create(['sender_id' => $thread->employer_id]);
        Sanctum::actingAs($thread->seeker);

        $first = $this->getJson("/api/conversations/{$thread->id}?limit=2")->assertOk()->assertJsonCount(2)
            ->assertJsonPath('0.id', $messages[0]->id);
        $this->assertNull($messages[2]->fresh()->read_at);
        $this->getJson($this->nextLink($first))->assertOk()->assertJsonCount(2)
            ->assertJsonPath('0.id', $messages[2]->id)->assertJsonPath('1.id', $messages[3]->id)->assertHeaderMissing('Link');
    }

    public function test_candidate_notifications_offer_cursor_pages_and_preserve_numbered_pages(): void
    {
        $candidate = $this->seeker();
        $other = $this->seeker();
        $newest = 0;
        for ($i = 0; $i < 3; $i++) {
            $newest = CabinetNotification::query()->insertGetId([
                'user_id' => $candidate->id, 'title' => 'Notice', 'message' => 'My notification', 'created_at' => now(),
            ]);
        }
        CabinetNotification::query()->insert([
            'user_id' => $other->id, 'title' => 'Foreign notice', 'message' => 'Foreign notification', 'created_at' => now(),
        ]);
        Sanctum::actingAs($candidate);
        $url = '/api/v1/candidate/notifications';

        DB::enableQueryLog();
        try {
            $countQueries = static fn () => collect(DB::getQueryLog())->filter(static fn (array $entry) => str_contains($entry['query'], 'count(*) as "aggregate" from "cabinet_notifications"'));
            $this->getJson($url)->assertOk()->assertJsonPath('meta.total', 3)->assertJsonPath('meta.unread', 3);
            $this->assertCount(2, $countQueries());
            DB::flushQueryLog();
            $page = $this->getJson($url.'?pagination=cursor&limit=2')->assertOk()->assertJsonCount(2, 'data')
                ->assertJsonPath('data.0.id', $newest)->assertJsonMissingPath('meta.total')->assertJsonPath('meta.unread', 3);
            $this->assertCount(1, $countQueries());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $cursor = $page->json('meta.next_cursor');
        $this->assertIsString($cursor);
        $this->getJson($url.'?pagination=cursor&limit=2&cursor='.$cursor)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $newest - 2)->assertJsonPath('meta.next_cursor', null);
        $this->getJson($url.'?pagination=cursor&limit=0')->assertUnprocessable()->assertJsonValidationErrors('limit');
        $this->getJson($url.'?pagination=cursor&cursor=invalid')->assertUnprocessable()->assertJsonValidationErrors('cursor');
    }

    public function test_employer_notification_cursor_preserves_company_scope_and_timestamp_ties(): void
    {
        $owner = $this->employer();
        $other = $this->employer();
        $now = now();
        $newest = 0;
        for ($i = 0; $i < 3; $i++) {
            $newest = RecruitmentActivity::query()->insertGetId([
                'company_id' => $owner->company->id, 'action' => 'job.updated', 'subject_type' => 'job', 'subject_id' => $i + 1, 'created_at' => $now,
            ]);
        }
        RecruitmentActivity::query()->insert([
            'company_id' => $other->company->id, 'action' => 'job.updated', 'subject_type' => 'job', 'subject_id' => 999, 'created_at' => $now,
        ]);
        Sanctum::actingAs($owner);
        $url = '/api/v1/employer/notifications';

        $this->getJson($url)->assertOk()->assertJsonPath('meta.total', 3)->assertJsonPath('meta.unread', 3);
        $page = $this->getJson($url.'?pagination=cursor&limit=2')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', "event-$newest")->assertJsonMissingPath('meta.total')->assertJsonPath('meta.unread', 3);
        $cursor = $page->json('meta.next_cursor');
        $this->assertIsString($cursor);
        $next = $this->getJson($url.'?pagination=cursor&limit=2&cursor='.$cursor)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', 'event-'.($newest - 2))->assertJsonPath('meta.next_cursor', null);
        $previous = $next->json('meta.prev_cursor');
        $this->assertIsString($previous);
        $this->getJson($url.'?pagination=cursor&limit=2&cursor='.$previous)->assertOk()
            ->assertJsonPath('data.0.id', "event-$newest")->assertJsonPath('meta.prev_cursor', null);
    }

    public function test_unread_summary_counts_all_visible_threads_without_loading_their_rows(): void
    {
        $candidate = $this->seeker();
        $threads = Conversation::factory()->count(3)->create(['seeker_id' => $candidate->id]);
        foreach ($threads as $thread) {
            Message::factory()->for($thread)->create(['sender_id' => $thread->employer_id]);
        }
        Message::factory()->create();
        Message::factory()->for($threads[0])->create(['sender_id' => $candidate->id]);
        Sanctum::actingAs($candidate);

        DB::enableQueryLog();
        try {
            $this->getJson('/api/v1/candidate/messages?summary=1')->assertOk()->assertExactJson([])
                ->assertHeader('X-Unread-Count', '3');
            $statements = implode("\n", array_column(DB::getQueryLog(), 'query'));
            $this->assertStringContainsString('count(*) as "aggregate" from "messages"', $statements);
            $this->assertStringNotContainsString('select * from "messages"', $statements);
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    public function test_resume_alert_cursor_continues_the_legacy_array_in_the_current_account(): void
    {
        $owner = $this->employer();
        $other = $this->employer();
        $time = now();
        foreach (['One', 'Two', 'Three'] as $name) {
            ResumeAlert::query()->insert(['user_id' => $owner->id, 'name' => $name, 'created_at' => $time]);
        }
        ResumeAlert::query()->insert(['user_id' => $other->id, 'name' => 'Private', 'created_at' => $time]);
        Sanctum::actingAs($owner);

        $first = $this->getJson('/api/alerts?limit=2')->assertOk()->assertJsonCount(2)->assertJsonPath('0.name', 'Three');
        $this->getJson($this->nextLink($first))->assertOk()->assertJsonCount(1)->assertJsonPath('0.name', 'One');
    }

    public function test_sqlite_can_seek_the_new_feed_indexes_without_a_temporary_sort(): void
    {
        $plans = [
            'chat_legacy_message_timeline' => Message::query()->where('conversation_id', 1)->orderBy('created_at')->orderBy('id')->limit(51),
            'cabinet_notifications_inbox' => CabinetNotification::query()->where('user_id', 1)->where('id', '<', 100)->orderByDesc('id')->limit(21),
            'resume_alert_owner_timeline' => ResumeAlert::query()->where('user_id', 1)->orderByDesc('created_at')->orderByDesc('id')->limit(51),
        ];
        foreach ($plans as $index => $query) {
            $plan = SqliteQueryPlan::inspect($query->select('id'));
            $this->assertContains($index, array_column($plan['indexes'], 'index'));
            $this->assertFalse($plan['temporary_sort']);
        }
    }

    private function nextLink(TestResponse $response): string
    {
        $header = $response->headers->get('Link') ?? '';
        $this->assertSame(1, preg_match('/<([^>]+)>; rel="next"/', $header, $match), $header);

        return $match[1];
    }
}
