<?php

namespace Tests\Feature\Navigation;

use App\Support\PageAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

final class PageAddressTest extends TestCase
{
    use RefreshDatabase;

    public function test_continuation_search_and_pagination_reach_the_original_page_routes(): void
    {
        $this->withoutVite();
        $this->get('/email/verify/next/candidate/onboarding')->assertOk();
        self::assertTrue(request()->routeIs('web.workspace'));
        self::assertSame('verify', request()->route('path'));
        self::assertSame('/candidate/onboarding', request()->query('next'));

        $this->get('/jobs/_/country_code/SE/page/1/lang/lt')->assertOk()->assertHeader('Content-Language', 'lt');
        self::assertTrue(request()->routeIs('web.public.jobs'));
        self::assertSame(['country_code' => 'SE', 'page' => '1', 'lang' => 'lt'], request()->query());
        $this->get('/jobs/_/page/2')->assertNotFound();
        self::assertSame('2', request()->query('page'));
        $this->get('/jobs/unknown-posting/_/action/apply')->assertNotFound();
        self::assertTrue(request()->routeIs('web.jobs.show'));
        self::assertSame('unknown-posting', request()->route('slug'));
        self::assertSame('apply', request()->query('action'));

        foreach (['/about?lang=lt', '/about/_/lang/lt'] as $address) {
            $this->get($address)->assertOk()->assertHeader('Content-Language', 'lt');
            self::assertSame('/about', request()->getPathInfo());
        }

        $this->head('/account/security/_/lang/en')->assertOk()->assertHeader('Content-Language', 'en');
        $this->get('/account/security/_/ids%5B%5D/2/ids%5B%5D/5?lang=lt')->assertOk()->assertHeader('Content-Language', 'lt');
        self::assertSame(['2', '5'], request()->query('ids'));
        self::assertSame('/account/security?ids%5B%5D=2&ids%5B%5D=5&lang=lt', request()->getRequestUri());
    }

    public function test_supported_addresses_are_reversible_without_reordering_or_merging_filters(): void
    {
        foreach ([
            '/email/verify?next=%2Fcandidate%2Fonboarding' => '/email/verify/next/candidate/onboarding',
            '/login?redirect=%2Fadmin' => '/login/redirect/admin',
            '/login?redirect=%2Fjobs%3Fpage%3D2' => '/login/_/redirect/~2Fjobs%3Fpage%3D2',
            '/?lang=lt' => '/_/lang/lt',
            '/jobs?field%5B%5D=1&q=%C3%A9%20%2B%2F%5C%3F%3D%26%25~&field%5B%5D=2' => '/jobs/_/field%5B%5D/1/q/%C3%A9%20%2B~2F~5C%3F%3D%26%25~7E/field%5B%5D/2',
            '/jobs?q=.&q=..&q=&q=_&q=~2F' => '/jobs/_/q/~2E/q/~2E~2E/q/~/q/_/q/~7E2F',
            '/jobs?q=a.b%3Fc#results' => '/jobs/_/q/a.b%3Fc#results',
            config('app.url').'/jobs?page=2' => config('app.url').'/jobs/_/page/2',
        ] as $internal => $external) {
            self::assertSame($external, PageAddress::encode($internal));
            self::assertSame($internal, PageAddress::decode($external));
            self::assertSame($external, PageAddress::encode($external));
        }

        self::assertSame('/jobs/_/q/new%20job', PageAddress::encode('/jobs?q=new+job'));
        self::assertSame('/jobs', PageAddress::encode('/jobs?'));
        self::assertSame('/jobs/_/id/0/flag/~', PageAddress::encode('/jobs?id=0&&flag&'));
        self::assertSame('/jobs/_/page/2/lang/en', PageAddress::encode('/jobs/_/page/2?lang=en'));
        self::assertSame('/email/verify/next/candidate/onboarding', PageAddress::encode('/email/verify?next=/candidate/onboarding'));
    }

    public function test_external_resources_api_and_invalid_parameters_are_not_rewritten(): void
    {
        foreach (['https://other.invalid/jobs', 'https://other.invalid@localhost/jobs', '//other.invalid/jobs',
            '/api/v1/public/jobs', '/sanctum/csrf-cookie', '/build/assets/client.js', '/mobile-app/download',
            '/sitemap.xml', '/theme.css', '/pwa/logo.svg', '/storage/private'] as $path) {
            self::assertSame($path.'?page=2', PageAddress::encode($path.'?page=2'));
            self::assertSame($path.'/_/page/2', PageAddress::decode($path.'/_/page/2'));
        }

        foreach (['/login/next//other.invalid', '/email/verify/next/../admin', '/jobs/_/page',
            '/jobs/_/q/%2F', '/jobs/_/q/~F0', '/jobs/_/q/%00', '/jobs/_/__proto__/a', '/jobs/_//empty'] as $path) {
            self::assertSame($path, PageAddress::decode($path));
        }
    }

    public function test_new_and_existing_relative_signatures_require_integrity_and_expiry(): void
    {
        $this->withoutVite();
        $user = $this->seeker(['email_verified_at' => null]);
        $legacy = URL::temporarySignedRoute('verification.verify', now()->addMinute(), [
            'id' => $user->getKey(), 'hash' => sha1($user->getEmailForVerification()),
        ], absolute: false);
        $path = PageAddress::encode($legacy);
        self::assertStringContainsString('/_/expires/', $path);
        self::assertStringNotContainsString('?', $path);
        self::assertSame($legacy, PageAddress::decode($path));

        $this->get($path.'/extra/1')->assertForbidden();
        $this->get($path.'?extra=1')->assertForbidden();
        $this->get($path.'&changed=1')->assertForbidden();
        $this->get(str_replace('/signature/', '/signature/f', $path))->assertForbidden();
        $this->get(str_replace('/expires/', '/expires/1', $path))->assertForbidden();
        self::assertFalse($user->refresh()->hasVerifiedEmail());

        $this->get($path)->assertRedirect('/email/verified')->assertSessionHas('identity_email_verified', true);
        self::assertTrue($user->refresh()->hasVerifiedEmail());
        $this->get($legacy)->assertRedirect('/email/verified');

        $this->travel(2)->minutes();
        $this->get($legacy)->assertForbidden();
        $this->get($path)->assertForbidden();
    }
}
