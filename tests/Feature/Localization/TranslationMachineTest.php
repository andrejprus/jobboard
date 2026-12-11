<?php

namespace Tests\Feature\Localization;

use App\Actions\TranslationManagement\SaveTranslationDraft;
use App\Data\TranslationManagement\TranslationDraftData;
use App\Enums\Identity\AdminLevel;
use App\Models\Localization\ManagedLocale;
use App\Models\Localization\TranslationVersion;
use App\Models\TranslationManagement\TranslationRevision;
use App\Models\TranslationManagement\TranslationTask;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class TranslationMachineTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/admin/translation-workspace/machine';

    private const WORKSPACE = '/api/v1/admin/translation-workspace';

    private const JOB_KEY = 'navigation.public.jobs';

    public function test_reviewed_translation_memory_runs_with_explicit_confirmation_and_remains_unpublished(): void
    {
        Http::preventStrayRequests();
        $this->registerDutch();
        $this->getJson(self::API.'/providers')->assertUnauthorized();
        $this->actingAs($this->admin(AdminLevel::Translator))->getJson(self::API.'/providers')->assertForbidden();
        $owner = $this->admin();
        $this->actingAs($owner);

        $source = 'navigation.admin.applications';
        $target = 'navigation.employer.candidates';
        $this->workspaceDraft($source, 'Sollicitaties');
        $this->postJson(self::WORKSPACE.'/review', ['locale' => 'nl', 'key' => $source, 'expected_revision' => 1])->assertOk();
        $this->postJson(self::WORKSPACE.'/approve', ['locale' => 'nl', 'key' => $source, 'expected_revision' => 2])->assertOk();

        $id = $this->postJson(self::API.'/preview', [
            'locale' => 'nl', 'provider' => 'memory', 'selection' => 'selected', 'keys' => [$source, $target],
        ])->assertCreated()->assertJsonPath('data.status', 'preview')->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.skipped', 1)->assertJsonPath('data.can_confirm', true)->json('data.id');
        $task = self::API.'/tasks/'.$id;
        $this->postJson($task.'/process')->assertConflict();
        $this->postJson($task.'/confirm')->assertOk()->assertJsonPath('data.status', 'ready');
        $this->postJson($task.'/pause')->assertOk()->assertJsonPath('data.status', 'paused');
        $this->postJson($task.'/process')->assertConflict();
        $this->postJson($task.'/resume')->assertOk()->assertJsonPath('data.status', 'ready');
        $this->postJson($task.'/process')->assertOk()->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.completed', 1)->assertJsonPath('data.characters', 0);

        $this->assertDatabaseHas(TranslationRevision::class, [
            'locale' => 'nl', 'key' => $target, 'text' => 'Sollicitaties',
            'status' => 'machine_translated', 'source' => 'translation_memory',
        ]);
        $this->assertDatabaseCount(TranslationVersion::class, 0);
        $this->getJson(self::API.'/tasks?locale=nl')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->actingAs($this->admin())->getJson($task)->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_remote_failures_are_retryable_and_placeholders_survive_translation(): void
    {
        $this->registerDutch();
        $this->actingAs($this->admin());
        config()->set('translation-providers.deepl.key', 'test-key:fx');
        Http::preventStrayRequests();
        Http::fake([
            'api-free.deepl.com/v2/translate' => Http::sequence()->pushStatus(503)
                ->push(['translations' => [['text' => '<t>Welkom <x>0</x>.</t>']]]),
        ]);

        $key = 'dashboard.candidate.welcome';
        $id = $this->postJson(self::API.'/preview', [
            'locale' => 'nl', 'provider' => 'deepl', 'selection' => 'selected', 'keys' => [$key],
        ])->assertCreated()->assertJsonPath('data.external', true)->json('data.id');
        Http::assertNothingSent();
        $task = self::API.'/tasks/'.$id;
        $this->postJson($task.'/confirm')->assertOk();
        $this->postJson($task.'/process')->assertOk()->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.can_retry', true)->assertJsonPath('data.failed', 1);
        $this->postJson($task.'/retry')->assertOk()->assertJsonPath('data.status', 'ready');
        $completed = $this->postJson($task.'/process')->assertOk()->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.can_process', false);
        $this->assertGreaterThan(0, $completed->json('data.characters'));
        $this->assertDatabaseHas(TranslationRevision::class, [
            'key' => $key, 'status' => 'machine_translated', 'source' => 'machine_translation', 'text' => 'Welkom {name}.',
        ]);
        Http::assertSent(static fn (Request $request): bool => $request->hasHeader('Authorization', 'DeepL-Auth-Key test-key:fx')
            && $request['target_lang'] === 'NL' && $request['text'] === ['<t>Welcome back, <x>0</x></t>']);
        Http::assertSentCount(2);
    }

    public function test_preview_rejects_restricted_text_and_processing_never_overwrites_a_new_draft(): void
    {
        $this->registerDutch();
        $this->actingAs($this->admin());
        config()->set('translation-providers.deepl.key', 'test-key:fx');
        Http::preventStrayRequests();

        $base = ['locale' => 'nl', 'provider' => 'deepl', 'selection' => 'selected'];
        $this->postJson(self::API.'/preview', $base + ['keys' => ['validation.required']])->assertUnprocessable();
        $this->postJson(self::API.'/preview', $base + ['keys' => ['unknown.catalog.key']])->assertUnprocessable();
        $id = $this->postJson(self::API.'/preview', $base + ['keys' => [self::JOB_KEY]])->assertCreated()->json('data.id');
        $this->workspaceDraft(self::JOB_KEY, 'Handmatige vacaturetekst');
        $this->postJson(self::API.'/tasks/'.$id.'/confirm')->assertOk();
        $this->postJson(self::API.'/tasks/'.$id.'/process')->assertOk()->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.skipped', 1)->assertJsonPath('data.errors.0.code', 'revision_changed');
        $this->assertDatabaseCount(TranslationRevision::class, 1);
        Http::assertNothingSent();
    }

    public function test_processing_uses_bounded_chunks_and_recovers_an_expired_claim(): void
    {
        $this->registerDutch();
        $this->actingAs($this->admin());
        config()->set('translation-providers.chunk_size', 1);
        config()->set('translation-providers.deepl.key', 'test-key:fx');
        Http::preventStrayRequests();
        Http::fake([
            'api-free.deepl.com/v2/translate' => Http::sequence()
                ->push(['translations' => [['text' => '<t>Vacatures zoeken</t>']]])
                ->push(['translations' => [['text' => '<t>Opnieuw proberen</t>']]]),
        ]);
        $id = $this->postJson(self::API.'/preview', [
            'locale' => 'nl', 'provider' => 'deepl', 'selection' => 'selected', 'keys' => [self::JOB_KEY, 'common.retry'],
        ])->assertCreated()->json('data.id');
        $task = self::API.'/tasks/'.$id;
        $this->postJson($task.'/confirm')->assertOk();
        TranslationTask::query()->where('id', $id)->update([
            'status' => 'processing', 'lease_token' => 'existing-claim', 'lease_characters' => 15, 'lease_expires_at' => now()->addMinute(),
        ]);
        $this->postJson($task.'/process')->assertConflict();
        Http::assertNothingSent();
        TranslationTask::query()->where('id', $id)->update(['lease_expires_at' => now()->subSecond()]);

        $this->postJson($task.'/process')->assertOk()->assertJsonPath('data.status', 'ready')
            ->assertJsonPath('data.completed', 1)->assertJsonPath('data.remaining', 1)->assertJsonPath('data.uncertain_characters', 15);
        $this->postJson($task.'/process')->assertOk()->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.completed', 2)->assertJsonPath('data.remaining', 0);
        Http::assertSentCount(2);
    }

    public function test_provider_call_runs_outside_task_transaction_and_late_draft_wins(): void
    {
        $this->registerDutch();
        $actor = $this->admin();
        $this->actingAs($actor);
        config()->set('translation-providers.deepl.key', 'test-key:fx');
        Http::preventStrayRequests();
        $level = DB::transactionLevel();
        Http::fake([
            'api-free.deepl.com/v2/translate' => function () use ($level, $actor) {
                $this->assertSame($level, DB::transactionLevel());
                app(SaveTranslationDraft::class)->handle($actor, new TranslationDraftData('nl', self::JOB_KEY, 'Mijn vacaturetekst', 0, null));

                return Http::response(['translations' => [['text' => '<t>Vacatures zoeken</t>']]]);
            },
        ]);
        $id = $this->postJson(self::API.'/preview', [
            'locale' => 'nl', 'provider' => 'deepl', 'selection' => 'selected', 'keys' => [self::JOB_KEY],
        ])->assertCreated()->json('data.id');
        $this->postJson(self::API.'/tasks/'.$id.'/confirm')->assertOk();
        $this->postJson(self::API.'/tasks/'.$id.'/process')->assertOk()->assertJsonPath('data.skipped', 1)
            ->assertJsonPath('data.errors.0.code', 'revision_changed')->assertJsonPath('data.characters', 9);
        $this->assertDatabaseCount(TranslationRevision::class, 1);
        $this->assertDatabaseHas(TranslationRevision::class, ['key' => self::JOB_KEY, 'text' => 'Mijn vacaturetekst', 'status' => 'draft']);
    }

    public function test_unconfigured_provider_and_invalid_provider_response_write_no_revision(): void
    {
        $this->registerDutch();
        $this->actingAs($this->admin());
        config()->set('translation-providers.deepl.key');
        Http::preventStrayRequests();
        $preview = [
            'locale' => 'nl', 'provider' => 'deepl', 'selection' => 'selected', 'keys' => ['dashboard.candidate.welcome'],
        ];
        $this->getJson(self::API.'/providers')->assertOk()->assertJsonPath('data.0.configured', true)
            ->assertJsonPath('data.1.configured', false)->assertJsonMissingPath('data.1.key');
        $this->postJson(self::API.'/preview', $preview)->assertUnprocessable();
        Http::assertNothingSent();

        config()->set('translation-providers.deepl.key', 'test-key:fx');
        Http::fake(['api-free.deepl.com/v2/translate' => Http::response([
            'translations' => [['text' => '<t>Welkom <x>9</x>.</t>']],
        ])]);
        $id = $this->postJson(self::API.'/preview', $preview)->assertCreated()->json('data.id');
        $this->postJson(self::API.'/tasks/'.$id.'/confirm')->assertOk();
        $this->postJson(self::API.'/tasks/'.$id.'/process')->assertOk()->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.errors.0.code', 'invalid_output')->assertJsonPath('data.can_retry', false);
        $this->assertDatabaseCount(TranslationRevision::class, 0);
    }

    private function registerDutch(): void
    {
        ManagedLocale::query()->insert([
            'code' => 'nl', 'name' => 'Nederlands', 'active' => false, 'is_default' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function workspaceDraft(string $key, string $text): void
    {
        $this->putJson(self::WORKSPACE.'/drafts', ['locale' => 'nl', 'key' => $key, 'text' => $text, 'expected_revision' => 0])->assertOk();
    }
}
