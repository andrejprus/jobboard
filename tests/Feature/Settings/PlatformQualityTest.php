<?php

namespace Tests\Feature\Settings;

use App\Enums\Identity\AdminLevel;
use App\Models\Icons\IconEntry;
use App\Models\Settings\PlatformSetting;
use App\Models\Users\User;
use Database\Seeders\SystemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Support\UsesGeographySeedFixture;
use Tests\TestCase;

final class PlatformQualityTest extends TestCase
{
    use RefreshDatabase;
    use UsesGeographySeedFixture;

    private const URL = '/api/v1/admin/platform-quality';

    private const REPORT_PATH = 'platform-quality/latest.json';

    public function test_dashboard_requires_the_quality_ability(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();

        Sanctum::actingAs($this->seeker());
        $this->getJson(self::URL)->assertForbidden();

        Sanctum::actingAs(User::factory()->admin(AdminLevel::Translator)->create());
        $this->getJson(self::URL)->assertForbidden();

        Sanctum::actingAs(User::factory()->admin(AdminLevel::Analyst)->create());
        $this->getJson(self::URL)->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_real_dataset_observations_show_missing_keys_and_omit_setting_values(): void
    {
        $this->useGeographySeedFixture();
        $this->seed(SystemSeeder::class);
        $admin = $this->admin();
        Sanctum::actingAs($admin);
        Storage::fake('local');
        PlatformSetting::set('maintenance_banner', 'fixture-value-not-for-the-quality-dashboard', $admin);
        PlatformSetting::query()->where('key', 'ui_home_companies')->delete();
        IconEntry::query()->delete();

        $response = $this->getJson(self::URL)->assertOk()
            ->assertJsonStructure(['data' => ['observed_at', 'datasets', 'latest_report']])
            ->assertJsonPath('data.latest_report', null)
            ->assertDontSee('fixture-value-not-for-the-quality-dashboard');

        $datasets = collect($response->json('data.datasets'))->keyBy('code');
        $settings = $datasets->get('settings');
        $this->assertSame(1, $settings['missing_count']);
        $this->assertSame($settings['expected'] - 1, $settings['present']);
        $this->assertSame(['ui_home_companies'], $settings['missing_keys']);
        $this->assertSame([], $datasets->get('languages')['missing_keys']);
        $this->assertSame(0, $datasets->get('languages')['missing_count']);
        $icons = $datasets->get('icons');
        $this->assertSame(0, $icons['present']);
        $this->assertSame($icons['expected'], $icons['missing_count']);
        $this->assertGreaterThan(100, $icons['missing_count']);
        $this->assertCount(100, $icons['missing_keys']);
    }

    public function test_displayed_passive_report_is_allowlisted_and_has_provenance(): void
    {
        Storage::fake('local');
        Sanctum::actingAs($this->admin());

        $summary = [
            'checked_at' => '2026-12-10T09:32:00.830Z',
            'revision' => str_repeat('a', 40),
            'environment' => 'ci',
            'gates' => [
                ['code' => 'architecture', 'status' => 'passed'],
                ['code' => 'translations', 'status' => 'failed'],
                ['code' => 'visual-routes', 'status' => 'skipped'],
                ['code' => 'taxonomy', 'status' => 'blocked'],
                ['code' => 'static-analysis', 'status' => 'passed'],
            ],
        ];
        $report = ['schema' => 1, ...$summary, 'output' => 'fixture-private-output'];
        $report['gates'][0]['command'] = 'fixture-command';
        Storage::disk('local')->put(self::REPORT_PATH, json_encode($report, JSON_THROW_ON_ERROR));

        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.latest_report', $summary)
            ->assertDontSee('fixture-private-output')
            ->assertDontSee('fixture-command');

        Storage::disk('local')->put(self::REPORT_PATH, json_encode([...$report, 'worktree_dirty' => true], JSON_THROW_ON_ERROR));
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.latest_report.worktree_dirty', true);
    }

    public function test_unverified_or_oversized_reports_are_unavailable(): void
    {
        Storage::fake('local');
        Sanctum::actingAs($this->admin());
        $report = [
            'schema' => 1,
            'checked_at' => '2026-12-10T09:32:00.830Z',
            'revision' => str_repeat('a', 40),
            'environment' => 'local',
            'gates' => [['code' => 'architecture', 'status' => 'passed']],
        ];

        foreach ([
            json_encode([...$report, 'checked_at' => '2026-02-31T09:32:00.000Z'], JSON_THROW_ON_ERROR),
            json_encode([...$report, 'revision' => 'untrusted-revision'], JSON_THROW_ON_ERROR),
            json_encode([...$report, 'environment' => 'production'], JSON_THROW_ON_ERROR),
            json_encode([...$report, 'worktree_dirty' => 'true'], JSON_THROW_ON_ERROR),
            json_encode([...$report, 'gates' => [['code' => 'unaudited', 'status' => 'passed']]], JSON_THROW_ON_ERROR),
            json_encode([...$report, 'gates' => [['code' => 'architecture', 'status' => 'unknown']]], JSON_THROW_ON_ERROR),
            json_encode([...$report, 'gates' => [...$report['gates'], ...$report['gates']]], JSON_THROW_ON_ERROR),
            json_encode([...$report, 'gates' => []], JSON_THROW_ON_ERROR),
            json_encode($report, JSON_THROW_ON_ERROR).str_repeat(' ', 16384),
        ] as $invalid) {
            Storage::disk('local')->put(self::REPORT_PATH, $invalid);
            $this->getJson(self::URL)->assertOk()->assertJsonPath('data.latest_report', null);
        }
    }
}
