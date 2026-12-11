<?php

namespace Tests\Feature\Seo;

use App\Models\Companies\Company;
use App\Models\Localization\ManagedLocale;
use App\Models\Localization\TranslationVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PublicCompanyContactTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_initial_html_has_translated_fields_map_and_only_public_contacts(): void
    {
        $this->withoutVite();
        $company = Company::factory()->create(['slug' => 'public-employer', 'description' => 'Employers and offices.', 'website' => 'https://company.example']);
        $profile = $company->publicProfile()->create([
            'public_address' => 'Meeting square', 'postal_code' => '01143', 'public_email' => 'hello@company.example', 'public_phone' => '+1 202 555 0122',
            'office_latitude' => 54.6858, 'office_longitude' => 25.2878,
            'office_hours' => 'Open on Mondays.', 'arrival_instructions' => 'Meet beside the fountain.', 'accessibility_info' => 'There is a lift.',
            'products_services' => 'We design recording equipment.', 'careers_url' => 'https://careers.example/openings',
            'linkedin_url' => 'javascript:dangerous()', 'social_links' => ['https://social.example/team', 'data:text/html,unsafe'],
            'office_address' => 'Private office', 'legal_address' => 'Private registered address',
            'phone' => '+1 202 555 0199', 'email' => 'private@company.example', 'registration_number' => 'Internal registration reference',
        ]);
        $path = '/companies/public-employer?tab=contact&lang=lt';
        $response = $this->get($path)->assertOk()
            ->assertSeeText('Employers and offices.')
            ->assertSeeText('Meeting square 01143')->assertSeeText('Open on Mondays.')->assertSeeText('Meet beside the fountain.')
            ->assertSeeText('There is a lift.')->assertSeeText('We design recording equipment.')
            ->assertSee('href="mailto:hello@company.example"', false)->assertSee('href="tel:+12025550122"', false)
            ->assertSee('href="https://careers.example/openings"', false)->assertSee('href="https://social.example/team"', false)
            ->assertSee('https://www.openstreetmap.org/?mlat=54.6858&amp;mlon=25.2878#map=17/54.6858/25.2878', false);
        foreach (['Private office', 'Private registered address', '+1 202 555 0199', 'private@company.example', 'Internal registration reference', 'javascript:dangerous', 'data:text/html,unsafe'] as $private) {
            $response->assertDontSee($private);
        }
        $labels = json_decode(file_get_contents(resource_path('js/localization/locales/lt.json')), true, flags: JSON_THROW_ON_ERROR);
        foreach (['company.public.field.office_hours', 'company.public.field.products_services', 'company.public.openMap'] as $key) {
            $response->assertSeeText($labels[$key]);
        }

        $profile->update(['office_longitude' => null, 'public_address' => null, 'public_email' => null, 'public_phone' => null]);
        $this->get($path)->assertOk()->assertDontSee('www.openstreetmap.org')->assertDontSee('Private office')
            ->assertDontSee('01143')->assertDontSee('mailto:hello@company.example')->assertDontSee('+1 202 555 0199');
    }

    public function test_html_and_vue_use_the_same_published_office_labels_and_configured_fallbacks(): void
    {
        $this->withoutVite();
        $company = Company::factory()->create(['slug' => 'translated-employer']);
        $company->publicProfile()->create(['office_hours' => '9–16']);
        $key = 'company.public.field.office_hours';
        $translation = 'Kada galima atvykti';
        TranslationVersion::query()->create(['locale' => 'lt', 'version' => 1, 'entries' => (object) [$key => $translation]]);
        ManagedLocale::query()->forceCreate(['code' => 'zz', 'name' => 'Custom locale', 'active' => true, 'fallback_locale' => 'lt']);
        foreach (['lt', 'zz'] as $locale) {
            $this->getJson('/api/v1/public/translations/'.$locale.'?groups[]=company')->assertOk()
                ->assertJsonFragment([$key => $translation]);
            $this->get('/companies/'.$company->slug.'?lang='.$locale)->assertOk()->assertSeeText($translation);
        }

        ManagedLocale::query()->update(['active' => false]);
        app()->setLocale('en');
        $this->get('/companies/'.$company->slug)->assertOk()->assertSeeText('Office hours')->assertDontSeeText($translation);
    }
}
