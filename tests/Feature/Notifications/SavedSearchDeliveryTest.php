<?php

namespace Tests\Feature\Notifications;

use App\Models\Jobs\JobListing;
use App\Models\Notifications\CabinetNotification;
use App\Models\Notifications\SavedSearchDelivery;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class SavedSearchDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private const SEEKER = '/api/v1/candidate/notifications/preferences';

    private const OWNER = '/api/v1/employer/notifications/preferences';

    private function outbox(): ArrayTransport
    {
        $transport = Mail::mailer()->getSymfonyTransport();
        self::assertInstanceOf(ArrayTransport::class, $transport);

        return $transport;
    }

    private function path(): array
    {
        $catalog = app(ReferenceCatalog::class);
        $category = $catalog->write('categories', null, ['name' => 'Computing']);
        $group = $catalog->write('subcategories', null, ['name' => 'Development', 'parent_id' => $category->registry_id]);
        $role = $catalog->write('professions', null, ['name' => 'Developer', 'parent_id' => $group->id]);
        $position = $catalog->write('positions', null, ['name' => 'PHP developer', 'parent_id' => $role->id]);

        return [
            'category_id' => $category->id, 'subcategory_id' => $group->id,
            'profession_id' => $role->id, 'specialization_id' => $position->id,
        ];
    }

    private function publish(array $path): JobListing
    {
        $job = JobListing::factory()->published()->create(['category_id' => $path['category_id']]);
        $job->jobFormDetails()->create(['data' => $path]);

        return $job;
    }

    public function test_private_job_digest_requires_consent_respects_specialization_and_does_not_repeat(): void
    {
        config(['mail.default' => 'array']);
        $this->freezeSecond();
        $path = $this->path();
        $candidate = $this->seeker(['preferred_locale' => 'lt']);
        Sanctum::actingAs($candidate);
        $this->getJson(self::SEEKER)->assertOk()->assertJsonPath('data.search_digest', 'off');
        $this->patchJson(self::SEEKER, ['search_digest' => 'spam'])->assertUnprocessable()->assertJsonValidationErrors('search_digest');
        $this->postJson('/api/v1/candidate/saved-searches', ['title' => 'private subject'] + $path)->assertCreated();
        $this->patchJson(self::SEEKER, ['search_digest' => 'daily'])->assertOk()->assertJsonPath('data.search_digest', 'daily');
        $this->travel(2)->minutes();
        $this->publish(array_diff_key($path, ['specialization_id' => true]));
        $this->publish($path)->update(['closed_at' => now()]);
        $this->travel(1)->minute();
        $this->artisan('jobboard:search-digests --send')->assertSuccessful();
        $this->assertCount(0, $this->outbox()->messages());
        $this->assertDatabaseCount(CabinetNotification::class, 0);
        $this->publish($path);
        $this->travel(1)->minute();
        $this->artisan('jobboard:search-digests --dry-run')->assertSuccessful();
        $this->assertCount(0, $this->outbox()->messages());
        $this->assertDatabaseCount(SavedSearchDelivery::class, 0);
        $this->assertDatabaseCount(CabinetNotification::class, 0);
        $this->artisan('jobboard:search-digests --send')->assertSuccessful();
        $this->assertDatabaseHas(CabinetNotification::class, ['user_id' => $candidate->id, 'category' => 'saved_searches']);
        $messages = $this->outbox()->messages();
        $this->assertCount(1, $messages);
        $message = $messages->first()->getOriginalMessage();
        $this->assertSame($candidate->email, $message->getTo()[0]->getAddress());
        $this->assertStringContainsString('/candidate/saved-searches/matches', $message->getHtmlBody());
        $this->assertStringNotContainsString('private subject', $message->getHtmlBody());
        $this->assertSame(__('notifications.search.jobs', [], 'lt'), $message->getSubject());
        $this->artisan('jobboard:search-digests --send')->assertSuccessful();
        $this->travel(25)->hours();
        $this->artisan('jobboard:search-digests --send')->assertSuccessful();
        $this->assertDatabaseCount(CabinetNotification::class, 1);
        $this->assertCount(1, $this->outbox()->messages());

        $this->patchJson(self::SEEKER, ['search_digest' => 'off'])->assertOk();
        $this->publish($path);
        $this->travel(2)->minutes();
        $this->artisan('jobboard:search-digests --send')->assertSuccessful();
        $this->assertDatabaseCount(CabinetNotification::class, 2);
        $this->assertCount(1, $this->outbox()->messages());
    }

    public function test_employer_matches_only_visible_candidates_inside_the_current_company_and_never_discloses_the_person_in_mail(): void
    {
        config(['mail.default' => 'array']);
        $this->freezeSecond();
        $path = $this->path();
        $employer = $this->employer();
        $other = $this->employer();
        Sanctum::actingAs($employer);
        $this->patchJson(self::OWNER, ['search_digest' => 'weekly'])->assertOk()->assertJsonPath('data.search_digest', 'weekly');
        $filters = ['specialization_id' => $path['specialization_id'], 'profession_code' => 'developer'];
        $this->postJson('/api/v1/employer/saved-searches', ['name' => 'Confidential', 'filters' => $filters])->assertCreated();
        $this->travel(1)->minute();
        $candidate = $this->seeker();
        Sanctum::actingAs($candidate);
        $this->patchJson('/api/v1/candidate/profile', $filters)->assertOk();
        $this->patchJson('/api/v1/candidate/privacy', ['profile_audience' => 'private'])->assertOk();
        $this->travel(1)->minute();
        $this->artisan('jobboard:search-digests --send')->assertSuccessful();
        $this->assertCount(0, $this->outbox()->messages());

        $this->patchJson('/api/v1/candidate/privacy', ['profile_audience' => 'public'])->assertOk();
        $this->artisan('jobboard:search-digests --send')->assertSuccessful();
        $messages = $this->outbox()->messages();
        $this->assertCount(1, $messages);
        $message = $messages->first()->getOriginalMessage();
        $this->assertSame($employer->email, $message->getTo()[0]->getAddress());
        $this->assertStringContainsString('/employer/saved-searches/_/company_id/'.$employer->company->id, $message->getHtmlBody());
        $this->assertStringNotContainsString($candidate->name, $message->getHtmlBody());
        $this->assertStringNotContainsString($candidate->email, $message->getHtmlBody());
        $this->assertDatabaseHas(CabinetNotification::class, ['company_id' => $employer->company->id, 'user_id' => $employer->id, 'category' => 'saved_searches']);
        $employer->resumeAlerts()->update(['company_id' => $other->company->id]);
        $this->travel(8)->days();
        $this->patchJson('/api/v1/candidate/profile', ['headline' => 'Updated profile'])->assertOk();
        $this->travel(1)->minute();
        $this->artisan('jobboard:search-digests --send')->assertSuccessful();
        $this->assertDatabaseCount(CabinetNotification::class, 1);
        $this->assertCount(1, $this->outbox()->messages());
    }

    public function test_subscription_never_follows_the_account_to_a_different_address_and_delivery_requires_transport_acceptance(): void
    {
        config(['mail.default' => 'array']);
        $this->freezeSecond();
        $path = $this->path();
        $candidate = $this->seeker();
        Sanctum::actingAs($candidate);
        $this->postJson('/api/v1/candidate/saved-searches', ['title' => 'Private search'] + $path)->assertCreated();
        $this->patchJson(self::SEEKER, ['in_app' => ['saved_searches' => false], 'search_digest' => 'daily'])->assertOk();
        $this->travel(2)->minutes();
        $this->publish($path);
        $candidate->forceFill(['email' => 'other-address@example.test', 'email_verified_at' => now()])->save();
        $this->travel(1)->minute();
        $this->getJson(self::SEEKER)->assertOk()->assertJsonPath('data.search_digest', 'off');
        $this->artisan('jobboard:search-digests --send')->assertSuccessful();
        $this->assertCount(0, $this->outbox()->messages());
        $this->patchJson(self::SEEKER, ['search_digest' => 'daily'])->assertOk()->assertJsonPath('data.search_digest', 'daily');
        $this->travel(1)->minute();
        $this->artisan('jobboard:search-digests --send')->assertSuccessful();
        $this->assertCount(0, $this->outbox()->messages());
        $this->publish($path);
        $this->travel(1)->minute();
        Event::listen(MessageSending::class, static function (): ?bool {
            static $first = true;
            if ($first) {
                $first = false;

                return false;
            }

            return null;
        });
        $this->artisan('jobboard:search-digests --send')->expectsOutput('{"dry_run":false,"in_app":0,"email":0}')->assertSuccessful();
        $this->assertDatabaseCount(SavedSearchDelivery::class, 0);
        $this->artisan('jobboard:search-digests --send')->assertSuccessful();
        $this->artisan('jobboard:search-digests --send')->assertSuccessful();
        $messages = $this->outbox()->messages();
        $this->assertCount(1, $messages);
        $this->assertSame($candidate->email, $messages->first()->getOriginalMessage()->getTo()[0]->getAddress());
        $this->assertNotNull(SavedSearchDelivery::query()->sole()->email_until);
    }

    public function test_default_preferences_and_unverified_deleted_or_blocked_accounts_cannot_receive_an_email(): void
    {
        config(['mail.default' => 'array']);
        $path = $this->path();
        foreach ([[], ['email_verified_at' => null], ['account_deleted_at' => now()], ['blocked_at' => now()]] as $attrs) {
            $candidate = $this->seeker($attrs);
            $candidate->settings()->create(['data' => ['notification_in_app' => ['saved_searches' => false],
                ...($attrs === [] ? [] : ['search_digest' => 'daily', 'search_digest_since' => now()->timestamp])]]);
            $candidate->savedSearches()->create(['title' => 'Subscription', 'filters' => $path, 'search_kind' => 'jobs']);
        }
        $this->travel(2)->minutes();
        $this->publish($path);
        $this->travel(1)->minute();
        $this->artisan('jobboard:search-digests --send')->assertSuccessful();
        $this->assertCount(0, $this->outbox()->messages());
        $this->assertDatabaseCount(CabinetNotification::class, 0);
    }
}
