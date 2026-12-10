<?php

namespace Tests\Feature\Notifications;

use App\Enums\Notifications\NotificationCategory;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Jobs\JobListing;
use App\Models\Messaging\Conversation;
use App\Models\Users\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
        $this->assertDatabaseHas('cabinet_notifications', ['id' => $disabled, 'read_at' => null]);
        $this->assertDatabaseHas('cabinet_notifications', ['id' => $foreign, 'read_at' => null]);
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
        $this->assertNotNull(DB::table('cabinet_notifications')->find($notice)->read_at);
        $this->assertDatabaseHas('cabinet_notifications', ['id' => $otherNotice, 'read_at' => null]);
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

    private function notice(User $actor, NotificationCategory $category, ?int $company = null): int
    {
        return DB::table('cabinet_notifications')->insertGetId([
            'user_id' => $actor->id, 'company_id' => $company, 'category' => $category->value,
            'title' => 'Notification fixture', 'message' => 'Account update', 'created_at' => now(),
        ]);
    }
}
