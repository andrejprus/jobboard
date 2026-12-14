<?php

namespace Tests\Feature\Content;

use App\Enums\Identity\AdminLevel;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Support\PageAddress;
use App\Support\PublicPage;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PageBreadcrumbsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_public_pages_and_auth_forms_have_a_single_localized_trail_before_javascript(): void
    {
        $this->assertSame('Home', trim($this->trail('/?lang=en', [])->textContent));
        foreach (['jobs', 'companies', 'job-categories', 'job-locations', 'about', 'contact', 'privacy',
            'mobile-app', 'help', 'register', 'login', 'verify-email', 'company-invitation', 'admin'] as $path) {
            $this->trail('/'.$path.'?lang=en', ['/?lang=en']);
        }
        foreach (['register/candidate' => 'register', 'register/employer' => 'register', 'forgot-password' => 'login',
            'jobs-in-europe' => 'jobs', 'faq' => 'help', 'report-content' => 'help'] as $path => $parent) {
            $this->trail('/'.$path.'?lang=lt', ['/?lang=lt', '/'.$parent.'?lang=lt']);
        }
        $history = $this->trail('/changelog?lang=en', ['/?lang=en']);
        $this->assertSame('lt', $history->querySelector('[aria-current="page"]')->getAttribute('lang'));
        $token = str_repeat('b', 64);
        $trail = $this->trail('/reset-password/'.$token.'?lang=en', ['/?lang=en', '/login?lang=en']);
        $this->assertStringNotContainsString($token, $trail->textContent);
    }

    public function test_missing_and_retired_pages_have_a_decorated_link_back_home(): void
    {
        foreach (['/pwa/jobs', '/pwa/offline', '/missing-breadcrumb-page'] as $path) {
            $this->trail($path.'?lang=en', ['/?lang=en'], 404);
        }
    }

    public function test_city_trail_uses_the_localized_hierarchy_and_the_country_flag(): void
    {
        $region = $this->geographicRegion('LT', 'LT-VL', 'Vilniaus apskritis');
        $city = $this->geographicCity($region, 'Vilnius');
        $trail = $this->trail('/job-locations/cities/'.$city->id.'?lang=en', [
            '/?lang=en', '/job-locations?lang=en', '/job-locations/countries/'.$region->country_id.'?lang=en', '/job-locations/regions/'.$region->id.'?lang=en',
        ]);
        $this->assertStringContainsString('Jobs by location', $trail->textContent);
        $this->assertSame('Vilnius', trim($trail->querySelector('[aria-current="page"]')->textContent));
        $country = $trail->querySelector('li:nth-child(3) a');
        if ($flag = PublicPage::countryFlag('LT')) {
            $this->assertSame($flag, $country->querySelector('img[alt=""]')?->getAttribute('src'));
        } else {
            $this->assertNotNull($country->querySelector('svg > *'));
        }
    }

    public function test_company_details_include_home_and_keep_the_same_labels_as_the_structured_trail(): void
    {
        $company = Company::factory()->create(['name' => 'Lake & Forest']);
        JobListing::factory()->published()->for($company)->create();
        $trail = $this->trail('/companies/'.$company->slug.'?lang=en', ['/?lang=en', '/companies?lang=en']);
        $this->assertSame($company->name, trim($trail->querySelector('[aria-current="page"]')->textContent));
        $schema = $trail->ownerDocument->querySelector('script[type="application/ld+json"]');
        $graph = json_decode($schema->textContent, true, flags: JSON_THROW_ON_ERROR)['@graph'];
        $list = collect($graph)->sole('@type', 'BreadcrumbList');
        $labels = array_map(static fn (Element $item): string => trim($item->textContent), iterator_to_array($trail->querySelectorAll('li')));
        $this->assertSame($labels, array_column($list['itemListElement'], 'name'));
    }

    public function test_workspaces_reuse_only_authorized_parents_and_the_validated_company_and_language(): void
    {
        $this->actingAs($this->seeker());
        $this->trail('/candidate/saved-searches/matches?lang=en', ['/?lang=en', '/candidate?lang=en', '/candidate/saved-searches?lang=en']);
        $this->trail('/candidate?lang=en', ['/?lang=en']);
        $this->trail('/account/sessions?lang=en', ['/?lang=en']);
        $this->trail('/admin/users?lang=en', ['/?lang=en']);

        $owner = $this->employer();
        $this->actingAs($owner);
        $query = '?lang=en&company_id='.$owner->company->id;
        $this->trail('/employer/jobs/new'.$query, ['/?lang=en', '/employer'.$query, '/employer/jobs'.$query]);
        $this->trail('/employer/jobs/new?lang=en&company_id='.$this->employer()->company->id, ['/?lang=en']);

        $this->actingAs($this->admin(AdminLevel::Translator));
        $this->trail('/admin/translations?lang=en', ['/?lang=en']);
        $this->actingAs($this->admin());
        $this->trail('/admin/users?lang=en', ['/?lang=en', '/admin?lang=en']);
    }

    public function test_each_workspace_menu_link_renders_a_complete_trail_in_the_first_html(): void
    {
        foreach (['candidate' => $this->seeker(), 'admin' => $this->admin(), 'employer' => $this->employer()] as $area => $user) {
            $this->actingAs($user);
            $dashboard = '/'.$area.'?lang=en';
            $root = $this->trail($dashboard, ['/?lang=en']);
            $menu = $root->ownerDocument->querySelectorAll('#workspace-page-content nav:not(.ui-breadcrumbs) a[href]');
            $this->assertGreaterThan(0, $menu->length);
            foreach ($menu as $link) {
                $path = PageAddress::decode($link->getAttribute('href'));
                if ($path === $dashboard) {
                    continue;
                }
                $parents = ['/?lang=en', $dashboard];
                $parent = match (parse_url($path, PHP_URL_PATH)) {
                    '/candidate/saved-searches/matches', '/employer/alerts' => 'saved-searches',
                    '/employer/jobs/new', '/employer/jobs/drafts' => 'jobs',
                    '/employer/candidates/compare' => 'candidates',
                    default => null,
                };
                if ($parent) {
                    $parents[] = '/'.$area.'/'.$parent.'?lang=en';
                }
                $this->trail($path, $parents);
            }
        }
    }

    /** @param list<string> $parents */
    private function trail(string $path, array $parents, int $status = 200): Element
    {
        $html = $this->get($path, ['Accept-Language' => 'en'])->assertStatus($status)->getContent();
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
        $this->assertSame(1, $document->querySelectorAll('.ui-breadcrumbs')->length, $path);
        $trail = $document->querySelector('main nav.ui-breadcrumbs');
        $this->assertNotNull($trail, $path);
        $this->assertNotEmpty($trail->getAttribute('aria-label'), $path);
        $this->assertSame(1, $trail->querySelectorAll('[aria-current]')->length, $path);
        $this->assertNotNull($trail->querySelector('ol > li:last-child > span[aria-current="page"]'), $path);
        $items = $trail->querySelectorAll('ol > li');
        $this->assertSame(count($parents) + 1, $items->length, $path);
        foreach ($items as $index => $item) {
            $node = $item->querySelector(isset($parents[$index]) ? 'a[href]' : 'span');
            $this->assertNotNull($node, $path);
            $this->assertNotSame('', trim($node->textContent), $path);
            $this->assertNotNull($node->querySelector('svg[aria-hidden="true"] > *, img[alt=""][src]'), $path);
            if (isset($parents[$index])) {
                $uri = parse_url($node->getAttribute('href'));
                $query = isset($uri['query']) ? '?'.$uri['query'] : '';
                $this->assertSame(PageAddress::encode($parents[$index]), ($uri['path'] ?? '/').$query, $path);
            }
        }

        return $trail;
    }
}
