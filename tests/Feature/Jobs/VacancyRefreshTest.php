<?php

namespace Tests\Feature\Jobs;

use App\Enums\Jobs\PartnerFeed;
use App\Models\Geography\Country;
use App\Models\Jobs\PartnerVacancy;
use App\Services\Jobs\RefreshKey;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class VacancyRefreshTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/api/v1/public/vacancy-sources/refresh';

    private int $total = 251;

    private bool $truncate = false;

    private bool $brokenSweden = false;

    private int $revision = 1;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(now()->parse('2026-12-13 12:00:00 Europe/Vilnius'));
        Http::preventStrayRequests();
        Http::fake([
            'data.gov.lv/*/resource_show*' => Http::response(['success' => true, 'result' => ['datastore_active' => true, 'last_modified' => '2026-12-12']]),
            'data.gov.lv/*/datastore_search*' => function (Request $request) {
                $offset = (int) $request['offset'];
                $rows = [];
                if (! $this->truncate || ! $offset) {
                    for ($i = $offset + 1; $i <= min($offset + 250, $this->total); $i++) {
                        $rows[] = ['_id' => $i, 'Vakances_Nr' => '26-'.$i, 'Vakances_nosaukums' => "Rīga $i v$this->revision",
                            'Vieta' => 'Rīga', 'Vakances_kategorija' => 'Transports', 'Alga_no' => 1200, 'Alga_lidz' => null,
                            'Aktualizacijas_datums' => '2026-12-10T00:00:00', 'Pieteiksanas_termins' => '2026-12-14T00:00:00',
                            'Vakances_paplasinats_apraksts' => 'https://cvvp.nva.gov.lv/#/pub/vakances/'.$i];
                    }
                }

                return Http::response(['success' => true, 'result' => ['resource_id' => $request['resource_id'], 'total' => $this->total,
                    'total_was_estimated' => false, 'records' => $rows]]);
            },
            'jobsearch.api.jobtechdev.se/*' => Http::response(['total' => ['value' => 0], 'hits' => []]),
            'jobstream.api.jobtechdev.se/*' => function () {
                $line = json_encode(['id' => '3008', 'removed' => false, 'headline' => 'Tekniker', 'publication_date' => '2026-12-10T12:15:00',
                    'application_deadline' => '2026-12-13T23:00:00Z', 'employer' => ['name' => 'AB', 'email' => 'private@example.test'],
                    'workplace_address' => ['municipality' => 'Lund'], 'webpage_url' => 'https://example.test/unsafe']);

                return Http::response($line."\n".($this->brokenSweden ? '{"id":' : ''), 200, ['Content-Type' => 'application/jsonl']);
            },
            'get.data.gov.lt/*' => function (Request $request) {
                $row = ['_id' => '00000000-0000-4000-8000-000000000001', 'darbo_vietos_id' => 'DV-01-231',
                    'profesijos_pareigybes_pav' => 'Sandėlininkas', 'darbdavys' => 'Įmonė', 'darbo_vietos_sav_pav' => 'Vilniaus miesto sav.',
                    'galioja_iki' => '2026-12-31', 'galioja_nuo' => '2026-12-01', 'ikelimo_data' => '2026-12-01',
                    'profesijos_kodas' => '432104', 'darbo_aprasymas_lt' => 'Prekių apskaita', 'prelim_darbo_uzmokestis' => null,
                    'vid_darbo_uzmokestis' => null, 'maks_darbo_uzmokestis' => 2400, 'valiuta' => 'EUR',
                    'ar_aktuali_siandien' => '1', 'statusas' => 'sukurta', 'ar_uzpildyta' => '0'];

                return Http::response(['_data' => [str_contains($request->url(), 'count()') ? ['count()' => 1] : $row]]);
            },
        ]);
    }

    public function test_private_post_updates_every_page_only_once_per_hour_and_prevents_parallel_execution(): void
    {
        $this->postJson(self::PATH)->assertForbidden();
        $this->withToken('invalid')->postJson(self::PATH)->assertForbidden();
        Http::assertNothingSent();
        $lock = Cache::lock('jobs:sources:refresh', 60);
        $lock->get();
        $this->withToken(RefreshKey::token())->postJson(self::PATH)->assertStatus(409);
        $lock->release();
        $this->postJson(self::PATH)->assertOk()->assertJsonPath('data.LV.read', 251)->assertJsonPath('data.SE.read', 1)
            ->assertJsonPath('data.LT.selected', 1);
        $count = Http::recorded()->count();
        $this->postJson(self::PATH)->assertOk();
        Http::assertSentCount($count);
        $this->travel(1)->hours();
        $this->total = 1;
        $this->revision++;
        $this->postJson(self::PATH)->assertOk()->assertJsonPath('data.LV.hidden', 250);
        self::assertSame(1, PartnerVacancy::query()->available(PartnerFeed::Nva)->count());
        self::assertSame('Rīga 1 v2', PartnerVacancy::query()->available(PartnerFeed::Nva)->firstOrFail()->title);
        self::assertSame(252, PartnerVacancy::query()->count());
    }

    public function test_partial_failures_keep_the_last_valid_data_and_retries_only_fetch_failed_sources(): void
    {
        $this->withToken(RefreshKey::token())->postJson(self::PATH)->assertOk();
        $this->travel(1)->hours();
        $this->truncate = $this->brokenSweden = true;
        $this->revision++;
        $this->postJson(self::PATH)->assertStatus(503)->assertJsonPath('data.LV.code', 'nva_incomplete_page')
            ->assertJsonPath('data.SE.status', 'failed')->assertJsonPath('data.LT.status', 'ok');
        self::assertSame(251, PartnerVacancy::query()->available(PartnerFeed::Nva)->count());
        self::assertSame('Rīga 1 v1', PartnerVacancy::query()->available(PartnerFeed::Nva)->firstOrFail()->title);
        self::assertSame(1, PartnerVacancy::query()->available(PartnerFeed::JobStream)->count());
        $this->truncate = $this->brokenSweden = false;
        $count = Http::recorded()->count();
        $this->postJson(self::PATH)->assertOk();
        Http::assertSentCount($count + 6);
        $this->travel(2)->days();
        self::assertSame(0, PartnerVacancy::query()->available(PartnerFeed::Nva)->count());
        self::assertSame(0, PartnerVacancy::query()->available(PartnerFeed::JobStream)->count());
    }

    public function test_cards_have_source_links_and_only_public_fields_in_html_and_api(): void
    {
        foreach (['SE', 'LV'] as $code) {
            if (! Country::query()->where('code', $code)->exists()) {
                Country::factory()->create(['code' => $code, 'is_active' => true]);
            }
        }
        $this->postJson(self::PATH, [], ['Authorization' => 'Bearer '.RefreshKey::token()])->assertOk();
        $this->getJson('/api/v1/public/jobs?country_code=LV&salary_min=1000&salary_currency=EUR&salary_period=reported')->assertOk()
            ->assertJsonPath('partners.total', 251)->assertJsonPath('partners.data.0.url', 'https://cvvp.nva.gov.lv/#/pub/vakances/251');
        $this->getJson('/api/v1/public/jobs?country_code=SE')->assertOk()->assertJsonPath('partners.data.0.title', 'Tekniker')
            ->assertJsonPath('partners.data.0.expires_on', '2026-12-14')->assertDontSee('private@example.test')->assertDontSee('unsafe');
        $html = $this->get('/jobs?lang=en')->assertOk()->getContent();
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
        $search = $document->querySelector('main[data-job-search]');
        $this->assertNotNull($search);
        $this->assertStringNotContainsString('Jobs abroad', $search->textContent);
        foreach ($search->querySelectorAll('a[href]') as $link) {
            $href = $link->getAttribute('href');
            if (in_array(parse_url($href, PHP_URL_PATH), [null, '/jobs', '/candidate/jobs'], true)) {
                parse_str((string) parse_url($href, PHP_URL_QUERY), $query);
                $this->assertArrayNotHasKey('country_code', $query, $href);
                $this->assertArrayNotHasKey('country', $query, $href);
            }
        }
        $this->get('/jobs?country_code=SE')->assertOk()->assertSee('Tekniker')->assertSee('https://arbetsformedlingen.se/platsbanken/annonser/3008');
        $this->get('/jobs?country_code=LV&page=26')->assertOk()->assertSee('Rīga 1 v1');
        $this->getJson('/api/v1/public/jobs?country_code=LT')->assertOk()->assertJsonMissingPath('partners');
    }
}
