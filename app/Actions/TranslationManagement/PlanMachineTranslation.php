<?php

namespace App\Actions\TranslationManagement;

use App\Data\TranslationManagement\MachineTranslationPlan;
use App\Data\TranslationManagement\TranslationEntry;
use App\Data\TranslationManagement\TranslationKey;
use App\Enums\Localization\TranslationPermission;
use App\Enums\TranslationManagement\TranslationDomain;
use App\Enums\TranslationManagement\TranslationStatus;
use App\Enums\TranslationManagement\TranslationTaskItemStatus;
use App\Enums\TranslationManagement\TranslationTaskSelection;
use App\Enums\TranslationManagement\TranslationTaskStatus;
use App\Exceptions\ApiProblem;
use App\Models\TranslationManagement\TranslationTask;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use App\Services\Localization\ManagedLanguage;
use App\Services\Localization\TranslationAccess;
use App\Services\TranslationManagement\Providers\MachineProviderManager;
use App\Services\TranslationManagement\TranslationCatalog;
use App\Services\TranslationManagement\TranslationQuality;
use App\Services\TranslationManagement\TranslationWrites;
use Illuminate\Support\Facades\Gate;

final readonly class PlanMachineTranslation
{
    public const MAX_KEYS = 200;

    private const SAFE_GROUPS = [
        'accessibility', 'actions', 'analytics', 'applications', 'candidate', 'candidates', 'common', 'companies',
        'dashboard', 'employer', 'enums', 'home', 'interviews', 'jobs', 'messages', 'navigation', 'offers',
        'recruitment', 'resumes', 'seo', 'talent_pool', 'tasks',
    ];

    public function __construct(
        private ManagedLanguage $languages,
        private TranslationCatalog $catalog,
        private TranslationWrites $writes,
        private TranslationQuality $quality,
        private MachineProviderManager $providers,
        private AuditLogger $audit,
    ) {}

    public function handle(User $actor, MachineTranslationPlan $plan): TranslationTask
    {
        Gate::forUser($actor)->authorize(TranslationPermission::MachineTranslate->value);
        TranslationAccess::assert($actor, $plan->locale, $plan->domain?->value);
        $this->languages->requireAvailable($plan->locale);
        $provider = $this->providers->provider($plan->provider);
        ApiProblem::unless($provider->configured(), 422, 'translations.machine.errors.provider_unavailable');
        ApiProblem::unless($plan->locale !== 'en' && $provider->supports($plan->locale), 422, 'translations.machine.errors.unsupported_locale');

        $definitions = $this->definitions($actor, $plan);
        $items = [];
        $estimated = 0;
        $truncated = false;
        $status = match ($plan->selection) {
            TranslationTaskSelection::Missing => TranslationStatus::Missing,
            TranslationTaskSelection::Outdated => TranslationStatus::Outdated,
            TranslationTaskSelection::Selected => null,
        };
        foreach (array_chunk($definitions, 100, preserve_keys: true) as $page) {
            foreach ($this->writes->entries($plan->locale, $page) as $entry) {
                if ($status !== null && $entry->status() !== $status) {
                    continue;
                }
                $eligible = self::eligible($entry);
                $characters = $eligible && $plan->provider->external() ? mb_strlen($entry->definition->sourceText) : 0;
                if (count($items) >= self::MAX_KEYS || $estimated + $characters > MachineProviderManager::taskCharacters()) {
                    $truncated = true;
                    break 2;
                }
                $estimated += $characters;
                $items[] = [
                    'key' => $entry->definition->key, 'domain' => $entry->definition->domain->value,
                    'source_hash' => $entry->definition->sourceHash(), 'revision' => $entry->latest->revision ?? 0,
                    'characters' => $characters, 'status' => ($eligible ? TranslationTaskItemStatus::Pending : TranslationTaskItemStatus::Skipped)->value,
                    'attempts' => 0, 'retryable' => false, 'code' => $eligible ? null : 'protected_revision',
                ];
            }
        }
        ApiProblem::unless($items !== [], 422, 'translations.machine.errors.no_candidates');

        return $this->writes->transaction(function () use ($actor, $plan, $items, $estimated, $truncated): TranslationTask {
            $task = TranslationTask::query()->create([
                'actor_id' => $actor->id, 'locale' => $plan->locale, 'provider' => $plan->provider, 'selection' => $plan->selection,
                'status' => TranslationTaskStatus::Preview, 'items' => $items, 'estimated_characters' => $estimated, 'truncated' => $truncated,
            ]);
            $this->audit->record('translation_task.preview', $task, ['total' => count($items)]);

            return $task->refresh();
        });
    }

    public function safe(TranslationKey $definition): bool
    {
        return in_array($definition->domain, [TranslationDomain::Frontend, TranslationDomain::Backend, TranslationDomain::Shared, TranslationDomain::Enums, TranslationDomain::Seo], true)
            && in_array($definition->group, self::SAFE_GROUPS, true)
            && ! $this->quality->unsafe($definition->sourceText);
    }

    public static function eligible(TranslationEntry $entry): bool
    {
        return in_array($entry->status(), [TranslationStatus::Missing, TranslationStatus::Outdated], true)
            && ! in_array($entry->latest?->status, [TranslationStatus::Approved, TranslationStatus::NeedsReview], true);
    }

    /** @return array<string, TranslationKey> */
    private function definitions(User $actor, MachineTranslationPlan $plan): array
    {
        if ($plan->selection === TranslationTaskSelection::Selected) {
            $definitions = $this->writes->resolveMany($actor, $plan->locale, $plan->keys);
            foreach ($definitions as $definition) {
                ApiProblem::unless($this->safe($definition) && $this->inFilter($plan, $definition), 422, 'translations.machine.errors.unsafe_key');
            }

            return $definitions;
        }

        return array_filter($this->catalog->definitions(), fn (TranslationKey $definition): bool => $this->safe($definition)
            && $this->inFilter($plan, $definition) && TranslationAccess::allows($actor, $plan->locale, $definition->domain->value));
    }

    private function inFilter(MachineTranslationPlan $plan, TranslationKey $definition): bool
    {
        return ($plan->domain === null || $plan->domain === $definition->domain)
            && ($plan->group === null || $plan->group === $definition->group);
    }
}
