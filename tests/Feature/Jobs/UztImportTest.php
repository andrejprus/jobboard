<?php

namespace Tests\Feature\Jobs;

use App\Actions\Jobs\ImportUztVacancies;
use App\Models\Geography\Country;
use App\Models\Jobs\UztVacancy;
use App\Services\JobCategories\LpkCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

final class UztImportTest extends TestCase
{
    use RefreshDatabase;

    private function source(int $n, array $fields = []): array
    {
        return $fields + [
            '_id' => sprintf('00000000-0000-4000-8000-%012d', $n),
            'darbo_vietos_id' => 'DV-01-'.(800000000 + $n),
            'profesijos_pareigybes_pav' => 'Sandėlininkas', 'darbdavys' => 'Bandomoji įmonė',
            'darbo_vietos_sav_pav' => 'Kauno miesto sav.', 'galioja_iki' => '2026-12-13',
            'galioja_nuo' => '2026-12-01', 'ikelimo_data' => '2026-12-01',
            'profesijos_kodas' => '432104', 'darbo_aprasymas_lt' => 'Prekių apskaita. Kontaktai test@example.org',
            'prelim_darbo_uzmokestis' => null, 'vid_darbo_uzmokestis' => null, 'maks_darbo_uzmokestis' => 2400,
            'valiuta' => 'EUR', 'ar_aktuali_siandien' => '1', 'statusas' => 'sukurta', 'ar_uzpildyta' => '0',
        ];
    }

    public function test_public_salary_search_filters_stated_amounts_without_inventing_a_pay_period(): void
    {
        $this->withoutVite();
        $this->travelTo(now()->parse('2026-12-13 12:00:00 Europe/Vilnius'));
        $rows = [$this->source(1), $this->source(2, ['maks_darbo_uzmokestis' => 1700.50]),
            $this->source(3, ['maks_darbo_uzmokestis' => null]),
            $this->source(4, ['prelim_darbo_uzmokestis' => 1300]),
            $this->source(5, ['valiuta' => 'USD'])];
        $total = ['_data' => [['count()' => count($rows)]]];
        Http::fakeSequence()->push($total)->push(['_data' => $rows])->push($total);
        app(ImportUztVacancies::class)->handle();
        $base = '/api/v1/public/jobs?salary_currency=EUR&salary_period=';
        $range = 'reported&salary_min=1700.50&salary_max=2400&sort=salary_';
        $this->getJson($base.$range.'asc')->assertOk()->assertJsonPath('uzt.total', 2)
            ->assertJsonPath('uzt.data.0.number', 'DV-01-800000002');
        $this->getJson($base.$range.'desc')->assertOk()->assertJsonPath('uzt.total', 2)
            ->assertJsonPath('uzt.data.0.number', 'DV-01-800000001');
        $this->getJson($base.'monthly')->assertOk()->assertJsonPath('uzt.total', 1)
            ->assertJsonPath('uzt.data.0.pay_basis', 'prelim');
        $this->getJson($base.'hourly')->assertOk()->assertJsonMissingPath('uzt');
        $this->getJson($base.'reported&salary_max=100')->assertOk()->assertJsonMissingPath('uzt');
        $this->getJson($base.'bad')->assertUnprocessable()->assertJsonValidationErrors('salary_period');
        $this->getJson($base.'reported&salary_min=2000&salary_max=1000')->assertUnprocessable()
            ->assertJsonValidationErrors('salary_max');
        $this->get('/jobs?salary_currency=EUR&salary_period='.$range.'asc')->assertOk()
            ->assertSeeInOrder(['itemNr=DV-01-800000002', 'itemNr=DV-01-800000001'])
            ->assertDontSee('itemNr=DV-01-800000005');
    }

    public function test_only_verified_dated_listings_survive_and_failed_refresh_keeps_the_last_commit(): void
    {
        $this->travelTo(now()->parse('2026-12-13 12:00:00 Europe/Vilnius'));
        $driver = ['profesijos_kodas' => '833204', 'profesijos_pareigybes_pav' => 'Vairuotojas'];
        $rows = [$this->source(1), $this->source(2, ['darbo_vietos_id' => 'DV-01-800000001', 'ikelimo_data' => '2026-12-10', 'darbdavys' => 'Naujas']),
            $this->source(3, ['ar_uzpildyta' => '1']), $this->source(4, ['galioja_iki' => '2026-12-12']),
            $this->source(5, $driver), $this->source(6, $driver + ['darbo_aprasymas_lt' => 'Reikalinga CE kategorija']),
            $this->source(7, ['profesijos_kodas' => '818201', 'profesijos_pareigybes_pav' => 'Gamybos darbuotojas']),
            $this->source(8, ['profesijos_kodas' => '512001', 'profesijos_pareigybes_pav' => 'Virėjas'])];
        $sequence = Http::fakeSequence();
        foreach ([$rows, $rows, $rows, [$this->source(1)], [$this->source(1)]] as $i => $batch) {
            $count = ['_data' => [['count()' => count($batch)]]];
            $sequence->push($count)->push(['_data' => $batch])->push($i === 3 ? ['_data' => [['count()' => 5]]] : $count);
        }
        $import = app(ImportUztVacancies::class);
        $this->assertSame(3, $import->handle(true)['selected']);
        $this->assertSame(0, UztVacancy::query()->count());
        $import->handle();
        $id = UztVacancy::query()->where('employer', 'Naujas')->firstOrFail()->id;
        $import->handle();
        $this->assertSame(3, UztVacancy::query()->available()->count());
        $this->assertSame($id, UztVacancy::query()->where('employer', 'Naujas')->firstOrFail()->id);
        $this->getJson('/api/v1/public/jobs?country_code=LT&q='.rawurlencode('Sandėlininkas'))->assertOk()->assertJsonPath('uzt.total', 1)
            ->assertJsonPath('uzt.data.0.pay_basis', 'maks')->assertJsonPath('uzt.data.0.employer', 'Naujas')
            ->assertJsonPath('uzt.data.0.summary', 'Prekių apskaita.')->assertJsonMissingPath('uzt.data.0._id');
        Country::factory()->create(['code' => 'AD', 'is_active' => true]);
        $this->getJson('/api/v1/public/jobs?country_code=AD')->assertOk()->assertJsonMissingPath('uzt');
        foreach (['/jobs?lang=lt', '/?lang=lt'] as $url) {
            $this->get($url)->assertOk()->assertSee('Naujas')->assertSee('Peržiūrėti ir kandidatuoti UŽT')
                ->assertSee(UztVacancy::LICENSE)->assertDontSee('test@example.org');
        }
        try {
            $import->handle();
            $this->fail('An incomplete feed must be rejected');
        } catch (RuntimeException) {
            $this->assertSame(3, UztVacancy::query()->available()->count());
        }
        $this->assertSame(2, $import->handle()['hidden']);
        $this->assertSame(1, UztVacancy::query()->available()->count());
        $this->travel(1)->days();
        $this->assertSame(0, UztVacancy::query()->available()->count());
        $this->assertSame('8332', LpkCode::k6('833204'));
        $this->assertSame('0110', LpkCode::k6('011001'));
        $this->assertNull(LpkCode::k6('8332'));
    }
}
