<?php

namespace Tests\Feature;

use App\Enums\JobOffers\OfferStatus;
use App\Models\Applications\Application;
use App\Models\Notifications\CabinetNotification;
use App\Services\JobOffers\OfferLifecycle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class JobOfferLanguageTest extends TestCase
{
    use RefreshDatabase;

    public function test_offer_notification_uses_the_recipient_language_without_changing_the_request_locale(): void
    {
        $candidate = $this->seeker(['preferred_locale' => 'lt']);
        $application = Application::factory()->for($candidate)->create();
        $offers = $this->app->make(OfferLifecycle::class);
        $this->app->setLocale('en');

        $offers->notify($application, OfferStatus::Sent);
        $offers->notify($application, OfferStatus::Withdrawn);

        $this->assertSame(
            ['Naujas darbo pasiūlymas', 'Darbo pasiūlymas atšauktas'],
            CabinetNotification::query()->where('user_id', $candidate->id)->orderBy('id')->pluck('title')->all(),
        );
        $this->assertSame('en', $this->app->getLocale());
    }
}
