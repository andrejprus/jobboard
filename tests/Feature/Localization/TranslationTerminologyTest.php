<?php

namespace Tests\Feature\Localization;

use App\Enums\Identity\AdminLevel;
use App\Enums\TranslationManagement\TranslationDomain;
use App\Services\TranslationManagement\TranslationCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class TranslationTerminologyTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/admin/translation-terminology';

    private const KEY = 'navigation.public.jobs';

    public function test_manager_can_add_search_edit_and_delete_glossary_terms(): void
    {
        $input = [
            'source_locale' => 'en', 'target_locale' => 'lt', 'source_term' => 'Hiring manager',
            'preferred_translation' => 'Atrankos vadovas', 'context' => 'Recruitment',
            'alternatives' => ['Atrankos specialistas'], 'forbidden' => ['Vadybininkas'], 'is_required' => true,
        ];
        $this->getJson(self::API.'/glossary?target_locale=lt')->assertUnauthorized();
        $this->actingAs($this->admin(AdminLevel::TranslationManager));
        $id = $this->postJson(self::API.'/glossary', $input)->assertCreated()
            ->assertJsonPath('data.preferred_translation', 'Atrankos vadovas')
            ->assertJsonPath('data.is_required', true)->json('data.id');
        $this->postJson(self::API.'/glossary', [...$input, 'source_term' => 'HIRING   MANAGER'])
            ->assertUnprocessable()->assertJsonValidationErrors('source_term');
        $this->getJson(self::API.'/glossary?target_locale=lt&q='.rawurlencode('ATRANKOS'))
            ->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.forbidden', ['Vadybininkas']);
        $this->getJson(self::API.'/glossary?target_locale=lt&q=%25')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson(self::API.'/glossary', [...$input, 'source_term' => '<b>HTML</b>'])
            ->assertUnprocessable()->assertJsonValidationErrors('source_term');
        $this->postJson(self::API.'/glossary', [...$input, 'source_term' => "\u{00a0}", 'alternatives' => ['&lt;b&gt;text&lt;/b&gt;']])
            ->assertUnprocessable()->assertJsonValidationErrors(['source_term', 'alternatives.0']);
        $this->patchJson(self::API.'/glossary/'.$id, [...$input, 'preferred_translation' => 'Samdos vadovas'])
            ->assertOk()->assertJsonPath('data.preferred_translation', 'Samdos vadovas');

        $translator = $this->admin(AdminLevel::Translator);
        $this->grant($translator->id, 'lt', TranslationDomain::Frontend);
        $this->actingAs($translator)->getJson(self::API.'/glossary?target_locale=lt')->assertOk()->assertJsonCount(1, 'data');
        $languages = collect($this->getJson(self::API.'/languages')->assertOk()->json('data'))->keyBy('code');
        $this->assertTrue($languages['lt']['available_as_target']);
        $this->assertFalse($languages['de']['available_as_target']);
        $this->getJson(self::API.'/glossary?target_locale=de')->assertForbidden();
        $this->patchJson(self::API.'/glossary/'.$id, $input)->assertForbidden();
        $this->deleteJson(self::API.'/glossary/'.$id)->assertForbidden();
        $this->actingAs($this->admin())->deleteJson(self::API.'/glossary/'.$id)->assertNoContent();
        $this->getJson(self::API.'/glossary?target_locale=lt')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_memory_matches_current_catalog_and_only_returns_reviewed_translations_in_scope(): void
    {
        $this->actingAs($this->admin());
        $definition = app(TranslationCatalog::class)->definition(self::KEY);
        $lookup = ['target_locale' => 'lt', 'source_text' => mb_strtoupper($definition->sourceText), 'domain' => $definition->domain->value];
        $input = ['locale' => 'lt', 'key' => self::KEY, 'expected_revision' => 0];
        $this->putJson('/api/v1/admin/translation-workspace/drafts', $input + ['text' => 'Patikrintos darbo vietos'])->assertOk();
        $this->postJson(self::API.'/memory', $lookup)->assertOk()->assertJsonCount(0, 'data');
        foreach (['review' => 1, 'approve' => 2] as $transition => $revision) {
            $this->postJson('/api/v1/admin/translation-workspace/'.$transition, [
                ...$input, 'expected_revision' => $revision,
            ])->assertOk();
        }

        $this->postJson(self::API.'/memory', $lookup)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.key', self::KEY)
            ->assertJsonPath('data.0.target_text', 'Patikrintos darbo vietos');
        $this->postJson(self::API.'/memory', [...$lookup, 'source_text' => 'Other source'])->assertOk()->assertJsonCount(0, 'data');

        $translator = $this->admin(AdminLevel::Translator);
        $this->grant($translator->id, 'lt', TranslationDomain::Validation);
        $this->actingAs($translator)->postJson(self::API.'/memory', $lookup)->assertForbidden();
        $this->postJson(self::API.'/memory', array_diff_key($lookup, ['domain' => true]))
            ->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($this->admin());
        DB::table('translation_revisions')->where('key', self::KEY)->update(['source_hash' => str_repeat('0', 64)]);
        $this->postJson(self::API.'/memory', $lookup)->assertOk()->assertJsonCount(0, 'data');
        DB::table('translation_revisions')->where('key', self::KEY)->update(['source_hash' => $definition->sourceHash()]);
        $this->postJson('/api/v1/admin/translation-workspace/reject', [...$input, 'expected_revision' => 3])->assertOk();
        $this->postJson(self::API.'/memory', $lookup)->assertOk()->assertJsonCount(0, 'data');
    }

    private function grant(int $userId, string $locale, TranslationDomain $domain): void
    {
        DB::table('translator_grants')->insert([
            'user_id' => $userId,
            'locales' => json_encode([$locale], JSON_THROW_ON_ERROR),
            'domains' => json_encode([$domain->value], JSON_THROW_ON_ERROR),
        ]);
    }
}
