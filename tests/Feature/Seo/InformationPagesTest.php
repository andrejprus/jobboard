<?php

namespace Tests\Feature\Seo;

use App\Services\ContentManagement\AndroidRelease;
use App\Support\PageAddress;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class InformationPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_and_public_pages_share_the_first_html_navigation(): void
    {
        $this->withoutVite();
        $links = function (string $path): array {
            $html = $this->get($path.'?lang=en')->assertOk()->getContent();
            $document = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
            $header = $document->querySelector('header .public-navigation');
            $this->assertNotNull($header);
            $this->assertNotNull($header->querySelector('a[href="/login/_/lang/en"]'));
            $this->assertNotNull($header->querySelector('a[href="/register/_/lang/en"]'));
            $menu = [];
            foreach ($header->querySelectorAll('.public-navigation-tabs a') as $link) {
                $this->assertNotNull($link->querySelector('svg > *'));
                $menu[$link->getAttribute('href')] = trim($link->textContent);
            }

            return $menu;
        };
        $about = $links('/about');
        $this->assertSame(['/_/lang/en', '/jobs/_/lang/en', '/job-locations/_/lang/en', '/companies/_/lang/en', '/about/_/lang/en', '/contact/_/lang/en'], array_keys($about));
        foreach (['/register', '/register/candidate', '/register/employer', '/login', '/forgot-password', '/faq'] as $path) {
            $this->assertSame($about, $links($path));
        }

        Sanctum::actingAs($this->admin());
        $this->patchJson('/api/v1/admin/settings', [
            'public_header_order' => ['jobs', 'locations', 'contact', 'home', 'companies', 'about'],
            'public_header_hidden' => ['contact'],
            'ui_company_navigation' => false,
        ])->assertOk();
        Auth::forgetGuards();
        Auth::shouldUse('web');

        $updated = $links('/about');
        $this->assertSame(['/jobs/_/lang/en', '/job-locations/_/lang/en', '/_/lang/en', '/about/_/lang/en'], array_keys($updated));
        $this->assertSame($updated, $links('/register'));
    }

    public function test_registration_choices_keep_the_return_address_without_javascript(): void
    {
        $this->withoutVite();
        $response = $this->get('/register?lang=en&redirect=%2Fjobs%2Fexample')->assertOk();
        $page = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR, 'UTF-8');
        $this->assertSame(2, $page->querySelectorAll('main .registration-option')->length);
        foreach (['/login', '/register/candidate', '/register/employer'] as $path) {
            $link = $page->querySelector('main a[href^="'.$path.'/_/"]');
            $this->assertNotNull($link);
            parse_str(parse_url(PageAddress::decode($link->getAttribute('href')), PHP_URL_QUERY), $query);
            $this->assertSame('en', $query['lang']);
            $this->assertSame('/jobs/example', $query['redirect']);
        }
        $this->assertSame('View all questions and answers', trim($page->querySelector('main a[href="/faq/_/lang/en"]')->textContent));
        $this->get('/register?lang=en&redirect=%2F%2Fexample.org')->assertOk()->assertDontSee('redirect=', false)->assertDontSee('/redirect/', false);
    }

    public function test_document_directory_and_contact_topic_are_available_without_javascript(): void
    {
        $this->withoutVite();
        $topics = ['privacy' => 'privacy', 'terms' => 'general', 'cookies' => 'privacy', 'accessibility' => 'accessibility'];
        foreach ($topics as $slug => $category) {
            $html = $this->get('/'.$slug.'?lang=en')->assertOk()->getContent();
            $document = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
            $this->assertNotNull($document->querySelector('main .policy-banner h1[lang="en"]'));
            $this->assertNotNull($document->querySelector('.policy-banner a[href="/contact/_/category/'.$category.'/lang/en"] svg > *'));
            $this->assertNotEmpty(trim($document->querySelector('.policy-reader')->textContent));
            $this->assertSame(1, $document->querySelectorAll('.policy-directory a[aria-current="page"]')->length);
            foreach (array_keys($topics) as $page) {
                $link = $document->querySelector('.policy-directory a[href="/'.$page.'/_/lang/en"]');
                $this->assertNotNull($link?->querySelector('svg > *'));
                $this->assertSame($slug === $page, $link->hasAttribute('aria-current'));
            }
        }
    }

    public function test_information_pages_name_the_portal_in_the_first_html(): void
    {
        $this->withoutVite();
        config(['app.name' => 'Fixture Portal']);

        $this->get('/about?lang=en')->assertOk()->assertSee('On Fixture Portal,')->assertSee('Who makes the decision?')->assertDontSee('placeholder')->assertDontSee('{appName}', false);
        $this->get('/contact?lang=en')->assertOk()->assertDontSee('{appName}', false);
        $this->get('/faq?lang=en')->assertOk()->assertSee('on Fixture Portal.')->assertDontSee('{appName}', false);
        $this->get('/terms?lang=en')->assertOk()->assertSee('Use Fixture Portal to search for work')->assertDontSee('{appName}', false);
    }

    public function test_changelog_links_and_entries_follow_the_requested_tab_and_day_without_javascript(): void
    {
        $this->withoutVite();
        $archiveByDate = static function (string $file): array {
            $days = json_decode(file_get_contents(resource_path('js/modules/public/content/'.$file)), true, flags: JSON_THROW_ON_ERROR);

            return array_column($days, 'sections', 'date');
        };
        $website = $archiveByDate('changelog.lt.json');
        $mobile = $archiveByDate('changelog.mobile.lt.json');

        foreach ([
            ['', 'Svetainė', $website, array_key_first($website)],
            ['&tab=mobile', 'Mobilioji programėlė', $mobile, array_key_first($mobile)],
            ['&tab=mobile&date=2026-12-13', 'Mobilioji programėlė', $mobile, '2026-12-13'],
            ['&tab=unknown&date=2026-12-13', 'Svetainė', $website, '2026-12-13'],
            ['&tab=mobile&date=invalid', 'Mobilioji programėlė', $mobile, array_key_first($mobile)],
        ] as [$query, $active, $archive, $date]) {
            $html = $this->get('/changelog?lang=en'.$query)->assertOk()->getContent();
            $page = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
            $this->assertSame('lt', $page->querySelector('main')->getAttribute('lang'));
            $this->assertSame($date, $page->querySelector('main time')->getAttribute('datetime'));
            $links = [];
            foreach ($page->querySelectorAll('main .changelog-switch a') as $link) {
                $this->assertNotNull($link->querySelector('svg > *'));
                $title = trim($link->textContent);
                $this->assertSame($title === $active, $link->getAttribute('aria-current') === 'page');
                $links[$title] = $link->getAttribute('href');
            }
            $this->assertSame(['Svetainė' => '/changelog/_/lang/en', 'Mobilioji programėlė' => '/changelog/_/tab/mobile/lang/en'], $links);
            $this->assertCount($active === 'Svetainė' ? count($archive[$date]) : 0, $page->querySelectorAll('main .changelog-topic h2'));
            $rows = $page->querySelectorAll('main .changelog-entries li');
            $entries = array_merge(...array_values($archive[$date]));
            $this->assertNotEmpty($entries);
            $this->assertSame(count($entries), $rows->length);
            foreach ($entries as $index => $entry) {
                $this->assertSame(str_replace('{appName}', config('app.name'), $entry['text']), trim($rows->item($index)->textContent));
            }
        }
    }

    public function test_faq_categories_and_registration_links_are_present_before_javascript(): void
    {
        $this->withoutVite();
        $topics = json_decode(file_get_contents(resource_path('js/modules/public/content/faq-topics.json')), true, flags: JSON_THROW_ON_ERROR);
        $messages = json_decode(file_get_contents(resource_path('js/localization/locales/en.json')), true, flags: JSON_THROW_ON_ERROR);

        $page = $this->get('/faq?lang=en')->assertOk();
        foreach (array_keys($topics) as $key) {
            $page->assertSee($messages['faq.categories.'.$key]);
        }
        $page->assertSee($messages['auth.registration.marketingQuestion'])->assertSee($messages['faq.entries.faqSearch.answer']);
        foreach (['candidate', 'employer'] as $role) {
            $this->get('/register/'.$role.'?lang=en')->assertOk()
                ->assertSee('href="/faq/_/lang/en"', false)->assertSee($messages['public.faq.all']);
        }
    }

    public function test_mobile_app_page_has_server_content_without_offering_a_download(): void
    {
        $this->withoutVite();
        config(['app.name' => 'Fixture Portal']);

        app()->instance(AndroidRelease::class, new AndroidRelease(storage_path('framework/testing/no-apk')));
        $this->get('/mobile-app?lang=en')->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, follow')
            ->assertSee('id="public-page-content"', false)
            ->assertSee('Fixture Portal on Android')
            ->assertSee('changes to the website appear in the app')
            ->assertSee('Search for jobs')
            ->assertSee('APK is being prepared')
            ->assertSee('href="/jobs/_/lang/en"', false)
            ->assertDontSee('.apk', false)
            ->assertDontSee('rel="canonical"', false)
            ->assertDontSee('{appName}', false);
        $this->get('/mobile-app?lang=lt')->assertOk()->assertSee('Fixture Portal „Android“ telefone');
    }

    public function test_mobile_app_server_page_lists_every_feature_of_the_vue_page(): void
    {
        $this->withoutVite();
        $source = file_get_contents(resource_path('js/modules/public/content/appFeatures.ts'));
        preg_match_all("/(?:titleKey|descriptionKey): '([^']+)'/", $source, $keys);
        $english = json_decode(file_get_contents(resource_path('js/localization/locales/en.json')), true, flags: JSON_THROW_ON_ERROR);

        $response = $this->get('/mobile-app?lang=en')->assertOk();
        $this->assertNotEmpty($keys[1]);
        foreach ($keys[1] as $key) {
            $response->assertSee($english[$key]);
        }
    }

    public function test_download_requires_an_intact_release_and_matching_manifest(): void
    {
        $this->withoutVite();
        $folder = sys_get_temp_dir().'/android-'.bin2hex(random_bytes(10));
        mkdir($folder, 0700);
        $release = new AndroidRelease($folder);
        app()->instance(AndroidRelease::class, $release);
        $bytes = 'Synthetic package';
        try {
            file_put_contents($release->path(), $bytes);
            $this->get('/mobile-app/download')->assertNotFound();
            $publish = static fn (string $version) => file_put_contents($folder.'/release.json', json_encode([
                'version' => $version, 'bytes' => strlen($bytes), 'sha256' => hash('sha256', $bytes),
            ], JSON_THROW_ON_ERROR));
            foreach (['1.2.3', '1.10', '1', '01.1'] as $invalid) {
                $publish($invalid);
                $this->get('/mobile-app/download')->assertNotFound();
            }
            $publish('1.9');
            $this->get('/mobile-app/download')->assertDownload('JobBoard-1.9.apk');
            $publish('2.0');
            $this->get('/mobile-app?lang=en')->assertOk()->assertSee('Download APK')
                ->assertSee('href="/mobile-app/download"', false)
                ->assertDontSee(hash('sha256', $bytes))
                ->assertDontSee('data-sha256')
                ->assertDontSee('SHA-256');
            $this->get('/mobile-app/download')->assertDownload('JobBoard-2.0.apk')
                ->assertHeader('Content-Type', 'application/vnd.android.package-archive');
            file_put_contents($release->path(), strrev($bytes));
            $this->get('/mobile-app/download')->assertNotFound();
            $this->get('/mobile-app?lang=en')->assertDontSee('href="/mobile-app/download"', false);
        } finally {
            @unlink($release->path());
            @unlink($folder.'/release.json');
            rmdir($folder);
        }
    }

    public function test_guest_pages_render_real_localized_content_and_keep_accounts_private(): void
    {
        $this->withoutVite();
        foreach (['login', 'register', 'register/candidate', 'register/employer', 'forgot-password', 'candidate', 'admin', 'employer', 'help', 'report-content', 'changelog'] as $path) {
            $this->get('/'.$path.'?lang=lt')->assertOk()->assertHeader('Content-Language', 'lt')
                ->assertSee('id="portal-page-content"', false)->assertSee('href="/jobs/_/lang/lt"', false)
                ->assertDontSee('id="workspace-page-content"', false)->assertDontSee('startup-skeleton')
                ->assertSee('noindex, nofollow');
        }
        $this->get('/forgot-password?lang=lt')->assertOk()
            ->assertSee('href="/login/_/lang/lt"', false)
            ->assertDontSee('href="/forgot-password/_/lang/lt"', false);
        $this->get('/changelog')->assertSee('Pakeitimų istorija');
    }
}
