<?php

namespace App\Actions\TranslationManagement;

use App\Data\TranslationManagement\MachineTranslationBatch;
use App\Data\TranslationManagement\MachineTranslationClaim;
use App\Data\TranslationManagement\TranslationEntry;
use App\Enums\TranslationManagement\TranslationStatus;
use App\Enums\TranslationManagement\TranslationTaskItemStatus;
use App\Enums\TranslationManagement\TranslationTaskStatus;
use App\Exceptions\ApiProblem;
use App\Models\TranslationManagement\TranslationTask;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use App\Services\Localization\TranslationAccess;
use App\Services\TranslationManagement\Providers\DeepLProvider;
use App\Services\TranslationManagement\Providers\MachineProviderManager;
use App\Services\TranslationManagement\TranslationCatalog;
use App\Services\TranslationManagement\TranslationQuality;
use App\Services\TranslationManagement\TranslationWrites;
use Illuminate\Support\Str;

/** @phpstan-import-type Item from TranslationTask */
final readonly class ProcessMachineTranslation
{
    private const LEASE_SECONDS = 40;

    public function __construct(
        private ManageMachineTranslation $tasks,
        private PlanMachineTranslation $plans,
        private TranslationCatalog $catalog,
        private TranslationWrites $writes,
        private TranslationQuality $quality,
        private MachineProviderManager $providers,
        private AuditLogger $audit,
    ) {}

    public function handle(User $actor, int $id): TranslationTask
    {
        $claim = $this->claim($actor, $id);
        $task = $claim->task;
        if ($claim->indices === []) {
            return $task;
        }

        $entries = $this->entries($actor, $claim);
        $definitions = [];
        foreach ($claim->indices as $index) {
            $item = $task->items[$index];
            $entry = $entries[$item['key']] ?? null;
            if ($entry !== null && $this->invalidated($item, $entry) === null) {
                $definitions[$item['key']] = $entry->definition;
            }
        }

        $batch = $this->providers->translate($actor, $task->provider, $task->locale, $definitions, $task->lease_characters);

        return $this->finish($actor, $claim, $batch);
    }

    private function claim(User $actor, int $id): MachineTranslationClaim
    {
        return $this->writes->transaction(function () use ($actor, $id): MachineTranslationClaim {
            $task = $this->tasks->task($actor, $id, lock: true);
            ApiProblem::unless($task->canProcess(), 409, 'translations.machine.errors.invalid_state');
            ApiProblem::unless($this->providers->provider($task->provider)->configured(), 422, 'translations.machine.errors.provider_unavailable');
            $task->uncertain_characters += $task->lease_characters;
            $items = $task->items;
            $indices = [];
            $expected = 0;
            foreach ($items as $index => $item) {
                if ($item['status'] !== TranslationTaskItemStatus::Pending->value) {
                    continue;
                }
                if ($item['attempts'] >= TranslationTask::MAX_ATTEMPTS) {
                    $items[$index] = $this->mark($item, TranslationTaskItemStatus::Failed, 'provider_error');

                    continue;
                }
                if ($item['characters'] > MachineProviderManager::chunkCharacters()) {
                    $items[$index] = $this->mark($item, TranslationTaskItemStatus::Skipped, 'budget_exceeded');

                    continue;
                }
                if (count($indices) >= MachineProviderManager::chunkSize() || $expected + $item['characters'] > MachineProviderManager::chunkCharacters()) {
                    break;
                }
                $expected += $item['characters'];
                $items[$index]['attempts']++;
                $indices[] = $index;
            }
            $task->items = $items;
            if ($indices === []) {
                $task->status = ManageMachineTranslation::nextStatus($task);
                $task->lease_token = null;
                $task->lease_expires_at = null;
                $task->lease_characters = 0;
            } else {
                $task->status = TranslationTaskStatus::Processing;
                $task->lease_token = (string) Str::uuid();
                $task->lease_expires_at = now()->addSeconds(max(self::LEASE_SECONDS, DeepLProvider::TIMEOUT_SECONDS + 1));
                $task->lease_characters = max(0, min($expected, MachineProviderManager::taskCharacters() - $task->characters - $task->uncertain_characters));
            }
            $task->save();

            return new MachineTranslationClaim($task, $indices);
        });
    }

    private function finish(User $actor, MachineTranslationClaim $claim, MachineTranslationBatch $batch): TranslationTask
    {
        return $this->writes->transaction(function () use ($actor, $claim, $batch): TranslationTask {
            $task = $this->tasks->task($actor, $claim->task->id, lock: true);
            ApiProblem::unless($task->lease_token !== null && $task->lease_token === $claim->task->lease_token,
                409, 'translations.machine.errors.invalid_state');
            $entries = $this->entries($actor, $claim);
            $items = $task->items;
            foreach ($claim->indices as $index) {
                $item = $items[$index];
                $key = $item['key'];
                $entry = $entries[$key] ?? null;
                $invalidated = $this->invalidated($item, $entry);
                if ($invalidated !== null) {
                    $items[$index] = $this->mark($item, TranslationTaskItemStatus::Skipped, $invalidated);

                    continue;
                }
                $result = $batch->results[$key] ?? null;
                if ($result === null || $result->text === null) {
                    $items[$index] = $this->mark($item, TranslationTaskItemStatus::Failed, $result->code ?? 'invalid_output', $result->retryable ?? false);

                    continue;
                }
                if ($this->quality->issues($entry->definition, $result->text) !== []) {
                    $items[$index] = $this->mark($item, TranslationTaskItemStatus::Failed, 'invalid_output');

                    continue;
                }
                $this->writes->append($actor, $entry, $result->text, TranslationStatus::MachineTranslated, $result->source, null, null);
                $items[$index] = $this->mark($item, TranslationTaskItemStatus::Completed);
            }
            $task->items = $items;
            $task->characters += $batch->characters;
            $task->lease_token = null;
            $task->lease_expires_at = null;
            $task->lease_characters = 0;
            if ($task->status !== TranslationTaskStatus::Paused) {
                $task->status = ManageMachineTranslation::nextStatus($task);
            }
            $task->save();
            $this->audit->record('translation_task.processed', $task, ['count' => count($claim->indices), 'characters' => $batch->characters]);

            return $task;
        });
    }

    /** @return array<string, TranslationEntry> */
    private function entries(User $actor, MachineTranslationClaim $claim): array
    {
        $definitions = [];
        foreach ($claim->indices as $index) {
            $key = $claim->task->items[$index]['key'];
            $definition = $this->catalog->definition($key);
            if ($definition !== null && $this->plans->safe($definition)) {
                TranslationAccess::assert($actor, $claim->task->locale, $definition->domain->value);
                $definitions[$key] = $definition;
            }
        }

        return $this->writes->entries($claim->task->locale, $definitions);
    }

    /** @param Item $item */
    private function invalidated(array $item, ?TranslationEntry $entry): ?string
    {
        if ($entry === null || $entry->definition->sourceHash() !== $item['source_hash']) {
            return 'source_changed';
        }
        if (($entry->latest->revision ?? 0) !== $item['revision'] || ! PlanMachineTranslation::eligible($entry)) {
            return 'revision_changed';
        }

        return null;
    }

    /** @param Item $item @return Item */
    private function mark(array $item, TranslationTaskItemStatus $status, ?string $code = null, bool $retryable = false): array
    {
        return [...$item, 'status' => $status->value, 'code' => $code, 'retryable' => $retryable];
    }
}
