<?php

namespace Tests\Feature\Jobs;

use App\Actions\Jobs\BackfillExternalVacancyFacts;
use App\Actions\Jobs\ImportPartnerVacancies;
use App\Enums\Jobs\PartnerFeed;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\PartnerVacancy;
use App\Models\Jobs\UztVacancy;
use App\Queries\Jobs\PartnerSearch;
use App\Queries\Jobs\UztSearch;
use App\Services\JobCategories\ReferenceCatalog;
use App\Services\Jobs\JobTechWorkplaces;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class ExternalVacancySearchTest extends TestCase
{
    use RefreshDatabase;

    private function reference(string $kind, string $code, string $english, string $russian): int
    {
        $current = ReferenceEntry::query()->where(compact('kind', 'code'))->first();

        return app(ReferenceCatalog::class)->write($kind, $current->native_id ?? $current?->id, [
            'name' => $english, 'code' => $code, 'labels' => ['en' => $english, 'ru' => $russian],
        ])->id;
    }

    public function test_jobstream_refresh_exposes_the_same_filters_to_guests_and_candidates_and_replaces_outdated_facts(): void
    {
        $type = $this->reference('employment_types', 'full-time', 'Full time', 'Полная занятость');
        $this->reference('contract_types', 'permanent', 'Permanent contract', 'Бессрочный договор');
        $this->reference('languages', 'sv', 'Swedish', 'Шведский язык');
        $this->reference('benefits', 'company-car', 'Company car', 'Служебный автомобиль');
        $certificate = $this->reference('certifications', 'driving-licence-b', 'Driving licence B', 'Права категории B');
        $feed = PartnerFeed::JobStream;
        $core = ['id' => '31845710', 'removed' => false, 'headline' => 'Guldköpare',
            'publication_date' => $feed->today(), 'application_deadline' => $feed->today()];
        $ad = $core + [
            'number_of_vacancies' => 2, 'description' => ['text' => "Du kör vår bil.\nprivate@example.test"],
            'working_hours_type' => ['label' => 'Heltid'], 'scope_of_work' => ['min' => 75, 'max' => 100],
            'employment_type' => ['label' => 'Tillsvidareanställning'],
            'salary_type' => ['label' => 'Rörlig ackords- eller provisionslön'],
            'driving_license_required' => true, 'driving_license' => [['label' => 'B']],
            'access_to_own_car' => false, 'experience_required' => true,
            'must_have' => ['languages' => [['label' => 'Svenska']]],
        ];
        Http::preventStrayRequests();
        $sequence = Http::fakeSequence();
        foreach ([$ad, $core] as $edition) {
            $rows = $edition === $ad ? [['id' => $core['id'], 'publication_date' => $feed->today().'T00:00:00',
                'workplace_model' => ['concept_id' => 'ZxwM_gtz_n61']]] : [];
            $sequence->push(['total' => ['value' => count($rows)], 'hits' => $rows]);
            $sequence->push(json_encode($edition, JSON_THROW_ON_ERROR)."\n", 200, ['Content-Type' => 'application/jsonl']);
        }
        $import = app(ImportPartnerVacancies::class);
        $import->handle($feed);
        $row = PartnerVacancy::query()->sole();
        self::assertStringNotContainsString('private', $row->getRawOriginal('facts'));
        self::assertArrayNotHasKey('_text', $row->facts);
        $filters = ['employment_type' => $type, 'languages' => ['sv'], 'benefits' => ['company-car'],
            'certifications' => [$certificate], 'experience_required' => 1, 'driving_license_required' => 1,
            'min_openings' => 2, 'workload_percent' => 80, 'work_mode' => 'office',
            'contract_type' => 'permanent', 'salary_type' => 'variable'];
        $search = app(PartnerSearch::class);
        foreach (['Шведский', 'Svenska', 'Права категории B', '"Служебный автомобиль"', 'Swedish AND "Full time"', 'Guldköpare NOT German'] as $term) {
            self::assertSame(['31845710'], $search->query(['q' => $term])->pluck('number')->all(), $term);
        }
        foreach ([['access_to_own_car' => 1], ['min_openings' => 3], ['workload_percent' => 70],
            ['languages' => ['sv', 'en']], ['no_experience' => 1], ['q' => 'Guldköpare NOT Swedish']] as $wrong) {
            self::assertFalse($search->query($wrong)->exists());
        }
        foreach (['public' => ['ru', 'Шведский язык'], 'candidate' => ['en', 'Swedish']] as $audience => [$locale, $label]) {
            if ($audience === 'candidate') {
                Sanctum::actingAs($this->seeker());
            }
            $result = $this->getJson('/api/v1/'.$audience.'/jobs?'.http_build_query($filters), ['Accept-Language' => $locale])
                ->assertOk()->assertJsonPath('partners.total', 1)->assertJsonPath('partners.data.0.number', '31845710')
                ->assertJsonMissingPath('partners.data.0.facts');
            self::assertContains($label, $result->json('partners.data.0.filter_labels'));
        }
        $this->getJson('/api/v1/public/jobs?workload_percent=101&min_openings=0&salary_type=other')
            ->assertUnprocessable();
        $import->handle($feed);
        self::assertSame($row->id, PartnerVacancy::query()->sole()->id);
        self::assertFalse($search->query($filters)->exists());
        self::assertTrue($search->query(['q' => 'Guldköpare NOT Swedish'])->exists());
    }

    public function test_employment_filter_binds_the_visible_slug_and_rejects_an_inactive_or_missing_type(): void
    {
        $type = $this->reference('employment_types', 'full-time', 'Full time', 'Полная занятость');
        $feed = PartnerFeed::Nva;
        PartnerVacancy::query()->forceCreate(['feed' => $feed, 'number' => 'LV-2', 'original_id' => '2',
            'title' => 'Vadītājs', 'generation' => (string) Str::uuid(), 'listed' => true,
            'published_on' => $feed->today(), 'expires_on' => $feed->today(), 'pay_min' => 1300,
            'facts' => ['weekly_hours' => 40, 'employment_type' => 'full-time']]);
        $search = app(PartnerSearch::class);
        $filters = ['max_weekly_hours' => 40, 'salary_currency' => 'EUR', 'salary_period' => 'reported'];
        $query = $search->query($filters + ['employment_type' => (string) $type]);
        self::assertContains('full-time', $query->getBindings());
        self::assertTrue($query->exists());
        ReferenceEntry::query()->where('kind', 'employment_types')->where('native_id', $type)->update(['active' => false]);
        self::assertFalse($search->query($filters + ['employment_type' => $type])->exists());
        self::assertFalse($search->query($filters + ['type' => $type + 100])->exists());
    }

    public function test_baltic_filters_use_the_same_references_and_do_not_infer_missing_workloads_or_hiring_rights(): void
    {
        $skill = $this->reference('skills', 'navigation', 'Navigation', 'Навигация');
        $today = now(UztVacancy::ZONE)->toDateString();
        $values = ['employer' => 'AB', 'listed' => true, 'published_on' => $today, 'expires_on' => $today,
            'facts' => ['skills' => [$skill], 'schedule_type' => 'shift', 'weekly_hours' => 36, 'education_level' => 'secondary',
                'internship' => true, 'benefits' => ['meals-provided'], 'languages' => ['lt', 'lv']]];
        UztVacancy::query()->create($values + ['number' => 'DV-01-456', 'title' => 'Vairuotojas', 'municipality' => 'Vilnius', 'summary' => 'Aprašymas']);
        PartnerVacancy::query()->forceCreate($values + ['feed' => PartnerFeed::Nva, 'number' => 'LV-2',
            'original_id' => '2', 'title' => 'Vadītājs', 'generation' => (string) Str::uuid()]);
        self::assertTrue(app(UztSearch::class)->query(['q' => 'Vairuotojas NOT Swedish'])->exists());
        foreach ([app(PartnerSearch::class), app(UztSearch::class)] as $search) {
            $filters = ['skills' => [(string) $skill], 'schedule_type' => 'shift', 'max_weekly_hours' => 36,
                'education_level' => 'secondary', 'internship' => true, 'benefits' => ['meals-provided'], 'languages' => ['lv', 'lt']];
            self::assertSame(1, $search->query($filters)->count());
            self::assertTrue($search->query(['q' => 'Навигация'])->exists());
            self::assertFalse($search->query(['max_weekly_hours' => 35])->exists());
            self::assertFalse($search->query(['workload_percent' => 100])->exists());
            self::assertNull($search->query(['verified_company' => 1]));
        }
    }

    public function test_workplace_pages_include_all_equal_timestamps_and_reject_a_truncated_response(): void
    {
        $rows = array_map(fn (int $id) => ['id' => (string) $id, 'publication_date' => '2026-12-13T16:22:50',
            'workplace_model' => ['concept_id' => 'Vbpe_rGe_vCW']], range(1, 101));
        Http::preventStrayRequests();
        Http::fakeSequence()->push(['total' => ['value' => 101], 'hits' => array_slice($rows, 0, 100)])
            ->push(['total' => ['value' => 101], 'hits' => [$rows[100]]])
            ->push(['total' => ['value' => 101], 'hits' => [$rows[0]]]);
        $service = app(JobTechWorkplaces::class);
        $models = $service->all();
        self::assertCount(101, $models);
        self::assertSame('Hybridarbete', $models[101]);
        Http::assertSent(static fn ($r) => $r['offset'] === '100' && $r['published-before'] === '2026-12-13T16:22:50');
        $this->expectExceptionMessage('jobstream_workplace_incomplete');
        $service->all();
    }

    public function test_archived_ads_use_only_their_own_source_evidence_and_never_reopen(): void
    {
        $old = PartnerVacancy::query()->forceCreate(['feed' => PartnerFeed::Nva, 'number' => 'LV-1', 'original_id' => '1',
            'title' => 'Vadītājs, nepilna slodze', 'generation' => (string) Str::uuid(), 'listed' => false,
            'published_on' => '2025-03-01', 'expires_on' => '2025-03-10']);
        $backfill = app(BackfillExternalVacancyFacts::class);
        $backfill->handle(PartnerFeed::JobStream);
        self::assertNull($old->refresh()->facts);
        $updated = $old->updated_at;
        $this->travel(1)->day();
        $backfill->handle(PartnerFeed::Nva);
        $backfill->handle(PartnerFeed::Nva);
        self::assertSame('part-time', $old->refresh()->facts['employment_type']);
        self::assertTrue($updated->eq($old->updated_at));
        self::assertFalse(PartnerVacancy::query()->available()->exists());
    }
}
