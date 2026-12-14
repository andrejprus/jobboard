<?php

namespace Tests\Feature\Account;

use App\Models\ContentManagement\EditorialPublication;
use App\Models\Localization\ManagedLocale;
use App\Models\Users\User;
use App\Support\PageAddress;
use Carbon\CarbonImmutable;
use Dom\HTMLDocument;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

final class ActivationMailTest extends TestCase
{
    use RefreshDatabase;

    private const PREFIX = '/api/v1/account';

    private const AUTH = '/api/v1/auth';

    private ArrayTransport $outbox;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['mail.verification_mailer' => null]);
        $transport = Mail::mailer()->getSymfonyTransport();
        self::assertInstanceOf(ArrayTransport::class, $transport);
        $this->outbox = $transport;
    }

    public static function registrations(): array
    {
        return [
            'candidate' => ['candidate', 'lt', []],
            'employer' => ['employer', 'ru', [
                'company_name' => 'Fixture Works', 'company_country' => 'LT', 'work_email' => 'jobs@fixture-works.example',
            ]],
        ];
    }

    #[DataProvider('registrations')]
    public function test_registration_delivers_a_localized_signed_activation_link_to_the_account_owner(
        string $cabinet, string $locale, array $company,
    ): void {
        $this->withHeaders($this->spaHeaders());
        $response = $this->postJson(self::PREFIX.'/register/'.$cabinet, $this->registration($locale) + $company)
            ->assertCreated()->assertJsonPath('user.cabinet', $cabinet)->assertJsonMissingPath('verification_failed');
        $user = User::query()->findOrFail($response->json('user.id'));
        self::assertFalse($user->hasVerifiedEmail());
        self::assertCount(1, $this->outbox->messages());
        $url = $this->activationUrl($user, $locale);

        $this->postJson(self::PREFIX.'/logout')->assertOk();
        Event::fake([Verified::class]);
        $this->get($url.'&changed=1')->assertForbidden();
        self::assertFalse($user->refresh()->hasVerifiedEmail());
        Event::assertNotDispatched(Verified::class);

        $this->get($url)->assertRedirect('/email/verified')->assertSessionHas('identity_email_verified', true);
        $this->assertGuest('web');
        self::assertTrue($user->refresh()->hasVerifiedEmail());
        $verifiedAt = $user->email_verified_at;
        $this->travel(1)->minute();
        $this->get($url)->assertRedirect('/email/verified');
        self::assertEquals($verifiedAt, $user->refresh()->email_verified_at);
        Event::assertDispatchedTimes(Verified::class, 1);
        $this->actingAs($user)->postJson(self::PREFIX.'/verification/send')->assertOk();
        self::assertCount(1, $this->outbox->messages());
    }

    #[DataProvider('registrations')]
    public function test_browser_registration_and_resend_use_only_the_configured_activation_transport(
        string $cabinet, string $locale, array $company,
    ): void {
        config(['mail.mailers.activation' => ['transport' => 'array'], 'mail.verification_mailer' => 'activation']);
        $transport = Mail::mailer('activation')->getSymfonyTransport();
        self::assertInstanceOf(ArrayTransport::class, $transport);
        $default = $this->outbox;
        $this->outbox = $transport;
        $this->withHeaders($this->spaHeaders());
        $response = $this->postJson(self::AUTH.'/register/'.$cabinet, $this->browserRegistration($locale) + $company)
            ->assertCreated()->assertJsonPath('user.cabinet', $cabinet)->assertJsonMissingPath('verification_failed');
        $user = User::query()->findOrFail($response->json('user.id'));
        self::assertCount(1, $this->outbox->messages());
        $this->activationUrl($user, $locale);
        $this->postJson(self::AUTH.'/verification/send')->assertOk();
        self::assertCount(2, $this->outbox->messages());
        self::assertCount(0, $default->messages());
        $this->get($this->activationUrl($user, $locale))->assertRedirect('/email/verified');
        self::assertTrue($user->refresh()->hasVerifiedEmail());
    }

    #[TestWith(['absent-transport'])]
    #[TestWith(['log'])]
    public function test_failed_delivery_preserves_the_unverified_account_and_allows_retry(string $mailer): void
    {
        config(['mail.verification_mailer' => $mailer]);
        $this->withHeaders($this->spaHeaders());
        $response = $this->postJson(self::AUTH.'/register/candidate', $this->browserRegistration('lt'))
            ->assertCreated()->assertJsonPath('verification_failed', true)->assertDontSee('absent-transport');
        $user = User::query()->findOrFail($response->json('user.id'));
        $this->assertAuthenticatedAs($user, 'web');
        $this->postJson(self::AUTH.'/verification/send')->assertServiceUnavailable()->assertDontSee('absent-transport');
        self::assertCount(0, $this->outbox->messages());
        self::assertFalse($user->refresh()->hasVerifiedEmail());

        config(['mail.verification_mailer' => 'array']);
        $this->postJson(self::AUTH.'/verification/send')->assertOk();
        self::assertCount(1, $this->outbox->messages());
        $this->get($this->activationUrl($user, 'lt'))->assertRedirect('/email/verified');
        self::assertTrue($user->refresh()->hasVerifiedEmail());
    }

    #[TestWith(['blocked_at'])]
    #[TestWith(['account_deleted_at'])]
    public function test_signed_link_cannot_activate_a_disabled_account(string $field): void
    {
        $user = $this->seeker(['email_verified_at' => null, 'preferred_locale' => 'lt']);
        $user->sendEmailVerificationNotification();
        $url = $this->activationUrl($user, 'lt');
        $user->forceFill([$field => now()])->save();
        $this->get($url)->assertForbidden();
        self::assertFalse($user->refresh()->hasVerifiedEmail());
    }

    public function test_activation_renders_both_bodies_in_every_active_language(): void
    {
        $locales = ManagedLocale::query()->where('active', true)->pluck('code');
        self::assertNotEmpty($locales);
        $user = $this->seeker(['email_verified_at' => null]);
        foreach ($locales as $locale) {
            $user->preferred_locale = $locale;
            $this->outbox->flush();
            $user->sendEmailVerificationNotification();
            self::assertCount(1, $this->outbox->messages(), $locale);
            $this->activationUrl($user, $locale);
        }
    }

    public function test_resend_provides_a_fresh_link_after_expiry_and_rejects_an_old_address(): void
    {
        $user = $this->seeker(['email_verified_at' => null, 'preferred_locale' => 'lt']);
        $this->actingAs($user)->withHeaders($this->spaHeaders());
        $this->postJson(self::PREFIX.'/verification/send')->assertOk();
        self::assertCount(1, $this->outbox->messages());
        $expired = $this->activationUrl($user, 'lt');
        $this->travel((int) config('auth.verification.expire', 60) + 1)->minutes();
        $this->get($expired)->assertForbidden();
        self::assertFalse($user->refresh()->hasVerifiedEmail());

        $this->postJson(self::PREFIX.'/verification/send')->assertOk();
        self::assertCount(2, $this->outbox->messages());
        $replacement = $this->activationUrl($user, 'lt');
        self::assertNotSame($expired, $replacement);
        $user->forceFill(['email' => 'changed@example.com'])->save();
        $this->get($replacement)->assertForbidden();
        self::assertFalse($user->refresh()->hasVerifiedEmail());

        $this->postJson(self::PREFIX.'/verification/send')->assertOk();
        self::assertCount(3, $this->outbox->messages());
        $this->get($this->activationUrl($user, 'lt'))->assertRedirect('/email/verified');
        self::assertTrue($user->refresh()->hasVerifiedEmail());
    }

    private function registration(string $locale): array
    {
        return [
            'first_name' => 'Asta', 'last_name' => 'Jonaitė', 'email' => 'Asta@Example.com',
            'password' => 'long secure password', 'password_confirmation' => 'long secure password',
            'preferred_locale' => $locale, 'country_code' => 'LT', 'terms_accepted' => true,
        ];
    }

    private function browserRegistration(string $locale): array
    {
        EditorialPublication::query()->insert([
            'slug' => 'terms', 'locale' => $locale, 'title' => 'Terms', 'body' => 'Registration terms.',
            'published_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $version = $this->getJson('/api/v1/public/content/terms?locale='.$locale)->assertOk()->json('data.version');

        return $this->registration($locale) + ['terms_version' => $version];
    }

    private function activationUrl(User $user, string $locale): string
    {
        $sent = $this->outbox->messages()->last();
        $recipients = $sent->getEnvelope()->getRecipients();
        self::assertCount(1, $recipients);
        self::assertSame($user->email, $recipients[0]->getAddress());
        $mail = $sent->getOriginalMessage();
        self::assertInstanceOf(Email::class, $mail);
        self::assertSame(__('notifications.verify_email.subject', [], $locale), $mail->getSubject());
        $document = HTMLDocument::createFromString($mail->getHtmlBody(), LIBXML_NOERROR, 'UTF-8');
        $text = $mail->getTextBody();
        self::assertIsString($text);
        self::assertSame($locale, $document->documentElement->getAttribute('lang'));
        $action = $document->querySelector('a[href*="/email/verify/"]');
        self::assertNotNull($action);
        self::assertSame(__('notifications.verify_email.action', [], $locale), trim($action->textContent));
        self::assertSame(1, $document->querySelectorAll('a.button')->length);
        self::assertSame(1, $document->querySelectorAll('.mail-identity')->length);
        self::assertSame(1, $document->querySelectorAll('.mail-expiry')->length);
        self::assertSame(0, $document->querySelectorAll('form, input, script')->length);
        $url = $action->getAttribute('href');
        self::assertSame($url, $document->querySelector('.subcopy a')?->getAttribute('href'));
        self::assertStringStartsWith(rtrim(config('app.url'), '/').'/email/verify/'.$user->id.'/', $url);
        self::assertTrue(str_contains($text, $url), 'The plain-text message must include the same signed link as the button.');
        self::assertStringNotContainsString('?', $url);
        self::assertStringNotContainsString('=', $url);
        parse_str(parse_url(PageAddress::decode($url), PHP_URL_QUERY), $query);
        self::assertArrayHasKey('expires', $query);
        $expiry = CarbonImmutable::createFromTimestampUTC($query['expires'])->format('Y-m-d H:i').' UTC';
        foreach ([$text, $document->querySelector('body')->textContent] as $body) {
            self::assertStringContainsString(__('notifications.account.greeting', [], $locale), $body);
            self::assertStringContainsString(__('enums.cabinet.'.$user->cabinet().'.label', [], $locale), $body);
            self::assertStringContainsString(__('notifications.verify_email.expiry', ['time' => $expiry], $locale), $body);
            self::assertStringContainsString(__('notifications.verify_email.unrequested', [], $locale), $body);
        }

        return $url;
    }
}
