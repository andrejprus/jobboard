<?php

namespace Tests\Feature\Localization;

use App\Enums\Identity\AdminLevel;
use App\Enums\TranslationManagement\TranslationDomain;
use App\Models\Localization\TranslatorGrant;
use App\Models\TranslationManagement\TranslationRevision;
use App\Services\TranslationManagement\Providers\MemoryProvider;
use App\Services\TranslationManagement\TranslationCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        TranslationRevision::query()->where('key', self::KEY)->update(['source_hash' => str_repeat('0', 64)]);
        $this->postJson(self::API.'/memory', $lookup)->assertOk()->assertJsonCount(0, 'data');
        TranslationRevision::query()->where('key', self::KEY)->update(['source_hash' => $definition->sourceHash()]);
        $this->postJson('/api/v1/admin/translation-workspace/reject', [...$input, 'expected_revision' => 3])->assertOk();
        $this->postJson(self::API.'/memory', $lookup)->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_similar_memory_is_opt_in_and_sorts_exact_matches_before_newer_reviews(): void
    {
        $this->actingAs($this->admin());
        $similar = 'auth.findJob';
        $this->reviewed(self::KEY, 'Raskite skelbimus');
        $this->reviewed($similar, 'Raskite darbą');
        $input = ['target_locale' => 'lt', 'source_text' => 'Find Jobs', 'domain' => TranslationDomain::Frontend->value];

        $this->postJson(self::API.'/memory', $input)->assertOk()->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.match');
        $optIn = $input + ['include_similar' => true];
        $response = $this->postJson(self::API.'/memory', $optIn)->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.key', self::KEY)->assertJsonPath('data.0.match', 'exact')->assertJsonPath('data.0.score', 100)
            ->assertJsonPath('data.1.key', $similar)->assertJsonPath('data.1.match', 'similar')->assertJsonPath('data.1.target_text', 'Raskite darbą');
        $this->assertLessThan(100, $response->json('data.1.score'));
        $this->postJson(self::API.'/memory', [...$optIn, 'include_similar' => 'invalid'])->assertUnprocessable();
        $this->postJson(self::API.'/memory', [...$optIn, 'source_text' => str_repeat('Find Jobs ', 40)])
            ->assertOk()->assertJsonCount(0, 'data');
        $this->postJson(self::API.'/memory', [...$optIn, 'target_locale' => 'de'])->assertOk()->assertJsonCount(0, 'data');

        $translator = $this->admin(AdminLevel::Translator);
        $this->grant($translator->id, 'lt', TranslationDomain::Validation);
        $this->actingAs($translator)->postJson(self::API.'/memory', $optIn)->assertForbidden();
        $this->postJson(self::API.'/memory', [...$optIn, 'domain' => null])->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_similar_memory_does_not_fall_back_to_older_review_after_new_review_is_outdated_or_rejected(): void
    {
        $actor = $this->admin();
        $this->actingAs($actor);
        $key = 'auth.findJob';
        $this->reviewed($key, 'Ankstesnis vertimas');
        $requested = app(TranslationCatalog::class)->definition(self::KEY);
        $automatic = app(MemoryProvider::class)->translate($actor, 'lt', [self::KEY => $requested]);
        $this->assertNull($automatic->results[self::KEY]->text);
        $this->assertSame('not_in_memory', $automatic->results[self::KEY]->code);
        $draft = ['locale' => 'lt', 'key' => $key, 'expected_revision' => 3];
        $this->putJson('/api/v1/admin/translation-workspace/drafts', $draft + ['text' => 'Naujas vertimas'])->assertOk();
        $lookup = ['target_locale' => 'lt', 'source_text' => 'Find Jobs', 'include_similar' => true];
        $this->postJson(self::API.'/memory', $lookup)->assertOk()->assertJsonPath('data.0.target_text', 'Ankstesnis vertimas');
        $this->postJson('/api/v1/admin/translation-workspace/review', [...$draft, 'expected_revision' => 4])->assertOk();
        $this->postJson('/api/v1/admin/translation-workspace/approve', [...$draft, 'expected_revision' => 5])->assertOk();
        $this->postJson(self::API.'/memory', $lookup)->assertOk()->assertJsonPath('data.0.target_text', 'Naujas vertimas');

        $latestReview = TranslationRevision::query()->where('key', $key)->where('revision', 6);
        $latestReview->update(['source_hash' => str_repeat('0', 64)]);
        $this->postJson(self::API.'/memory', $lookup)->assertOk()->assertJsonCount(0, 'data');
        $latestReview->update(['source_hash' => app(TranslationCatalog::class)->definition($key)->sourceHash()]);
        $this->postJson('/api/v1/admin/translation-workspace/reject', [...$draft, 'expected_revision' => 6])->assertOk();
        $this->postJson(self::API.'/memory', $lookup)->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_glossary_matches_whole_terms_for_a_catalog_key_in_the_allowed_domain(): void
    {
        $this->actingAs($this->admin());
        $key = 'jobs.search.total';
        foreach ([
            ['source_locale' => 'en', 'source_term' => 'Vacancies', 'preferred_translation' => 'Laisvos darbo vietos'],
            ['source_locale' => 'en', 'source_term' => 'Vacanc', 'preferred_translation' => 'Dalinis sutapimas'],
            ['source_locale' => 'de', 'source_term' => 'Vacancies', 'preferred_translation' => 'Kitos kalbos įrašas'],
        ] as $entry) {
            $this->postJson(self::API.'/glossary', $entry + ['target_locale' => 'lt', 'context' => 'Search'])
                ->assertCreated();
        }
        $context = self::API.'/glossary?target_locale=lt&source_key='.$key;
        $this->getJson($context)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.preferred_translation', 'Laisvos darbo vietos');
        $this->getJson(self::API.'/glossary?target_locale=lt&source_key=jobs.unknownFixture')->assertNotFound();

        $translator = $this->admin(AdminLevel::Translator);
        $this->grant($translator->id, 'lt', TranslationDomain::Emails);
        $this->actingAs($translator)->getJson($context)->assertForbidden();
    }

    public function test_glossary_queries_treat_percent_and_underscore_as_literal_characters(): void
    {
        $this->actingAs($this->admin());
        foreach ([
            ['source_term' => 'Internal API', 'preferred_translation' => 'C_ API'],
            ['source_term' => 'Cx API', 'preferred_translation' => 'Kita sąsaja'],
            ['source_term' => '100% remote', 'preferred_translation' => 'Visiškai nuotolinis'],
            ['source_term' => '1000 remote', 'preferred_translation' => 'Kitas įrašas'],
        ] as $entry) {
            $this->postJson(self::API.'/glossary', $entry + ['source_locale' => 'en', 'target_locale' => 'lt'])
                ->assertCreated();
        }

        $glossary = self::API.'/glossary?target_locale=lt&q=';
        $this->getJson($glossary.rawurlencode('C_ API'))->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.source_term', 'Internal API');
        $this->getJson($glossary.rawurlencode('100%'))->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.source_term', '100% remote');
    }

    private function grant(int $userId, string $locale, TranslationDomain $domain): void
    {
        TranslatorGrant::query()->create([
            'user_id' => $userId,
            'locales' => [$locale],
            'domains' => [$domain->value],
        ]);
    }

    private function reviewed(string $key, string $text): void
    {
        $entry = ['locale' => 'lt', 'key' => $key];
        $workspace = '/api/v1/admin/translation-workspace';
        $this->putJson($workspace.'/drafts', $entry + ['expected_revision' => 0, 'text' => $text])->assertOk();
        $this->postJson($workspace.'/review', $entry + ['expected_revision' => 1])->assertOk();
        $this->postJson($workspace.'/approve', $entry + ['expected_revision' => 2])->assertOk();
    }
}
