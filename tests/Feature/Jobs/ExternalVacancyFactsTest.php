<?php

declare(strict_types=1);

namespace Tests\Feature\Jobs;

use App\Services\Jobs\ExternalVacancyFacts;
use App\Services\Jobs\JobStreamFeed;
use App\Services\Jobs\NvaFeed;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ExternalVacancyFactsTest extends TestCase
{
    public function test_jobstream_keeps_explicit_facts_and_separates_lookup_labels_from_contact_details(): void
    {
        Http::preventStrayRequests();
        $row = [
            'id' => '31001', 'removed' => false, 'headline' => 'Säljare', 'publication_date' => '2026-12-13',
            'application_deadline' => '2026-12-31', 'number_of_vacancies' => 1,
            'description' => [
                'text' => "En vecka på och en vecka ledig. B-körkort. Erfarenhet av försäljning är ett plus, men inget krav.\n".
                    "Kontaktperson: Secret name\nprivate@example.invalid +46 123 456 789 https://example.invalid/form",
                'company_information' => 'Secret company information',
            ],
            'application_contacts' => [['name' => 'Secret name', 'telephone' => '123456789']],
            'employment_type' => ['label' => 'Tillsvidareanställning (inkl. eventuell provanställning)'],
            'working_hours_type' => ['label' => 'Heltid'], 'scope_of_work' => ['min' => 100, 'max' => 100],
            'workplace_model' => ['label' => 'Arbete på plats'],
            'salary_type' => ['label' => 'Rörlig ackords- eller provisionslön'],
            'access_to_own_car' => false, 'experience_required' => true, 'driving_license_required' => true,
            'driving_license' => [['label' => 'B'], ['label' => 'B'], ['label' => 'Secret code']],
            'must_have' => [
                'skills' => [['label' => 'Excel']], 'education_level' => [['label' => 'Gymnasial utbildning']],
                'languages' => [['label' => 'Svenska']], 'certifications' => [['label' => 'ADR']],
            ],
            'nice_to_have' => ['languages' => [['label' => 'Engelska']]],
        ];
        Http::fakeSequence()->push(json_encode($row, JSON_THROW_ON_ERROR)."\n", 200, ['Content-Type' => 'application/jsonl']);
        $records = [];
        (new JobStreamFeed)->read(static function (array $ad) use (&$records): void {
            $records[] = $ad;
        });
        self::assertCount(1, $records);
        $facts = $records[0]['facts'];
        self::assertSame(['Svenska'], $facts['_languages']);
        self::assertSame(['Excel'], $facts['_skills']);
        self::assertSame(['ADR'], $facts['_certifications']);
        self::assertSame(['Gymnasial utbildning'], $facts['_education']);
        self::assertStringContainsString('En vecka', $facts['_text']);
        self::assertDoesNotMatchRegularExpression('/Secret|example.invalid|123|Engelska/', json_encode($records, JSON_THROW_ON_ERROR));
        self::assertEquals([
            'employment_type' => 'full-time', 'work_mode' => 'office', 'contract_type' => 'permanent',
            'salary_type' => 'variable', 'experience_required' => true, 'driving_license_required' => true,
            'driving_licenses' => ['B'], 'access_to_own_car' => false, 'openings' => 1,
            'scope_min_percent' => 100, 'scope_max_percent' => 100, 'schedule_type' => 'rotating',
            'no_experience' => false, 'education_level' => 'secondary',
        ], self::persistable($facts));
    }

    public function test_nva_load_hours_and_shift_work_are_independent(): void
    {
        Http::preventStrayRequests();
        $info = ['success' => true, 'result' => ['datastore_active' => true, 'last_modified' => '2026-12-13']];
        $row = ['_id' => 1, 'Vakances_Nr' => '26-12', 'Vakances_nosaukums' => 'Pavārs',
            'Vakances_kategorija' => 'Pakalpojumi', 'Vieta' => 'Rīga', 'Alga_no' => 950, 'Alga_lidz' => 1090,
            'Slodzes_tips' => 'Nepilna slodze', 'Darba_laika_veids' => 'Maiņu darbs', 'Darba_stundas_nedela' => 20,
            'Aktualizacijas_datums' => '2026-12-13', 'Pieteiksanas_termins' => '2026-12-31',
            'Vakances_paplasinats_apraksts' => 'https://cvvp.nva.gov.lv/#/pub/vakances/10'];
        Http::fakeSequence()->push($info)->push(['success' => true, 'result' => [
            'resource_id' => '7f68f6fc-a0f9-4c31-b43c-770e97a06fda', 'total' => 1, 'total_was_estimated' => false,
            'records' => [$row],
        ]])->push($info);

        $facts = iterator_to_array((new NvaFeed)->rows())[0]['facts'];
        self::assertSame('Pavārs', $facts['_text']);
        self::assertEquals(['employment_type' => 'part-time', 'schedule_type' => 'shift', 'weekly_hours' => 20], self::persistable($facts));
        self::assertSame(['employment_type' => 'full-time'], ExternalVacancyFacts::extract('LV', [
            'Slodzes_tips' => 'Viena vesela slodze', 'Darba_laika_veids' => 'Summētais darba laiks',
        ]));
    }

    public function test_uzt_only_uses_request_fields_and_keeps_accommodation_commuting_and_business_trips_distinct(): void
    {
        $facts = ExternalVacancyFacts::extract('LT', [
            'profesijos_pareigybes_pav' => 'Vairuotojas', 'darbo_aprasymas_lt' => 'Darbas visu etatu.',
            'reik_gebejimai' => 'vairuotojo pažymėjimas B kategorija,vairuotojo pažymėjimas CE kategorija',
            'reik_kompetencijos_lt' => 'Darbas pamainomis', 'reik_issilavinimo_pav' => 'Vidurinis su profesine kvalif.',
            'kontrakto_tipas' => 'Terminuota', 'reik_darbo_patirtis' => 0, 'darbo_vietu_skaicius' => 3,
            'ar_apgyvendina' => '1', 'ar_maitina' => '0', 'ar_apmoka_keliones' => '1',
            'darbdavio_kontaktinis_asmuo' => 'Secret', 'darbdavio_el_pastas' => 'private@example.invalid',
        ]);
        self::assertEquals([
            'employment_type' => 'full-time', 'contract_type' => 'fixed_term', 'schedule_type' => 'shift',
            'education_level' => 'vocational', 'openings' => 3, 'accommodation_provided' => true,
            'commute_paid' => true, 'meals_provided' => false, 'experience_required' => false,
            'no_experience' => true, 'driving_license_required' => true, 'driving_licenses' => ['B', 'CE'],
        ], self::persistable($facts));
        self::assertCount(2, $facts['_certifications']);
        self::assertDoesNotMatchRegularExpression('/Secret|private/', json_encode($facts, JSON_THROW_ON_ERROR));
    }

    public static function textCases(): iterable
    {
        yield 'legacy Swedish' => ['SE', 'Junior utvecklare', 'Deltid. Ingen tidigare erfarenhet krävs. Distansarbete. Flextid.',
            ['experience_level' => 'junior', 'employment_type' => 'part-time', 'experience_required' => false, 'no_experience' => true,
                'work_mode' => 'remote', 'schedule_type' => 'flexible']];
        yield 'legacy Lithuanian' => ['LT', 'Buhalteris', 'Darbas nuotoliniu būdu. Neterminuota darbo sutartis. Darbo patirtis nebūtina. Be komandiruočių.',
            ['work_mode' => 'remote', 'contract_type' => 'permanent', 'experience_required' => false, 'no_experience' => true,
                'business_travel_required' => false]];
        yield 'legacy Latvian' => ['LV', 'Prakses vieta', 'Darbs klātienē. Nepilna slodze. Bez pieredzes.',
            ['work_mode' => 'office', 'employment_type' => 'part-time', 'experience_required' => false, 'no_experience' => true, 'internship' => true]];
        yield 'explicit support' => ['SE', 'Senior developer', 'Hybrid work. Relocation assistance, visa sponsorship. Business travel required.',
            ['experience_level' => 'senior', 'work_mode' => 'hybrid', 'relocation' => true, 'visa_sponsorship' => true, 'business_travel_required' => true]];
        yield 'English exclusions' => ['SE', 'Designer', 'Not remote. No relocation assistance. Visa sponsorship is not available. No business travel.',
            ['relocation' => false, 'visa_sponsorship' => false, 'business_travel_required' => false]];
        yield 'Swedish exclusions' => ['SE', 'Säljare', 'Ingen möjlighet till distansarbete. Körkort krävs inte. Inga tjänsteresor.',
            ['driving_license_required' => false, 'business_travel_required' => false]];
        yield 'optional licence' => ['SE', 'Säljare', 'B-körkort är meriterande.', ['driving_license_required' => false]];
        yield 'article is not a class' => ['SE', 'Driver', 'A driving licence is required.', ['driving_license_required' => true]];
        yield 'partially remote' => ['SE', 'Tekniker', 'Möjlighet till att delvis arbeta på distans.', ['work_mode' => 'hybrid']];
        yield 'some remote days' => ['SE', 'Tekniker', 'Möjlighet till visst distansarbete.', ['work_mode' => 'hybrid']];
        yield 'tools are not work models' => ['SE', 'Tekniker', 'Remote support and hybrid cloud.', []];
        yield 'Lithuanian exclusions' => ['LT', 'Administratorius', 'Nuotolinis darbas negalimas. Komandiruotės nenumatytos.',
            ['business_travel_required' => false]];
        yield 'choices are not requirements' => ['SE', 'Tekniker', 'Heltid eller deltid. Erfarenhet är meriterande.', []];
        yield 'unknown' => ['LT', 'Vairuotojas', 'Vežame prekes.', []];
    }

    #[DataProvider('textCases')]
    public function test_legacy_descriptions_require_evidence(string $country, string $title, string $summary, array $expected): void
    {
        $facts = ExternalVacancyFacts::extract($country, compact('title', 'summary'));
        self::assertEquals($expected, self::persistable($facts));
    }

    public function test_unknown_structured_values_are_not_coerced_to_defaults_or_new_codes(): void
    {
        self::assertSame([], ExternalVacancyFacts::extract('SE', [
            'working_hours_type' => ['label' => 'Unknown'], 'scope_of_work' => ['min' => 80, 'max' => 30],
            'workplace_model' => ['label' => 'Unknown'], 'number_of_vacancies' => -1,
            'experience_required' => 'no', 'driving_license' => [['label' => 'Unknown']],
            'salary_type' => ['label' => 'Unknown'], 'must_have' => ['languages' => 'bad'],
        ]));
        self::assertSame([], ExternalVacancyFacts::extract('LT', ['reik_darbo_patirtis' => null]));
        self::assertSame([], ExternalVacancyFacts::extract('LV', ['Darba_stundas_nedela' => 280]));
        self::assertSame(37.5, ExternalVacancyFacts::extract('LV', ['Darba_stundas_nedela' => '37,5'])['weekly_hours']);
    }

    private static function persistable(array $facts): array
    {
        return array_filter($facts, static fn (string $key): bool => ! str_starts_with($key, '_'), ARRAY_FILTER_USE_KEY);
    }
}
