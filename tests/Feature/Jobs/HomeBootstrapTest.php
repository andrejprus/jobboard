<?php

namespace Tests\Feature\Jobs;

use App\Enums\Jobs\PartnerFeed;
use App\Models\Jobs\JobListing;
use App\Models\Jobs\PartnerVacancy;
use App\Models\Jobs\UztVacancy;
use App\Models\Settings\PlatformSetting;
use App\Queries\Jobs\PublicHomeQuery;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class HomeBootstrapTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame(':memory:', config('database.connections.'.config('database.default').'.database'));
        $this->artisan('migrate')->assertSuccessful();
        $this->withoutVite();
        $this->freezeTime();
    }

    private function initial(): array
    {
        $markup = $this->get('/?lang=lt')->assertOk()->getContent();
        $page = HTMLDocument::createFromString($markup, LIBXML_NOERROR, 'UTF-8');
        self::assertNull($page->querySelector('#injected'));
        $scripts = $page->querySelectorAll('script#initial-home[type="application/json"]');
        self::assertCount(1, $scripts);
        $node = $scripts->item(0);
        self::assertSame('/', $node->getAttribute('data-path'));
        self::assertSame('lt', $node->getAttribute('data-locale'));

        return json_decode($node->textContent, true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_html_includes_the_same_safe_visible_overview_as_the_api_and_honours_settings(): void
    {
        $title = 'Žinios </script><script id="injected">1</script>';
        $job = JobListing::factory()->published()->create(['title' => $title]);
        JobListing::factory()->published()->create(['title' => 'Future', 'published_at' => now()->addMinute()]);
        JobListing::factory()->published()->create(['title' => 'Expired', 'expires_at' => now()]);
        $initial = $this->initial();
        self::assertSame([$title], array_column($initial['latest_jobs'], 'title'));
        self::assertSame(1, $initial['total_jobs']);
        self::assertEquals($initial, $this->getJson('/api/v1/public/home', ['Accept-Language' => 'lt'])->assertOk()->json('data'));
        foreach (['ui_home_companies', 'ui_home_categories', 'ui_search_salary'] as $setting) {
            PlatformSetting::set($setting, false);
        }
        $hidden = $this->initial();
        self::assertSame([], $hidden['categories']);
        self::assertSame([], $hidden['companies']);
        self::assertSame(0, $hidden['quick_counts']['salary']);
        $job->update(['paused_at' => now()]);
        self::assertSame([], $this->initial()['latest_jobs']);
    }

    public function test_external_counts_reuse_only_committed_aggregates_and_follow_feed_dates_and_edits(): void
    {
        $this->travelTo(now()->parse('2026-12-13 21:59:59 UTC'));
        $offer = ['title' => 'City job', 'employer' => 'Hiring', 'listed' => true,
            'published_on' => '2026-12-12', 'expires_on' => '2026-12-14'];
        $uzt = UztVacancy::query()->create($offer + ['number' => 'DV-001', 'municipality' => 'Kaunas', 'summary' => 'Darbas']);
        $partner = PartnerVacancy::query()->forceCreate($offer + ['feed' => PartnerFeed::JobStream,
            'number' => 'SE-2', 'original_id' => '2', 'generation' => (string) Str::uuid()]);
        $reads = 0;
        DB::listen(static function () use (&$reads): void {
            $reads++;
        });
        $overview = static fn () => app(PublicHomeQuery::class)->read('lt', indexableOnly: true)['quick_counts'];
        $cold = $overview();
        $before = $reads;
        $reads = 0;
        self::assertSame(2, $cold['today']);
        self::assertSame($cold, $overview());
        self::assertLessThan($before, $reads);
        $this->travel(2)->seconds();
        self::assertSame(1, $overview()['today']);
        $this->travel(1)->hour();
        self::assertSame(0, $overview()['today']);
        $uzt->update(['pay' => 2100]);
        self::assertSame(1, $overview()['salary']);
        DB::beginTransaction();
        try {
            $uzt->update(['pay' => null]);
            self::assertSame(0, $overview()['salary']);
        } finally {
            DB::rollBack();
        }
        self::assertSame(1, $overview()['salary']);
        $partner->forceFill(['facts' => ['work_mode' => 'remote']])->save();
        self::assertSame(1, $overview()['remote']);
        $partner->forceFill(['listed' => false])->save();
        self::assertSame(0, $overview()['remote']);
    }
}
