<?php

namespace Tests\Feature\Jobs;

use App\Enums\Jobs\PartnerFeed;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\PartnerVacancy;
use App\Models\Jobs\UztVacancy;
use App\Models\Localization\TranslationVersion;
use App\Models\Skills\Skill;
use App\Queries\Jobs\ExternalVacancyLabels;
use App\Queries\Jobs\PartnerSearch;
use App\Queries\Jobs\UztSearch;
use App\Services\JobCategories\ReferenceCatalog;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ExternalVacancyLabelsTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{id:int, registry_id:int} */
    private function entry(string $kind, string $code, string $english, string $russian, ?int $parent = null): array
    {
        $existing = ReferenceEntry::query()->where(['kind' => $kind, 'code' => $code])->first();
        $row = app(ReferenceCatalog::class)->write($kind, $existing->native_id ?? $existing?->id, [
            'name' => $english, 'code' => $code, 'parent_id' => $parent,
            'labels' => ['en' => $english, 'ru' => $russian],
        ]);

        return ['id' => $row->id, 'registry_id' => $row->registry_id];
    }

    public function test_both_feeds_use_the_current_catalog_and_locale_without_modifying_source_text(): void
    {
        $category = $this->entry('categories', 'cargo', 'Transport', 'Транспорт');
        $branch = $this->entry('subcategories', '8332', 'Road haulage', 'Грузоперевозки', $category['registry_id']);
        $profession = $this->entry('professions', '833204', 'Truck driver', 'Водитель грузовика', $branch['id']);
        $position = $this->entry('positions', 'cargo-driver', 'Freight driver', 'Водитель-экспедитор', $profession['id']);
        $skill = $this->entry('skills', 'navigation', 'Navigation', 'Навигация');
        $certificate = $this->entry('certifications', 'qualification', 'Driver training', 'Подготовка водителей');
        $this->entry('employment_types', 'full-time', 'Full time', 'Полная занятость');
        $this->entry('work_formats', 'onsite', 'On site', 'На месте');
        $this->entry('contract_types', 'permanent', 'Permanent contract', 'Бессрочный договор');
        $this->entry('experience_levels', 'junior', 'Entry level', 'Начальный уровень');
        $this->entry('education_levels', 'secondary', 'Secondary school', 'Среднее образование');
        $this->entry('languages', 'sv', 'Swedish', 'Шведский язык');
        $this->entry('benefits', 'insurance', 'Insurance', 'Страховка');

        $facts = [
            'specialization_id' => $position['id'], 'employment_type' => 'full-time', 'work_mode' => 'office',
            'schedule_type' => 'night_shift', 'contract_type' => 'permanent', 'experience_level' => 'junior',
            'education_level' => 'secondary', 'skills' => [$skill['id'], $skill['id']], 'certifications' => [$certificate['id']],
            'languages' => ['sv'], 'benefits' => ['insurance'], 'no_experience' => true, 'internship' => true,
            'relocation' => true, 'visa_sponsorship' => true, 'business_travel_required' => true,
        ];
        $uzt = new UztVacancy(['profession_id' => $profession['id'], 'title' => 'Vairuotojas', 'facts' => $facts]);
        $partner = (new PartnerVacancy)->forceFill(['profession_id' => $profession['id'], 'subcategory_id' => $branch['id'],
            'title' => 'Lastbilsförare', 'facts' => $facts, 'category_id' => $category['id'], 'category' => 'Transport']);
        $service = app(ExternalVacancyLabels::class);
        $rows = collect(['uzt' => $uzt, 'partner' => $partner]);

        app()->setLocale('en');
        $service->apply($rows);
        $english = $partner->getAttribute('filter_labels');
        self::assertSame(['Truck driver', 'Freight driver', 'Road haulage', 'Full time', 'On site', 'Permanent contract',
            'Entry level', 'Secondary school', 'Navigation', 'Driver training', 'Swedish', 'Insurance', 'Night shift',
            'No experience required', 'Internships', 'Relocation assistance', 'Visa sponsorship', 'Business travel required'], $english);
        self::assertSame($english, $uzt->getAttribute('filter_labels'));

        app()->setLocale('ru');
        $service->apply($rows);
        $russian = $partner->getAttribute('filter_labels');
        self::assertSame(['Водитель грузовика', 'Водитель-экспедитор', 'Грузоперевозки', 'Транспорт', 'Полная занятость',
            'На месте', 'Бессрочный договор', 'Начальный уровень', 'Среднее образование', 'Навигация', 'Подготовка водителей',
            'Шведский язык', 'Страховка', 'Ночная смена', 'Без опыта', 'Стажировки', 'Помощь при переезде',
            'Поддержка в оформлении визы', 'Требуются командировки'], $russian);
        self::assertSame('Vairuotojas', $uzt->title);
        self::assertSame('Lastbilsförare', $partner->title);
        self::assertSame($facts, $partner->facts);

        $queries = 0;
        DB::listen(static function () use (&$queries): void {
            $queries++;
        });
        $service->apply($rows);
        $singlePage = $queries;
        $queries = 0;
        $service->apply(collect(range(1, 24))->map(fn (int $i) => $i % 2 ? clone $uzt : clone $partner));
        self::assertSame($singlePage, $queries);
    }

    public function test_unknown_disabled_and_duplicate_values_never_expose_identifiers_or_repeat_the_title(): void
    {
        $root = $this->entry('categories', 'transport', 'Transport', 'Транспорт');
        $branch = $this->entry('subcategories', '8332', 'Road transport', 'Автотранспорт', $root['registry_id']);
        $role = $this->entry('professions', '833204', 'Driver', 'Водитель', $branch['id']);
        $type = $this->entry('employment_types', 'part-time', 'Part time', 'Неполная занятость');
        $skill = $this->entry('skills', 'unavailable', 'Unavailable', 'Недоступно');
        $this->entry('benefits', 'meals', 'Meals', 'Питание');
        ReferenceEntry::query()->whereKey([$branch['id'], $type['registry_id'], $skill['registry_id']])->update(['active' => false]);
        $entry = new UztVacancy(['title' => ' MEALS ', 'profession_id' => $role['id'], 'facts' => [
            'employment_type' => 'part-time', 'skills' => [$skill['id']], 'schedule_type' => 'not-in-catalog',
            'languages' => ['unknown'], 'benefits' => ['meals', 'missing'], 'internship' => false,
        ]]);
        $empty = new PartnerVacancy;
        app()->setLocale('en');
        app(ExternalVacancyLabels::class)->apply(collect([$entry, $empty]));
        self::assertSame([], $entry->getAttribute('filter_labels'));
        self::assertSame([], $empty->getAttribute('filter_labels'));
    }

    public function test_localized_workload_hours_pay_and_driving_requirements_respect_the_reported_bounds(): void
    {
        $service = app(ExternalVacancyLabels::class);
        $several = new UztVacancy(['facts' => [
            'experience_required' => true, 'driving_license_required' => true, 'access_to_own_car' => true,
            'salary_type' => 'mixed', 'openings' => 3, 'weekly_hours' => 37.5,
            'scope_min_percent' => 70, 'scope_max_percent' => 90,
        ]]);
        $fixed = new UztVacancy(['facts' => ['salary_type' => 'fixed', 'scope_min_percent' => 80, 'scope_max_percent' => 80]]);
        $variable = new UztVacancy(['facts' => ['salary_type' => 'variable', 'scope_min_percent' => 60]]);
        $maximum = new UztVacancy(['facts' => ['salary_type' => 'unknown', 'scope_max_percent' => 75, 'openings' => 0]]);
        app()->setLocale('en');
        $service->apply(collect([$several, $fixed, $variable, $maximum]));
        self::assertSame(['Experience required', 'Driving licence required', 'Own car required', 'Fixed and variable pay',
            'Hours per week · 37.5', 'Number of openings · 3', 'Workload 70%–90%'], $several->getAttribute('filter_labels'));
        self::assertSame(['Fixed pay', 'Workload 80%'], $fixed->getAttribute('filter_labels'));
        self::assertSame(['Variable pay', 'Workload ≥ 60%'], $variable->getAttribute('filter_labels'));
        self::assertSame(['Workload ≤ 75%'], $maximum->getAttribute('filter_labels'));
        app()->setLocale('ru');
        $service->apply(collect([$several]));
        self::assertContains('Часов в неделю · 37,5', $several->getAttribute('filter_labels'));
    }

    public function test_search_shares_conditions_only_within_the_current_request_and_respects_published_translations(): void
    {
        $skill = Skill::factory()->create(['name' => 'Microhydraulics']);
        $common = [
            'title' => 'Engineer', 'employer' => 'Engineers', 'listed' => true,
            'facts' => ['skills' => [$skill->id], 'internship' => true],
        ];
        $feed = PartnerFeed::Nva;
        PartnerVacancy::query()->forceCreate($common + [
            'feed' => $feed, 'number' => 'LV-972', 'original_id' => '972', 'generation' => (string) Str::uuid(),
            'published_on' => $feed->today(), 'expires_on' => $feed->today(),
        ]);
        $today = now(UztVacancy::ZONE)->toDateString();
        UztVacancy::query()->create($common + [
            'number' => 'DV-01-972', 'municipality' => 'Vilnius', 'summary' => 'Standard',
            'published_on' => $today, 'expires_on' => $today,
        ]);
        $search = fn (string $term, string $locale = 'en') => $this->getJson(
            route('audience.public.jobs.index', ['search' => $term], false), ['Accept-Language' => $locale]
        )->assertOk();
        $both = function (string $term, string $label, string $locale = 'en') use ($search): void {
            $response = $search($term, $locale);
            foreach (['partners', 'uzt'] as $name) {
                $response->assertJsonPath($name.'.total', 1)->assertJsonMissingPath($name.'.data.0.facts');
                self::assertContains($label, $response->json($name.'.data.0.filter_labels'));
            }
        };
        $none = fn (string $term) => $search($term)->assertJsonMissingPath('partners')->assertJsonMissingPath('uzt');

        $both('Microhydraulics', 'Microhydraulics');
        $skill->update(['name' => 'Chemomechanics']);
        $none('Microhydraulics');
        $both('Стажировки', 'Стажировки', 'ru');
        $none('Стажировки');
        $previous = 'Internships';
        foreach ([2 => 'Practicums', 3 => 'Studentships'] as $version => $label) {
            TranslationVersion::query()->create([
                'locale' => 'en', 'version' => $version, 'entries' => (object) ['jobs.search.internship' => $label],
            ]);
            $none($previous);
            $both($label.' AND Chemomechanics', $label);
            $none($label.' NOT Chemomechanics');
            foreach ([PartnerSearch::class, UztSearch::class] as $source) {
                self::assertTrue(app($source)->query(['q' => $label])->exists());
            }
            $previous = $label;
        }
    }

    public function test_public_search_and_first_html_show_labels_in_the_requested_language(): void
    {
        $this->withoutVite();
        $role = $this->entry('professions', '833204', 'Truck driver', 'Водитель грузовика');
        $common = [
            'employer' => 'Example', 'listed' => true, 'profession_id' => $role['id'],
            'facts' => ['business_travel_required' => true],
        ];
        $titles = ['SE' => 'Lastbilsförare', 'LV' => 'Kravas automobiļa vadītājs', 'LT' => 'Vairuotojas'];
        foreach ([PartnerFeed::Nva, PartnerFeed::JobStream] as $i => $feed) {
            PartnerVacancy::query()->forceCreate($common + [
                'feed' => $feed, 'number' => '418'.$i, 'original_id' => '418'.$i,
                'title' => $titles[$feed->value], 'generation' => (string) Str::uuid(),
                'published_on' => $feed->today(), 'expires_on' => $feed->today(),
            ]);
        }
        $today = now(UztVacancy::ZONE)->toDateString();
        UztVacancy::query()->create($common + [
            'number' => 'DV-01-100000002', 'title' => $titles['LT'], 'municipality' => 'Vilnius',
            'summary' => 'Vietiniai reisai', 'published_on' => $today, 'expires_on' => $today,
        ]);

        foreach (['en' => ['Truck driver', 'Business travel required'], 'ru' => ['Водитель грузовика', 'Требуются командировки']] as $locale => $labels) {
            $response = $this->getJson('/api/v1/public/jobs', ['Accept-Language' => $locale])->assertOk()
                ->assertJsonCount(2, 'partners.data')->assertJsonPath('uzt.data.0.title', $titles['LT'])
                ->assertJsonPath('uzt.data.0.filter_labels', $labels);
            foreach ($response->json('partners.data') as $item) {
                self::assertSame($titles[$item['country']], $item['title']);
                self::assertSame($labels, $item['filter_labels']);
            }

            $html = $this->get('/jobs?lang='.$locale)->assertOk()->getContent();
            $page = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
            $headings = [];
            foreach ($page->querySelectorAll('article.uzt-vacancy') as $card) {
                $headings[] = trim($card->querySelector('h3')->textContent);
                $shown = [];
                foreach ($card->querySelectorAll('ul.external-job-details li') as $label) {
                    $shown[] = trim($label->textContent);
                }
                self::assertSame($labels, $shown);
            }
            self::assertEqualsCanonicalizing(array_values($titles), $headings);
        }
    }
}
