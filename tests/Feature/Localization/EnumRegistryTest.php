<?php

namespace Tests\Feature\Localization;

use App\Enums\Applications\CandidateApplicationStatus;
use App\Enums\Identity\AuthenticationAttempt;
use App\Enums\Interviews\InterviewFormat;
use App\Enums\Interviews\InterviewType;
use App\Enums\Jobs\JobLifecycle;
use App\Enums\Jobs\JobWorkMode;
use App\Enums\Notifications\NotificationCategory;
use App\Enums\TranslationManagement\TranslationStatus;
use App\Models\Localization\ManagedLocale;
use App\Models\Localization\TranslationVersion;
use App\Services\Localization\EnumTranslationRegistry;
use App\Services\Localization\EnumTranslationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

final class EnumRegistryTest extends TestCase
{
    use RefreshDatabase;

    public function test_registry_is_complete_and_localized_for_built_in_languages(): void
    {
        $registry = app(EnumTranslationRegistry::class);
        $this->assertSame([], $registry->unclassified());
        $this->assertSame('authentication_attempt', $registry->technical()[AuthenticationAttempt::class]);
        $this->assertSame('enums.candidate_application_status.rejected.label', $registry->translationKey(CandidateApplicationStatus::Rejected));
        $this->assertSame('enums.work_mode.office.label', $registry->translationKey(JobWorkMode::Office));
        $this->assertSame([], $registry->missingInstalledLabels());
    }

    public function test_every_internal_case_has_a_direct_label_without_exposing_technical_groups(): void
    {
        $registry = app(EnumTranslationRegistry::class);
        $catalogs = glob(lang_path('*'), GLOB_ONLYDIR);
        $this->assertNotEmpty($catalogs);
        foreach ($catalogs as $directory) {
            $entries = $registry->installedCatalog($directory);
            foreach ($registry->technical() as $class => $note) {
                $this->assertNotContains($class, $registry->groups());
                foreach ($class::cases() as $case) {
                    $key = $registry->translationKey($case);
                    $this->assertNotEmpty(trim($entries[$key] ?? ''), $directory.' '.$key);
                }
            }
        }
        $this->assertSame([], $registry->staleInstalledLabels());
        $this->assertContains('enums.report_target.message.label', $registry->requiredKeys());
        $this->assertContains('enums.report_target.candidate.label', $registry->requiredKeys());
    }

    public function test_discovery_translates_technical_explanations_for_the_application_locale(): void
    {
        app()->setLocale('lt');

        $this->artisan('enums:discover')
            ->expectsOutputToContain('Vidiniai prisijungimo bandymų dažnio ribojimo raktai.')
            ->doesntExpectOutputToContain('Internal sign-in attempt rate-limit keys.')
            ->assertSuccessful();
    }

    public function test_coverage_reports_a_technical_entry_without_a_catalog_translation(): void
    {
        $definition = config('enum-translations');
        $definition['technical'][AuthenticationAttempt::class] = 'missing_note';
        $registry = new EnumTranslationRegistry($definition);
        $missing = $registry->missingInstalledLabels();

        $this->assertContains('enum_registry.technical.missing_note', $missing['en'] ?? []);
        $this->assertContains('enum_registry.technical.missing_note', $missing['lt'] ?? []);

        app()->instance(EnumTranslationRegistry::class, $registry);
        $this->artisan('enums:check', ['--active' => true])
            ->expectsOutputToContain('lt: missing enum_registry.technical.missing_note')
            ->assertFailed();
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
        $this->assertSame('Reviewed and ready for publication.', $translator->description(TranslationStatus::Approved, 'en'));
        $this->assertNull($translator->description(JobWorkMode::Office, 'ru'));
    }

    public function test_admin_metadata_can_load_only_the_requested_branch(): void
    {
        $registry = app(EnumTranslationRegistry::class);
        $groups = $registry->groupSummaries();
        $this->assertArrayNotHasKey('cases', $groups['translation_status']);
        $this->assertSame('TranslationManagement', $groups['translation_status']['module']);
        $this->assertFalse($groups['translation_status']['public']);

        $statuses = $registry->groupDetails('translation_status');
        $statusesByValue = array_column($statuses['cases'], null, 'value');
        $this->assertSame('enums.translation_status.approved.description', $statusesByValue['approved']['description_key']);
        $this->assertSame('success', $statusesByValue['approved']['color']);
        $this->assertSame('success', $statusesByValue['approved']['icon']);

        $visibility = $registry->groupDetails('resume_visibility');
        $visibilityByValue = array_column($visibility['cases'], null, 'value');
        $this->assertTrue($visibilityByValue['private']['public']);
        $this->assertFalse($visibilityByValue['applications']['public']);
        $this->assertNull($registry->groupDetails('unknown_group'));
    }

