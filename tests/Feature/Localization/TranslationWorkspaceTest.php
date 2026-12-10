<?php

namespace Tests\Feature\Localization;

use App\Enums\Identity\AdminLevel;
use App\Services\Localization\ManagedLanguage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
        $old = $this->getJson($public)->assertOk()->json('data.entries.'.self::KEY);
        $input = ['locale' => 'lt', 'key' => self::KEY, 'expected_revision' => 0];

        $this->putJson(self::API.'/drafts', $input + ['text' => 'Nauji darbo pasiūlymai'])
            ->assertOk()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.revision', 1);
        $this->getJson($public)->assertOk()->assertJsonPath('data.entries.'.self::KEY, $old);
        $this->putJson(self::API.'/drafts', $input + ['text' => 'Pasenęs pakeitimas'])->assertConflict();
        $this->postJson(self::API.'/publish', [...$input, 'expected_revision' => 1])->assertConflict();
        $this->postJson(self::API.'/review', [...$input, 'expected_revision' => 1])->assertOk()
            ->assertJsonPath('data.status', 'needs_review');
        $this->postJson(self::API.'/approve', [...$input, 'expected_revision' => 2])->assertOk()
            ->assertJsonPath('data.status', 'approved');
        $this->getJson($public)->assertOk()->assertJsonPath('data.entries.'.self::KEY, $old);
        $this->postJson(self::API.'/publish', [...$input, 'expected_revision' => 3])->assertOk()
            ->assertJsonPath('data.status', 'published')->assertJsonPath('data.revision', 4);
        $this->getJson($public)->assertOk()->assertJsonPath('data.entries.'.self::KEY, 'Nauji darbo pasiūlymai')
            ->assertJsonPath('data.entries.common.retry', 'Bandyti iš naujo');
        $this->postJson(self::API.'/restore', [...$input, 'expected_revision' => 4, 'restore_revision' => 1])->assertOk()
            ->assertJsonPath('data.status', 'draft')->assertJsonPath('data.revision', 5);
        $this->getJson($public)->assertOk()->assertJsonPath('data.entries.'.self::KEY, 'Nauji darbo pasiūlymai');
        $this->getJson(self::API.'/history?locale=lt&key='.self::KEY)->assertOk()
            ->assertJsonCount(5, 'data')->assertJsonPath('data.0.previous_status', 'published');
        $this->postJson(self::API.'/reset', [...$input, 'expected_revision' => 5])->assertOk();
        $this->getJson($public)->assertOk()->assertJsonPath('data.entries.'.self::KEY, $old)
            ->assertJsonPath('data.entries.common.retry', 'Bandyti iš naujo');
        $this->assertDatabaseCount('translation_versions', 3);
    }

    public function test_scope_read_write_and_review_are_checked_independently(): void
    {
        $this->getJson(self::API.'?locale=en')->assertUnauthorized();
        $this->actingAs($this->seeker())->getJson(self::API.'?locale=en')->assertForbidden();

        $translator = $this->admin('translator');
        $this->actingAs($translator);
        $input = ['locale' => 'en', 'key' => self::KEY, 'expected_revision' => 0];
        $this->putJson(self::API.'/drafts', $input + ['text' => 'Open jobs'])->assertOk();
        $this->postJson(self::API.'/review', [...$input, 'expected_revision' => 1])->assertOk();
        $this->postJson(self::API.'/approve', [...$input, 'expected_revision' => 2])->assertForbidden();
        $this->postJson(self::API.'/publish', [...$input, 'expected_revision' => 2])->assertForbidden();
        $this->assertDatabaseCount('translation_versions', 0);
    }

    public function test_dry_run_and_atomic_import_validate_known_keys_and_parameters(): void
    {
        $this->actingAs($this->admin(AdminLevel::Owner));
        $valid = ['locale' => 'lt', 'entries' => [self::KEY => 'Atviri darbo pasiūlymai']];
        $this->postJson(self::API.'/import', $valid + ['dry_run' => true])->assertOk()
            ->assertJsonPath('data.valid', 1)->assertJsonPath('data.imported', 0);
        $this->assertDatabaseCount('translation_revisions', 0);
        $this->postJson(self::API.'/import', [...$valid, 'entries' => [
            self::KEY => 'Atviri darbo pasiūlymai',
            'unknown.catalog_key' => 'Unknown',
            'validation.min.string' => 'Invalid minimum',
        ], 'dry_run' => false])->assertUnprocessable();
        $this->assertDatabaseCount('translation_revisions', 0);
        $this->putJson(self::API.'/drafts', ['locale' => 'lt', 'key' => self::KEY, 'text' => '<b>HTML</b>', 'expected_revision' => 0])
            ->assertUnprocessable()->assertJsonValidationErrors('text');

        $this->postJson(self::API.'/import', $valid + ['dry_run' => false])->assertOk()
            ->assertJsonPath('data.imported', 1);
        $this->getJson(self::API.'?locale=lt&group=navigation&q=public.jobs&status=draft')
            ->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.key', self::KEY)->assertJsonPath('data.0.source', 'imported');
        $this->getJson(self::API.'/overview?locale=lt')->assertOk()->assertJsonPath('data.languages.0.draft', 1);
        $this->assertDatabaseCount('translation_versions', 0);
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
        $this->assertSame(1, DB::table('translation_versions')->where('locale', 'lt')->count());
    }
}
