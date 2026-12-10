<?php

namespace Tests\Feature\Localization;

use App\Enums\Applications\CandidateApplicationStatus;
use App\Enums\Identity\AuthenticationAttempt;
use App\Enums\Jobs\JobLifecycle;
use App\Enums\Jobs\JobWorkMode;
use App\Services\Localization\EnumTranslationRegistry;
use App\Services\Localization\EnumTranslationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class EnumRegistryTest extends TestCase
{
    use RefreshDatabase;

    public function test_registry_is_complete_and_localized_for_built_in_languages(): void
    {
        $registry = app(EnumTranslationRegistry::class);
        $this->assertSame([], $registry->unclassified());
        $this->assertNotEmpty($registry->technical()[AuthenticationAttempt::class] ?? null);
        $this->assertSame('enums.candidate_application_status.rejected.label', $registry->translationKey(CandidateApplicationStatus::Rejected));
        $this->assertSame('enums.work_mode.office.label', $registry->translationKey(JobWorkMode::Office));
        $this->assertSame([], $registry->missingInstalledLabels());
    }

    public function test_labels_resolve_in_the_requested_language_and_use_semantic_tokens(): void
    {
        $translator = app(EnumTranslationService::class);
        $before = app()->getLocale();
        $this->assertSame('В офисе', $translator->label(JobWorkMode::Office, 'ru'));
        $this->assertSame($before, app()->getLocale());

        $this->assertSame('success', $translator->color(JobLifecycle::Active));
        $this->assertSame('pause', $translator->icon(JobLifecycle::Paused));
        $options = $translator->localizedOptions('work_mode', 'en');
        $this->assertSame(['office', 'hybrid', 'remote'], array_column($options, 'value'));
        $this->assertSame('enums.work_mode.office.label', $options[0]['translation_key']);
    }

    public function test_public_options_use_published_label_and_retain_the_scalar_contract(): void
    {
        DB::table('translation_versions')->insert([
            'locale' => 'lt', 'version' => 1,
            'entries' => json_encode(['enums.work_mode.office.label' => 'Darbas biure'], JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);

        $this->getJson('/api/v1/public/enums/work_mode', ['Accept-Language' => 'lt'])
            ->assertOk()
            ->assertJsonPath('data.options.0', ['value' => 'office', 'label' => 'Darbas biure']);
        $this->getJson('/api/v1/public/enums/admin_level')->assertNotFound();
    }

    public function test_explicit_canonical_override_wins_over_the_historical_key(): void
    {
        $entries = [
            'enums.work_mode.office' => 'Old label',
            'enums.work_mode.office.label' => 'New label',
            'common.ui.cancel' => 'Keep',
        ];

        $normalized = EnumTranslationRegistry::canonicalizeLegacyOverrides($entries);
        $this->assertSame('New label', $normalized['enums.work_mode.office.label']);
        $this->assertArrayNotHasKey('enums.work_mode.office', $normalized);
        $this->assertSame('Keep', $normalized['common.ui.cancel']);
    }
}
