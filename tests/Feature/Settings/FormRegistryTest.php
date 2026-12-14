<?php

namespace Tests\Feature\Settings;

use App\Models\Audit\AuditLog;
use App\Models\Settings\PlatformSetting;
use App\Rules\CandidateProfiles\ProfileSchema;
use App\Services\Localization\UiLanguageCatalog;
use App\Support\CandidateProfiles\ProfileInput;
use App\Support\Settings\JobFieldActions;
use App\Support\Settings\ProfessionalProfileForm;
use App\Support\Settings\SystemSeedCatalog;
use Database\Seeders\SystemSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use Tests\TestCase;

final class FormRegistryTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_registered_field_has_a_server_rule_and_direct_translations(): void
    {
        $catalog = app(UiLanguageCatalog::class);
        $fields = PlatformSetting::candidateProfileConfiguration()['professional_form']['fields'];
        $keys = array_column($fields, 'key');
        $this->assertNotEmpty($keys);
        $this->assertSame($keys, array_values(array_unique($keys)), 'Duplicate field in candidate-professional.json');
        $rules = ProfileSchema::profileRules(PlatformSetting::CANDIDATE_HEADLINE_MAX);
        $labels = ProfessionalProfileForm::headlineLabels();

        foreach ($fields as $field) {
            $key = $field['key'];
            $server = array_key_first(ProfileInput::profile([$key => 'fixture']));
            $this->assertArrayHasKey($server, $rules, "candidate-professional: $key has no profile rule");
            $this->assertContains($field['type'], ['text', 'rich-text', 'reference', 'reference-multi', 'tags', 'number']);
            if (isset($field['maxlength'])) {
                $rule = $rules[$server];
                $constraints = $rule instanceof FluentRuleContract ? $rule->toArray() : (array) $rule;
                $this->assertContains('max:'.$field['maxlength'], $constraints, "candidate-professional: $key maximum length differs");
            }
            if (isset($field['catalog'])) {
                $this->assertSame([$field['catalog'], $field['valueKey'] ?? 'id'], ProfileSchema::PROFESSIONAL_REFERENCES[$key] ?? null);
            }
            $labels[] = $field['labelKey'];
            if (isset($field['descriptionKey'])) {
                $labels[] = $field['descriptionKey'];
            }
        }

        foreach (array_keys(SystemSeedCatalog::languages()['locales']) as $locale) {
            $entries = $catalog->entries($locale);
            foreach (array_unique($labels) as $label) {
                $this->assertArrayHasKey($label, $entries, "candidate-professional: $label is missing in $locale");
            }
        }
    }

    public function test_the_profile_registry_preserves_configured_labels_and_limits_after_seeding(): void
    {
        $profile = '/api/v1/candidate/profile';
        $settings = '/api/v1/admin/settings';
        $candidate = $this->seeker();
        Sanctum::actingAs($candidate);
        $this->getJson($profile)->assertOk()
            ->assertJsonPath('data.professional_form.code', 'candidate-professional')
            ->assertJsonPath('data.professional_form.fields.0.labelKey', 'candidate.profile.headline')
            ->assertJsonPath('data.professional_form.fields.0.maxlength', 150);
        $this->patchJson($settings, ['candidate_headline_label' => 'profile_title'])->assertForbidden();

        Sanctum::actingAs($this->admin());
        $this->patchJson($settings, ['candidate_headline_label' => 'auth.password'])
            ->assertUnprocessable()->assertJsonValidationErrors(['candidate_headline_label']);
        $this->patchJson($settings, ['candidate_headline_label' => 'profile_title', 'candidate_headline_max' => 80])
            ->assertOk()->assertJsonPath('data.candidate_headline_label', 'profile_title');
        $this->seed(SystemSettingsSeeder::class);
        $this->seed(SystemSettingsSeeder::class);

        Sanctum::actingAs($candidate);
        $this->getJson($profile)->assertOk()
            ->assertJsonPath('data.professional_form.fields.0.labelKey', 'candidate.profile.profileTitle')
            ->assertJsonPath('data.professional_form.fields.0.maxlength', 80)
            ->assertJsonPath('data.field_limits.headline', 80);
        $this->patchJson($profile, ['headline' => str_repeat('ž', 81)])->assertUnprocessable()->assertJsonValidationErrors(['headline']);
        $this->patchJson($profile, ['headline' => str_repeat('ž', 80)])->assertOk()->assertJsonPath('data.profile.headline', str_repeat('ž', 80));
    }

    public function test_headline_clear_action_respects_platform_permissions_and_survives_seeding(): void
    {
        $profile = '/api/v1/candidate/profile';
        $settings = '/api/v1/admin/settings';
        $candidate = $this->seeker();
        $admin = $this->admin();

        $this->seed(SystemSettingsSeeder::class);
        $this->assertDatabaseHas(PlatformSetting::class, ['key' => 'candidate_headline_clearable', 'value' => 'true']);

        Sanctum::actingAs($candidate);
        $this->getJson($profile)->assertOk()
            ->assertJsonPath('data.professional_form.fields.0.clearable', true);
        $this->patchJson($settings, ['candidate_headline_clearable' => false])->assertForbidden();

        Sanctum::actingAs($admin);
        $first = $this->getJson($settings)->assertOk()->assertJsonPath('data.candidate_headline_clearable', true)->json('data.revision');
        $this->patchJson($settings, ['candidate_headline_clearable' => 'unexpected'])
            ->assertUnprocessable()->assertJsonValidationErrors(['candidate_headline_clearable']);
        $next = $this->patchJson($settings, ['revision' => $first, 'candidate_headline_clearable' => false])
            ->assertOk()->assertJsonPath('data.candidate_headline_clearable', false)->json('data.revision');
        $this->assertNotSame($first, $next);
        $this->patchJson($settings, ['revision' => $first, 'candidate_headline_clearable' => true])->assertConflict();
        $this->patchJson($settings, ['candidate_headline_max' => 80])
            ->assertOk()->assertJsonPath('data.candidate_headline_clearable', false);

        $this->seed(SystemSettingsSeeder::class);
        $this->seed(SystemSettingsSeeder::class);
        $this->assertDatabaseHas(PlatformSetting::class, [
            'key' => 'candidate_headline_clearable', 'value' => 'false', 'updated_by' => $admin->id,
        ]);
        $this->assertDatabaseHas(AuditLog::class, ['actor_id' => $admin->id, 'action' => 'platform.settings_updated']);
        $this->getJson('/api/v1/public/settings')->assertOk()->assertJsonMissingPath('data.candidate_headline_clearable');

        Sanctum::actingAs($candidate);
        $this->getJson($profile)->assertOk()
            ->assertJsonPath('data.professional_form.fields.0.clearable', false)
            ->assertJsonPath('data.professional_form.fields.1.clearable', true);
        $this->patchJson($profile, ['headline' => str_repeat('ž', 81)])->assertUnprocessable()->assertJsonValidationErrors(['headline']);
        $this->patchJson($profile, ['headline' => null])->assertOk()->assertJsonPath('data.profile.headline', null);
    }

    public function test_professional_field_action_settings_are_allowlisted_and_seeded_without_overwriting_saved_choices(): void
    {
        $settings = '/api/v1/admin/settings';
        $profile = '/api/v1/candidate/profile';
        $candidate = $this->seeker();
        $options = ['hide_clear' => ['technologies', 'profession'], 'enable_copy' => ['profession'], 'variant' => 'outline',
            'clear_icon' => 'lucide:circle-x', 'copy_first' => true];

        Sanctum::actingAs($candidate);
        $this->patchJson($settings, ['candidate_field_actions' => $options])->assertForbidden();
        $this->patchJson($profile, ['profession' => 'Fixture designer'])->assertOk();
        Sanctum::actingAs($this->admin());
        foreach ([['hide_clear' => ['headline']], ['hide_clear' => ['profession', 'profession']], ['enable_copy' => ['technologies']],
            ['variant' => 'danger'], ['clear_icon' => 'unknown'], ['copy_first' => 1], ['handler' => 'unexpected']] as $invalid) {
            $this->patchJson($settings, ['candidate_field_actions' => $invalid])->assertUnprocessable()
                ->assertJsonValidationErrors(['candidate_field_actions']);
        }
        $this->patchJson($settings, ['candidate_field_actions' => $options])->assertOk()
            ->assertJsonPath('data.candidate_field_actions.enable_copy', ['profession']);
        $this->patchJson($settings, ['candidate_field_actions' => ['copy_first' => false]])->assertOk()
            ->assertJsonPath('data.candidate_field_actions.hide_clear', ['profession', 'technologies'])
            ->assertJsonPath('data.candidate_field_actions.copy_first', false);
        $this->seed(SystemSettingsSeeder::class);
        $this->seed(SystemSettingsSeeder::class);
        $this->getJson('/api/v1/public/settings')->assertOk()->assertJsonMissingPath('data.candidate_field_actions');

        Sanctum::actingAs($candidate);
        $response = $this->getJson($profile)->assertOk()->assertJsonPath('data.profile.profession', 'Fixture designer');
        $fields = array_column($response->json('data.professional_form.fields'), null, 'key');
        $this->assertFalse($fields['profession']['clearable']);
        $this->assertTrue($fields['profession']['copyable']);
        $this->assertFalse($fields['technologies']['clearable']);
        $this->assertFalse($fields['technologies']['copyable']);
        $this->assertSame('outline', $fields['profession']['actionVariant']);
        $this->assertSame('lucide:circle-x', $fields['headline']['clearIcon']);
        $this->assertFalse($fields['profession']['copyFirst']);
        $this->patchJson($profile, ['profession' => str_repeat('x', 151)])->assertUnprocessable()->assertJsonValidationErrors(['profession']);
    }

    public function test_job_field_actions_are_seeded_and_read_through_the_authorized_job_editor(): void
    {
        $settings = '/api/v1/admin/settings';
        $options = '/api/v1/employer/job-form/options';
        $employer = $this->employer();
        $otherEmployer = $this->employer();
        $this->seed(SystemSettingsSeeder::class);

        Sanctum::actingAs($this->seeker());
        $this->getJson($options)->assertForbidden();
        $this->patchJson($settings, ['job_field_actions' => ['enable_reset' => ['openings']]])->assertForbidden();

        Sanctum::actingAs($this->admin());
        $this->getJson($settings)->assertOk()->assertJsonPath('data.job_field_actions.enable_reset', []);
        foreach ([
            ['enable_copy' => ['contact.email']], ['enable_reset' => ['salary.min']], ['hide_clear' => ['title', 'title']],
            ['variant' => 'primary'], ['clear_icon' => 'unknown'], ['copy_first' => 'yes'], ['handler' => 'unexpected'],
        ] as $invalid) {
            $this->patchJson($settings, ['job_field_actions' => $invalid])->assertUnprocessable()
                ->assertJsonValidationErrors('job_field_actions');
        }

        $changes = ['hide_clear' => ['title'], 'enable_copy' => ['title'], 'enable_reset' => ['openings'], 'variant' => 'outline'];
        $this->patchJson($settings, ['job_field_actions' => $changes])->assertOk()
            ->assertJsonPath('data.job_field_actions.hide_clear', ['title']);
        $this->patchJson($settings, ['job_field_actions' => ['copy_first' => true]])->assertOk()
            ->assertJsonPath('data.job_field_actions.enable_copy', ['title']);
        $this->seed(SystemSettingsSeeder::class);
        $this->seed(SystemSettingsSeeder::class);
        $this->getJson('/api/v1/public/settings')->assertOk()->assertJsonMissingPath('data.job_field_actions');

        Sanctum::actingAs($employer);
        $this->getJson($options)->assertOk()
            ->assertJsonPath('data.field_actions', JobFieldActions::settings([...$changes, 'copy_first' => true]));
        $denied = $this->getJson($options.'?company_id='.$otherEmployer->company->id);
        $this->assertContains($denied->status(), [403, 404]);
        $denied->assertJsonMissingPath('data.field_actions');
        $this->postJson('/api/v1/employer/job-form/drafts', ['form' => ['title' => 'New factory', 'openings' => 1001]])
            ->assertCreated();
        $this->postJson('/api/v1/employer/job-form/drafts', ['form' => ['title' => 'No openings', 'openings' => 0]])
            ->assertUnprocessable()->assertJsonValidationErrors('form.openings');
    }

    public function test_job_action_labels_exist_in_every_active_catalog(): void
    {
        $keys = array_column(JobFieldActions::fields(), 'labelKey');
        $keys[] = 'admin.settings.jobFieldActions';
        $keys[] = 'admin.settings.fieldActionField';
        $keys[] = 'admin.settings.fieldActionOverrides';
        $keys[] = 'admin.settings.fieldActionInherit';
        $keys[] = 'admin.settings.fieldActionTooltip';
        $keys[] = 'admin.settings.fieldActionNameTooltip';
        $keys[] = 'admin.settings.fieldActionOrder';
        $keys[] = 'admin.settings.fieldActionCopyLast';
        $catalog = app(UiLanguageCatalog::class);

        foreach (array_keys(SystemSeedCatalog::languages()['locales']) as $locale) {
            foreach ($keys as $key) {
                $this->assertArrayHasKey($key, $catalog->entries($locale), "job-field-actions: $key is missing in $locale");
            }
            $this->assertStringContainsString('{name}', $catalog->entries($locale)['components.inputActions.clearNamed']);
        }
    }

    public function test_field_appearance_inherits_settings_and_rejects_unregistered_overrides(): void
    {
        $settings = '/api/v1/admin/settings';
        $candidate = $this->seeker();
        $employer = $this->employer();
        Sanctum::actingAs($this->admin());

        foreach ([
            [['field' => 'contact.email', 'variant' => 'outline']],
            [['field' => 'openings', 'clear_icon' => 'close'], ['field' => 'openings', 'variant' => 'ghost']],
            [['field' => 'title', 'clear_tooltip' => 'custom.text']],
            [['field' => 'title', 'copy_first' => 1]],
            [['field' => 'title', 'callback' => 'submit']],
            [['field' => 'openings', 'copy_first' => false]],
            [['field' => 'title']],
            ['title' => ['variant' => 'outline']],
        ] as $invalid) {
            $this->patchJson($settings, ['job_field_actions' => ['overrides' => $invalid]])->assertUnprocessable()
                ->assertJsonValidationErrors('job_field_actions');
        }

        $headline = ['field' => 'headline', 'variant' => 'ghost', 'copy_first' => false, 'clear_tooltip' => 'field'];
        $openings = ['field' => 'openings', 'clear_icon' => 'lucide:circle-x', 'clear_tooltip' => 'field'];
        $address = ['field' => 'location.address', 'clear_icon' => 'lucide:circle-x'];
        $this->patchJson($settings, [
            'candidate_field_actions' => ['variant' => 'outline', 'copy_first' => true, 'overrides' => [$headline]],
            'job_field_actions' => ['overrides' => [$openings, $address]],
        ])->assertOk()->assertJsonPath('data.job_field_actions.overrides', [$openings, $address]);
        $this->patchJson($settings, ['job_field_actions' => ['enable_reset' => ['openings']]])->assertOk()
            ->assertJsonPath('data.job_field_actions.overrides', [$openings, $address]);
        $this->seed(SystemSettingsSeeder::class);
        $this->seed(SystemSettingsSeeder::class);

        Sanctum::actingAs($candidate);
        $this->getJson('/api/v1/candidate/profile')->assertOk()
            ->assertJsonPath('data.professional_form.fields.0.actionVariant', 'ghost')
            ->assertJsonPath('data.professional_form.fields.0.copyFirst', false)
            ->assertJsonPath('data.professional_form.fields.0.clearTooltip', 'field')
            ->assertJsonPath('data.professional_form.fields.1.actionVariant', 'outline')
            ->assertJsonPath('data.professional_form.fields.1.clearTooltip', 'action');
        Sanctum::actingAs($employer);
        $this->getJson('/api/v1/employer/job-form/options')->assertOk()
            ->assertJsonPath('data.field_actions.overrides', [$openings, $address])
            ->assertJsonPath('data.field_actions.enable_reset', ['openings']);

        Sanctum::actingAs($this->admin());
        $this->patchJson($settings, ['job_field_actions' => ['overrides' => []]])->assertOk()
            ->assertJsonPath('data.job_field_actions.overrides', [])
            ->assertJsonPath('data.job_field_actions.enable_reset', ['openings'])
            ->assertJsonPath('data.candidate_field_actions.overrides', [$headline]);
    }
}