    public function test_interview_type_has_registered_labels_without_changing_the_legacy_format(): void
    {
        $registry = app(EnumTranslationRegistry::class);
        $details = $registry->groupDetails('interview_type');

        $this->assertNotNull($details);
        $this->assertSame(['online', 'phone', 'onsite'], array_column($details['cases'], 'value'));
        $this->assertSame('enums.interview_type.onsite.label', $registry->translationKey(InterviewType::Onsite));
        $this->assertSame('Gyvai', app(EnumTranslationService::class)->label(InterviewType::Onsite, 'lt'));
        $this->assertSame('enums.interview_format.remote.label', $registry->translationKey(InterviewFormat::Remote));
        $this->assertSame(InterviewFormat::Remote, InterviewType::Online->format());

        TranslationVersion::query()->insert([
            'locale' => 'lt', 'version' => 1,
            'entries' => json_encode(['enums.interview_type.onsite.label' => 'Susitikimas gyvai'], JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);

        $this->getJson('/api/v1/public/translations/lt?groups%5B%5D=enums')->assertOk()
            ->assertJsonPath('data.entries', fn (array $entries) => ($entries['enums.interview_type.onsite.label'] ?? null) === 'Susitikimas gyvai');
    }

    public function test_notification_category_keeps_its_api_value_when_the_display_label_is_published(): void
    {
        $category = NotificationCategory::SavedSearches;
        $key = 'enums.notification_category.saved_searches.label';
        $registry = app(EnumTranslationRegistry::class);
        $this->assertSame($key, $registry->translationKey($category));
        $this->assertSame('Išsaugotos paieškos', app(EnumTranslationService::class)->label($category, 'lt'));

        TranslationVersion::query()->insert([
            'locale' => 'lt', 'version' => 1,
            'entries' => json_encode([$key => 'Paieškų pranešimai'], JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);

        $this->getJson('/api/v1/public/translations/lt?groups%5B%5D=enums')->assertOk()
            ->assertJsonPath('data.entries', fn (array $entries) => ($entries[$key] ?? null) === 'Paieškų pranešimai');
        $this->assertSame('saved_searches', $category->value);
    }

    public function test_public_options_use_published_label_and_retain_the_scalar_contract(): void
    {
        TranslationVersion::query()->insert([
            'locale' => 'lt', 'version' => 1,
            'entries' => json_encode(['enums.work_mode.office.label' => 'Darbas biure'], JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);

        $this->getJson('/api/v1/public/enums/work_mode', ['Accept-Language' => 'lt'])
            ->assertOk()
            ->assertJsonPath('data.options.0', ['value' => 'office', 'label' => 'Darbas biure']);
        $this->getJson('/api/v1/public/enums/admin_level')->assertNotFound();
    }

    public function test_an_explicit_locale_resolves_its_own_override_without_changing_the_app_locale(): void
    {
        TranslationVersion::query()->insert([
            'locale' => 'lt', 'version' => 1,
            'entries' => json_encode(['enums.work_mode.office.label' => 'Darbas biure'], JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
        $before = app()->getLocale();
        $translator = app(EnumTranslationService::class);

        $this->assertSame('Darbas biure', $translator->label(JobWorkMode::Office, 'lt'));
        $this->assertSame('Darbas biure', $translator->localizedOptions('work_mode', 'lt')[0]['label']);
        $this->assertSame($before, app()->getLocale());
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

    public function test_active_locale_coverage_credits_its_own_override_and_reports_other_keys(): void
    {
        ManagedLocale::query()->insert(['code' => 'sv', 'name' => 'Svenska', 'active' => true, 'fallback_locale' => 'en']);
        TranslationVersion::query()->insert([
            'locale' => 'sv', 'version' => 1,
            'entries' => json_encode(['enums.work_mode.office.label' => 'På kontoret'], JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);

        $this->artisan('enums:check', ['--active' => true])
            ->expectsOutputToContain('sv: missing enums.work_mode.remote.label')
            ->doesntExpectOutput('sv: missing enums.work_mode.office.label')
            ->assertFailed();
    }

    public function test_sync_uses_the_canonical_typescript_generator(): void
    {
        $command = [PHP_BINARY, base_path('tools/enums/generate.php'), '--check'];
        Process::fake(fn () => Process::result('Enum TypeScript is current'));

        $this->artisan('enums:sync', ['--check' => true])
            ->expectsOutputToContain('Enum TypeScript is current')
            ->assertSuccessful();

        Process::assertRan(fn ($process) => $process->command === $command);
    }
}
