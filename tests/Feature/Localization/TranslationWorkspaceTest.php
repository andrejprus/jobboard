<?php

namespace Tests\Feature\Localization;

use App\Enums\Identity\AdminLevel;
use App\Enums\TranslationManagement\TranslationDomain;
use App\Models\Localization\TranslationVersion;
use App\Models\Localization\TranslatorGrant;
use App\Models\TranslationManagement\TranslationRevision;
use App\Services\Localization\ManagedLanguage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class TranslationWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/admin/translation-workspace';

    private const KEY = 'navigation.public.jobs';

    public function test_a_revision_is_private_until_publication_and_restore_preserves_history(): void
    {
        $this->actingAs($this->admin());
        $this->putJson('/api/v1/admin/translations/lt', [
            'entries' => ['common.retry' => 'Bandyti iš naujo'],
        ])->assertOk();
        $public = '/api/v1/public/translations/lt?groups[]=navigation&groups[]=common';
        $old = $this->getJson($public)->assertOk()->json('data.entries')[self::KEY];
        $input = ['locale' => 'lt', 'key' => self::KEY, 'expected_revision' => 0];

        $this->putJson(self::API.'/drafts', $input + ['text' => 'Nauji darbo pasiūlymai'])
            ->assertOk()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.revision', 1);
        $this->getJson($public)->assertOk()->assertJsonFragment([self::KEY => $old]);
        $this->putJson(self::API.'/drafts', $input + ['text' => 'Pasenęs pakeitimas'])->assertConflict();
        $this->postJson(self::API.'/publish', [...$input, 'expected_revision' => 1])->assertConflict();
        $this->postJson(self::API.'/review', [...$input, 'expected_revision' => 1])->assertOk()
            ->assertJsonPath('data.status', 'needs_review');
        $this->postJson(self::API.'/approve', [...$input, 'expected_revision' => 2])->assertOk()
            ->assertJsonPath('data.status', 'approved');
        $this->getJson($public)->assertOk()->assertJsonFragment([self::KEY => $old]);
        $this->postJson(self::API.'/publish', [...$input, 'expected_revision' => 3])->assertOk()
            ->assertJsonPath('data.status', 'published')->assertJsonPath('data.revision', 4);
        $this->getJson($public)->assertOk()->assertJsonFragment([self::KEY => 'Nauji darbo pasiūlymai', 'common.retry' => 'Bandyti iš naujo']);
        $this->postJson(self::API.'/restore', [...$input, 'expected_revision' => 4, 'restore_revision' => 1])->assertOk()
            ->assertJsonPath('data.status', 'draft')->assertJsonPath('data.revision', 5);
        $this->getJson($public)->assertOk()->assertJsonFragment([self::KEY => 'Nauji darbo pasiūlymai']);
        $this->getJson(self::API.'/history?locale=lt&key='.self::KEY)->assertOk()
            ->assertJsonCount(5, 'data')->assertJsonPath('data.0.previous_status', 'published');
        $this->postJson(self::API.'/reset', [...$input, 'expected_revision' => 5])->assertOk();
        $this->getJson($public)->assertOk()->assertJsonFragment([self::KEY => $old, 'common.retry' => 'Bandyti iš naujo']);
        $this->assertDatabaseCount(TranslationVersion::class, 3);
    }

    public function test_scope_read_write_and_review_are_checked_independently(): void
    {
        $this->getJson(self::API.'?locale=en')->assertUnauthorized();
        $this->actingAs($this->seeker())->getJson(self::API.'?locale=en')->assertForbidden();

        $translator = $this->admin(AdminLevel::Translator);
        $this->actingAs($translator);
        $this->getJson(self::API.'?locale=en')->assertForbidden();
        TranslatorGrant::query()->insert([
            'user_id' => $translator->id,
            'locales' => json_encode(['en'], JSON_THROW_ON_ERROR),
            'domains' => json_encode([TranslationDomain::Frontend->value], JSON_THROW_ON_ERROR),
        ]);
        $this->getJson(self::API.'?locale=en&per_page=1')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.domain', TranslationDomain::Frontend->value);
        $this->getJson(self::API.'?locale=lt')->assertForbidden();
        $this->getJson(self::API.'?locale=en&domain=validation')->assertForbidden();
        $this->getJson(self::API.'/history?locale=en&key=validation.required')->assertForbidden();
        $input = ['locale' => 'en', 'key' => self::KEY, 'expected_revision' => 0];
        $this->putJson(self::API.'/drafts', [...$input, 'key' => 'validation.required', 'text' => ':attribute is required.'])
            ->assertForbidden();
        $this->putJson(self::API.'/drafts', $input + ['text' => 'Open jobs'])->assertOk();
        $this->postJson(self::API.'/review', [...$input, 'expected_revision' => 1])->assertOk();
        $this->postJson(self::API.'/approve', [...$input, 'expected_revision' => 2])->assertForbidden();
        $this->postJson(self::API.'/publish', [...$input, 'expected_revision' => 2])->assertForbidden();
        $reviewer = $this->admin(AdminLevel::TranslationReviewer);
        TranslatorGrant::query()->insert([
            'user_id' => $reviewer->id,
            'locales' => json_encode(['en'], JSON_THROW_ON_ERROR),
            'domains' => json_encode([TranslationDomain::Frontend->value], JSON_THROW_ON_ERROR),
        ]);
        $this->actingAs($reviewer)->postJson(self::API.'/reject', [...$input, 'expected_revision' => 2])->assertOk()
            ->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.reviewed_by', $reviewer->id);
        $this->postJson(self::API.'/publish', [...$input, 'expected_revision' => 3])->assertForbidden();
        $this->assertDatabaseCount(TranslationVersion::class, 0);
    }

    public function test_dry_run_and_atomic_import_validate_known_keys_and_parameters(): void
    {
        $this->actingAs($this->admin(AdminLevel::Owner));
        $valid = ['locale' => 'lt', 'entries' => [self::KEY => 'Atviri darbo pasiūlymai']];
        $this->postJson(self::API.'/import', $valid + ['dry_run' => true])->assertOk()
            ->assertJsonPath('data.valid', 1)->assertJsonPath('data.imported', 0);
        $this->assertDatabaseCount(TranslationRevision::class, 0);
        $this->postJson(self::API.'/import', [...$valid, 'entries' => [
            self::KEY => 'Atviri darbo pasiūlymai',
            'unknown.catalog_key' => 'Unknown',
            'validation.min.string' => 'Invalid minimum',
        ], 'dry_run' => false])->assertUnprocessable();
        $this->assertDatabaseCount(TranslationRevision::class, 0);
        $this->putJson(self::API.'/drafts', ['locale' => 'lt', 'key' => self::KEY, 'text' => '<b>HTML</b>', 'expected_revision' => 0])
            ->assertUnprocessable()->assertJsonValidationErrors('text');

        $this->postJson(self::API.'/import', $valid + ['dry_run' => false])->assertOk()
            ->assertJsonPath('data.imported', 1);
        $export = $this->getJson(self::API.'/export?locale=lt')->assertOk()->json('data.entries');
        $this->assertArrayHasKey(self::KEY, $export);
        $this->assertNotSame('Atviri darbo pasiūlymai', $export[self::KEY]);
        $this->getJson(self::API.'?locale=lt&group=navigation&q=public.jobs&status=draft')
            ->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.key', self::KEY)->assertJsonPath('data.0.source', 'imported');
        $this->getJson(self::API.'/overview?locale=lt')->assertOk()->assertJsonPath('data.languages.0.draft', 1);
        $this->assertDatabaseCount(TranslationVersion::class, 0);
    }

    public function test_publication_updates_the_laravel_translator_without_installing_a_dictionary_file(): void
    {
        $this->actingAs($this->admin());
        $input = ['locale' => 'lt', 'key' => 'validation.required', 'expected_revision' => 0];
        $this->putJson(self::API.'/drafts', $input + ['text' => 'Laukas :attribute yra privalomas.'])->assertOk();
        foreach (['review' => 1, 'approve' => 2, 'publish' => 3] as $transition => $revision) {
            $this->postJson(self::API.'/'.$transition, [...$input, 'expected_revision' => $revision])->assertOk();
        }
        $translator = app(ManagedLanguage::class)->translatorFor('lt');
        $this->assertSame('Laukas pavadinimas yra privalomas.', $translator->get('validation.required', ['attribute' => 'pavadinimas']));
        $this->assertSame(1, TranslationVersion::query()->where('locale', 'lt')->count());
    }

    public function test_workflow_requires_safe_message_syntax_and_bounds_short_labels(): void
    {
        $this->actingAs($this->admin());
        $locale = ['locale' => 'lt', 'expected_revision' => 0];
        $plural = $locale + ['key' => 'messages.preview.attachments'];
        foreach (['Priedai {count}', 'Priedas | Priedai { count }', 'Priedas | Priedai {count}}'] as $text) {
            $this->putJson(self::API.'/drafts', $plural + ['text' => $text])->assertUnprocessable()
                ->assertJsonValidationErrors('text');
        }
        $this->putJson(self::API.'/drafts', $locale + ['key' => self::KEY, 'text' => str_repeat('D', 201)])
            ->assertUnprocessable()->assertJsonValidationErrors('text');
        $this->putJson(self::API.'/drafts', $locale + ['key' => self::KEY, 'text' => '&lt;span&gt;Pasiūlymai'])
            ->assertUnprocessable()->assertJsonValidationErrors('text');
        $this->putJson(self::API.'/drafts', $locale + ['key' => self::KEY, 'text' => '@:messages.preview.attachments'])
            ->assertUnprocessable()->assertJsonValidationErrors('text');
        $this->assertDatabaseCount(TranslationRevision::class, 0);

        $this->putJson(self::API.'/drafts', $plural + ['text' => 'Priedas | {count} priedai | {count} priedo | {count} priedų'])
            ->assertOk()->assertJsonPath('data.revision', 1);
    }

    public function test_new_source_blocks_publication_until_the_translation_is_reviewed_again(): void
    {
        $this->actingAs($this->admin());
        $input = ['locale' => 'lt', 'key' => self::KEY, 'expected_revision' => 0];
        $this->putJson(self::API.'/drafts', $input + ['text' => 'Darbo pasiūlymai'])->assertOk();
        $this->postJson(self::API.'/review', [...$input, 'expected_revision' => 1])->assertOk();
        $this->postJson(self::API.'/approve', [...$input, 'expected_revision' => 2])->assertOk();
        TranslationRevision::query()->where('locale', 'lt')->where('key', self::KEY)->where('revision', 3)
            ->update(['source_hash' => str_repeat('0', 64)]);

        $this->getJson(self::API.'?locale=lt&status=outdated&q=public.jobs')
            ->assertOk()->assertJsonPath('data.0.status', 'outdated');
        $this->postJson(self::API.'/publish', [...$input, 'expected_revision' => 3])->assertConflict();
        $this->assertDatabaseCount(TranslationVersion::class, 0);

        $this->putJson(self::API.'/drafts', [...$input, 'expected_revision' => 3, 'text' => 'Naujausi darbo pasiūlymai'])
            ->assertOk()->assertJsonPath('data.previous_status', 'outdated');
        $this->postJson(self::API.'/review', [...$input, 'expected_revision' => 4])->assertOk();
        $this->postJson(self::API.'/approve', [...$input, 'expected_revision' => 5])->assertOk();
        $this->postJson(self::API.'/publish', [...$input, 'expected_revision' => 6])->assertOk();
    }

    public function test_enum_branches_are_lazy_scoped_and_show_coverage_without_drafts(): void
    {
        $this->actingAs($this->admin());
        $this->getJson(self::API.'/enums?locale=lt')->assertOk()
            ->assertJsonFragment(['group' => 'job_status', 'module' => 'Jobs'])
            ->assertJsonMissingPath('data.0.cases');
        $groupUrl = self::API.'/enums/job_status?locale=lt';
        $cases = $this->getJson($groupUrl)->assertOk()->json('data.cases');
        $case = collect($cases)->firstWhere('value', 'active');
        $this->assertSame('enums.job_status.active.label', $case['translation_key']);
        $this->assertNotEmpty($case['label']);
        $this->assertGreaterThan(1, $case['total_languages']);
        $this->getJson(self::API.'/enums/unknown?locale=lt')->assertNotFound();

        $translator = $this->admin(AdminLevel::Translator);
        TranslatorGrant::query()->insert([
            'user_id' => $translator->id,
            'locales' => json_encode(['lt'], JSON_THROW_ON_ERROR),
            'domains' => json_encode([TranslationDomain::Enums->value], JSON_THROW_ON_ERROR),
        ]);
        $this->actingAs($translator)->getJson(self::API.'/enums?locale=en')->assertForbidden();
        $this->putJson(self::API.'/drafts', [
            'locale' => 'lt', 'key' => $case['translation_key'], 'expected_revision' => 0, 'text' => 'Paskelbta redaktoriaus',
        ])->assertOk();
        $updated = collect($this->getJson($groupUrl)->assertOk()->json('data.cases'))->firstWhere('value', 'active');
        $this->assertSame($case['label'], $updated['label']);
        $this->assertSame('draft', $updated['status']);
        $this->assertSame(1, $updated['total_languages']);
    }

    public function test_reset_removes_both_the_canonical_override_and_its_legacy_alias(): void
    {
        $this->actingAs($this->admin());
        $legacy = 'enums.work_mode.hybrid';
        $canonical = $legacy.'.label';
        $public = '/api/v1/public/translations/lt?groups[]=enums';
        $default = $this->getJson($public)->assertOk()->json('data.entries')[$canonical];
        $this->putJson('/api/v1/admin/translations/lt', [
            'entries' => [$legacy => 'Ankstesnė etiketė'],
        ])->assertOk();
        $this->getJson(self::API.'?locale=lt&q=work_mode.hybrid')
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.key', $canonical)
            ->assertJsonPath('data.0.published_text', 'Ankstesnė etiketė');
        $this->getJson($public)->assertOk()->assertJsonFragment([$canonical => 'Ankstesnė etiketė']);

        $this->postJson(self::API.'/reset', ['locale' => 'lt', 'key' => $canonical, 'expected_revision' => 0])->assertOk();
        $this->getJson($public)->assertOk()->assertJsonFragment([$canonical => $default, $legacy => $default]);
        $this->assertDatabaseCount(TranslationVersion::class, 2);
    }

    public function test_bulk_publication_is_atomic_and_uses_one_snapshot(): void
    {
        $this->actingAs($this->admin());
        $keys = [self::KEY => 'Atviri darbo pasiūlymai', 'common.retry' => 'Pamėginti dar kartą'];
        foreach ($keys as $key => $text) {
            $input = ['locale' => 'lt', 'key' => $key];
            $this->putJson(self::API.'/drafts', $input + ['text' => $text, 'expected_revision' => 0])->assertOk();
            $this->postJson(self::API.'/review', $input + ['expected_revision' => 1])->assertOk();
            $this->postJson(self::API.'/approve', $input + ['expected_revision' => 2])->assertOk();
        }

        $rows = array_map(fn (string $key): array => ['key' => $key, 'expected_revision' => 3], array_keys($keys));
        $this->postJson(self::API.'/bulk', [
            'locale' => 'lt', 'transition' => 'publish',
            'items' => [$rows[0], [...$rows[1], 'expected_revision' => 2]],
        ])->assertConflict();
        $this->assertDatabaseCount(TranslationRevision::class, 6);
        $this->assertDatabaseCount(TranslationVersion::class, 0);

        $this->postJson(self::API.'/bulk', [
            'locale' => 'lt', 'transition' => 'publish', 'items' => $rows,
        ])->assertOk()->assertJsonCount(2, 'data');
        $this->assertDatabaseCount(TranslationVersion::class, 1);
        $this->getJson('/api/v1/public/translations/lt?groups[]=navigation&groups[]=common')
            ->assertOk()->assertJsonFragment($keys);
    }
}
