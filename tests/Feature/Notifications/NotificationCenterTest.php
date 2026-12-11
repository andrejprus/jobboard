<?php

namespace Tests\Feature\Notifications;

use App\Enums\Notifications\NotificationCategory;
use App\Enums\Tasks\TaskStatus;
use App\Models\Applications\Application;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Jobs\JobListing;
use App\Models\Messaging\Conversation;
use App\Models\Notifications\CabinetNotification;
use App\Models\Notifications\RecruitmentActivity;
use App\Models\Notifications\RecruitmentNotificationRead;
use App\Models\Tasks\RecruitmentTask;
use App\Models\Users\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class NotificationCenterTest extends TestCase
{
    use RefreshDatabase;

    private const CANDIDATE = '/api/v1/candidate/notifications';

    private const EMPLOYER = '/api/v1/employer/notifications';

    public function test_candidate_categories_filter_both_modes_without_changing_global_unread_count(): void
    {
        $actor = $this->seeker();
        $ids = [];
        foreach (NotificationCategory::cases() as $category) {
            $ids[$category->value] = $this->notice($actor, $category);
        }
        $this->notice($this->seeker(), NotificationCategory::Interviews);
        Sanctum::actingAs($actor);
        foreach (NotificationCategory::cases() as $category) {
            $this->getJson(self::CANDIDATE.'?category='.$category->value)
                ->assertOk()->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.id', $ids[$category->value])
                ->assertJsonPath('data.0.category', $category->value)
                ->assertJsonPath('meta.unread', count($ids));
        }
        $this->getJson(self::CANDIDATE.'?category=messages&unread=1&limit=1')
            ->assertOk()->assertJsonPath('data.0.id', $ids['messages'])->assertJsonPath('meta.next_cursor', null)
            ->assertJsonPath('meta.unread', count($ids));
        $this->getJson(self::CANDIDATE.'?category[]=messages')
            ->assertUnprocessable()->assertJsonValidationErrors('category');
    }

    public function test_candidate_notices_only_expose_a_related_slug_for_public_jobs(): void
    {
        $candidate = $this->seeker();
        $public = JobListing::factory()->published()->create();
        $expired = JobListing::factory()->published()->create(['expires_at' => now()->subDay()]);
        $activeNotice = $this->notice($candidate, NotificationCategory::Jobs, relatedId: $public->id);
        $expiredNotice = $this->notice($candidate, NotificationCategory::Jobs, relatedId: $expired->id);
        $message = $this->notice($candidate, NotificationCategory::Messages, relatedId: $public->id);
        Sanctum::actingAs($candidate);

        $items = collect($this->getJson(self::CANDIDATE)->assertOk()->json('data'))->keyBy('id');
        $this->assertSame($public->slug, $items[$activeNotice]['related_slug']);
        $this->assertArrayNotHasKey('related_slug', $items[$expiredNotice]);
        $this->assertArrayNotHasKey('related_slug', $items[$message]);
    }

    public function test_preferences_control_visibility_and_match_existing_settings_without_enabling_push(): void
    {
        $actor = $this->seeker();
        $disabled = $this->notice($actor, NotificationCategory::Messages);
        $system = $this->notice($actor, NotificationCategory::System);
        $foreign = $this->notice($this->seeker(), NotificationCategory::Messages);
        $this->patchJson(self::CANDIDATE.'/preferences', ['in_app' => ['messages' => false]])->assertUnauthorized();
        Sanctum::actingAs($actor);
        $this->patchJson(self::CANDIDATE.'/preferences', ['in_app' => ['messages' => false, 'saved_searches' => false]])
            ->assertOk()->assertJsonPath('data.in_app.messages', false)->assertJsonPath('data.in_app.saved_searches', false);
        $this->getJson('/api/v1/candidate/settings')->assertOk()->assertJsonPath('data.notify_messages', false);
        $this->getJson(self::CANDIDATE)->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $system)->assertJsonPath('meta.unread', 1);
        $this->patchJson(self::CANDIDATE.'/read-all')->assertOk();
        $this->assertDatabaseHas(CabinetNotification::class, ['id' => $disabled, 'read_at' => null]);
        $this->assertDatabaseHas(CabinetNotification::class, ['id' => $foreign, 'read_at' => null]);
        $this->patchJson('/api/v1/candidate/settings', ['notify_messages' => true])->assertOk();
        $this->getJson(self::CANDIDATE.'/preferences')->assertJsonPath('data.in_app.messages', true)
            ->assertJsonPath('data.in_app.saved_searches', false);
        $this->getJson(self::CANDIDATE.'?category=messages')->assertJsonPath('data.0.id', $disabled);
        $this->patchJson(self::CANDIDATE.'/preferences', ['in_app' => ['unknown' => false], 'email' => ['applications' => true], 'push' => true])
            ->assertUnprocessable()->assertJsonValidationErrors(['in_app', 'email', 'push']);

        Sanctum::actingAs($this->employer());
        $this->patchJson(self::EMPLOYER.'/preferences', ['email' => ['applications' => false]])
            ->assertOk()->assertJsonPath('data.email.applications', false)->assertJsonPath('data.in_app.applications', true);
        $this->getJson('/api/v1/employer/settings')->assertOk()->assertJsonPath('data.notify_new_applications', false);
    }

    public function test_chat_delivery_creates_one_private_categorized_notice_without_message_contents(): void
    {
        $owner = $this->employer();
        $candidate = $this->seeker(['preferred_locale' => 'lt']);
        $job = JobListing::factory()->published()->for($owner->company)->create();
        $conversation = Conversation::factory()->for($job, 'jobListing')->create([
            'employer_id' => $owner->id, 'company_id' => $owner->company->id, 'seeker_id' => $candidate->id,
        ]);
        Sanctum::actingAs($owner);
        $url = '/api/v1/employer/messages/'.$conversation->id;
        $payload = ['body' => 'Confidential hiring conversation text', 'client_nonce' => 'notify-once'];
        $this->postJson($url, $payload)->assertCreated();
        $this->postJson($url, $payload)->assertOk();

        Sanctum::actingAs($candidate);
        $this->getJson(self::CANDIDATE.'?category=messages')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.category', 'messages')->assertJsonPath('data.0.related_id', $conversation->id)
            ->assertJsonPath('data.0.title', 'Nauja žinutė')->assertJsonPath('data.0.message', '')
            ->assertJsonMissingPath('data.0.company_id');
    }

    public function test_employer_scope_limits_personal_company_events_for_list_and_mark_all(): void
    {
        $owner = $this->employer();
        $other = $this->employer();
        CompanyMember::factory()->for($other->company)->create([
            'user_id' => $owner->id, 'role' => 'hr_manager', 'active' => true, 'joined_at' => now(),
        ]);
        $notice = $this->notice($owner, NotificationCategory::Messages, $owner->company->id);
        $otherNotice = $this->notice($owner, NotificationCategory::Messages, $other->company->id);
        Sanctum::actingAs($owner);

        $this->getJson(self::EMPLOYER.'?category=messages&limit=1&company_id='.$owner->company->id)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', 'notice-'.$notice)->assertJsonPath('meta.unread', 1);
        $this->patchJson(self::EMPLOYER.'/notice-'.$otherNotice.'/read?company_id='.$owner->company->id)->assertNotFound();
        $this->patchJson(self::EMPLOYER.'/read-all?company_id='.$owner->company->id)->assertOk();
        $this->assertNotNull(CabinetNotification::query()->findOrFail($notice)->read_at);
        $this->assertDatabaseHas(CabinetNotification::class, ['id' => $otherNotice, 'read_at' => null]);
    }

    public function test_employer_timeline_keeps_all_sources_and_lexical_ties_across_cursor_pages(): void
    {
        $this->freezeTime();
        $owner = $this->employer();
        $otherEmployer = $this->employer();
        $job = JobListing::factory()->published()->for($owner->company)->create();
        $application = Application::factory()->for($job, 'job')->create();
        $task = RecruitmentTask::query()->create([
            'company_id' => $owner->company->id, 'assigned_to' => $owner->id, 'job_id' => $job->id,
            'title' => 'Check the hiring notes', 'priority' => 'normal', 'status' => TaskStatus::Open->value, 'due_at' => now(),
        ]);
        $notice = $this->notice($owner, NotificationCategory::System);
        $foreign = $this->notice($otherEmployer, NotificationCategory::Jobs, $otherEmployer->company->id);
        $visible = ["application-{$application->id}", "task-{$task->id}", "notice-{$notice}"];
        for ($count = 0; $count < 11; $count++) {
            $activity = RecruitmentActivity::query()->create([
                'company_id' => $owner->company->id, 'actor_id' => $owner->id,
                'subject_type' => 'job', 'subject_id' => $job->id, 'action' => 'job.updated',
            ]);
            $visible[] = "event-{$activity->id}";
        }
        rsort($visible, SORT_STRING);
        Sanctum::actingAs($owner);

        $first = $this->getJson(self::EMPLOYER.'?pagination=cursor&limit=5')->assertOk()->assertJsonPath('meta.unread', count($visible));
        $this->assertSame(array_slice($visible, 0, 5), array_column($first->json('data'), 'id'));
        $second = $this->getJson(self::EMPLOYER.'?limit=5&cursor='.$first->json('meta.next_cursor'))->assertOk();
        $this->assertSame(array_slice($visible, 5, 5), array_column($second->json('data'), 'id'));
        $third = $this->getJson(self::EMPLOYER.'?limit=5&cursor='.$second->json('meta.next_cursor'))
            ->assertOk()->assertJsonPath('meta.next_cursor', null);
        $this->assertSame(array_slice($visible, 10), array_column($third->json('data'), 'id'));
        $previous = $this->getJson(self::EMPLOYER.'?limit=5&cursor='.$third->json('meta.prev_cursor'))->assertOk();
        $this->assertSame(array_slice($visible, 5, 5), array_column($previous->json('data'), 'id'));

        $this->patchJson(self::EMPLOYER.'/event-'.$activity->id.'/read')->assertOk();
        $this->assertDatabaseHas(RecruitmentNotificationRead::class, ['source' => 'event', 'source_id' => $activity->id]);
        $this->getJson(self::EMPLOYER.'?category=jobs&unread=1')
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('meta.unread', count($visible) - 1);
        $this->patchJson(self::EMPLOYER.'/read-all')->assertOk();
        $this->getJson(self::EMPLOYER.'?unread=1')->assertJsonCount(0, 'data');
        $this->assertDatabaseHas(CabinetNotification::class, ['id' => $foreign, 'read_at' => null]);
    }

    public function test_read_markers_keep_existing_notifications_read_after_source_keys_are_backfilled(): void
    {
        $this->freezeTime();
        $owner = $this->employer();
        $job = JobListing::factory()->published()->for($owner->company)->create();
        $event = RecruitmentActivity::query()->create([
            'company_id' => $owner->company->id, 'actor_id' => $owner->id,
            'subject_type' => 'job', 'subject_id' => $job->id, 'action' => 'job.updated',
        ]);
        $migration = require database_path('migrations/2026_12_26_000040_normalize_recruitment_notification_reads.php');
        $migration->down();
        $identity = ['user_id' => $owner->id, 'company_id' => $owner->company->id, 'read_at' => now()];
        $oldKeys = array_map(static fn (int $id): array => $identity + ['notification_key' => "application-{$id}"], range(1, 154));
        $oldKeys[] = $identity + ['notification_key' => 'event-'.$event->id];
        RecruitmentNotificationRead::query()->insert($oldKeys);
        $migration->up();
        $this->assertDatabaseHas(RecruitmentNotificationRead::class, ['source' => 'event', 'source_id' => $event->id]);
        $this->assertSame(count($oldKeys), RecruitmentNotificationRead::query()->whereNotNull('source_id')->count());

        Sanctum::actingAs($owner);
        $this->getJson(self::EMPLOYER.'?unread=1')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.unread', 0);
        $this->getJson(self::EMPLOYER)->assertOk()->assertJsonPath('data.0.id', 'event-'.$event->id)
            ->assertJsonPath('data.0.read_at', now()->toAtomString());
    }

    public function test_admin_notification_category_is_validated_and_part_of_idempotency(): void
    {
        $candidate = $this->seeker();
        $url = '/api/v1/admin/users/'.$candidate->id;
        $headers = ['Idempotency-Key' => 'f227122a-26cb-4099-a700-6cb67976c50d'];
        $notification = ['action' => 'notify', 'title' => 'Account settings', 'message' => 'Review your account preferences.'];
        Sanctum::actingAs($this->admin());

        $this->patchJson($url, [...$notification, 'category' => 'invalid'], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('category');
        $this->patchJson($url, [...$notification, 'category' => 'security'], $headers)->assertOk();
        $this->patchJson($url, [...$notification, 'category' => 'security'], $headers)->assertOk();
        $this->patchJson($url, [...$notification, 'category' => 'system'], $headers)->assertConflict();

        Sanctum::actingAs($candidate);
        $this->getJson(self::CANDIDATE.'?category=security')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Account settings');
    }

    private function notice(User $actor, NotificationCategory $category, ?int $company = null, ?int $relatedId = null): int
    {
        return CabinetNotification::query()->insertGetId([
            'user_id' => $actor->id, 'company_id' => $company, 'category' => $category->value, 'related_id' => $relatedId,
            'title' => 'Notification fixture', 'message' => 'Account update', 'created_at' => now(),
        ]);
    }
}
