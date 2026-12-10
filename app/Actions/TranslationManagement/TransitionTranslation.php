<?php

namespace App\Actions\TranslationManagement;

use App\Data\TranslationManagement\TranslationEntry;
use App\Data\TranslationManagement\TranslationTransitionData;
use App\Enums\TranslationManagement\TranslationSource;
use App\Enums\TranslationManagement\TranslationStatus;
use App\Enums\TranslationManagement\TranslationTransition;
use App\Exceptions\ApiProblem;
use App\Models\TranslationManagement\TranslationRevision;
use App\Models\Users\User;
use App\Services\TranslationManagement\PublishedTranslations;
use App\Services\TranslationManagement\TranslationQuality;
use App\Services\TranslationManagement\TranslationWrites;
use Illuminate\Support\Facades\Gate;

final class TransitionTranslation
{
    public function __construct(
        private readonly TranslationWrites $writes,
        private readonly TranslationQuality $quality,
        private readonly PublishedTranslations $published,
    ) {}

    public function handle(User $actor, TranslationTransitionData $data): TranslationRevision
    {
        return $this->many($actor, $data->locale, $data->transition, [$data])[0];
    }

    /**
     * @param  list<TranslationTransitionData>  $items
     * @return list<TranslationRevision>
     */
    public function many(User $actor, string $locale, TranslationTransition $transition, array $items): array
    {
        Gate::forUser($actor)->authorize($transition->permission()->value);

        return $this->writes->transaction(function () use ($actor, $locale, $transition, $items): array {
            $records = [];
            $publicChanges = [];
            $definitions = $this->writes->resolveMany($actor, $locale, array_column($items, 'key'));
            $entries = $this->writes->entries($locale, $definitions);
            foreach ($items as $item) {
                $entry = $entries[$item->key];
                $this->writes->verifyRevision($entry, $item->expectedRevision);
                $record = $this->apply($actor, $entry, $transition, $item);
                $records[] = $record;
                if ($transition === TranslationTransition::Publish || $transition === TranslationTransition::Reset) {
                    $publicChanges[$item->key] = $transition === TranslationTransition::Publish ? $record->text : null;
                }
            }
            if ($publicChanges !== []) {
                $this->published->apply($actor, $locale, $publicChanges);
            }

            return $records;
        });
    }

    public function apply(User $actor, TranslationEntry $entry, TranslationTransition $transition, TranslationTransitionData $data, ?string $sourceHash = null): TranslationRevision
    {
        if ($transition === TranslationTransition::Reset) {
            $status = $entry->shippedText === null ? TranslationStatus::Missing : TranslationStatus::Published;

            return $this->writes->append($actor, $entry, $entry->shippedText, $status, TranslationSource::LanguageFile, $data->comment, null);
        }
        if ($transition === TranslationTransition::Restore) {
            $past = $this->writes->revisions($entry->locale, $entry->definition->key)
                ->where('revision', $data->restoreRevision)->firstOrFail();
            $this->quality->validate($entry->definition, $past->text ?? '');

            return $this->writes->append($actor, $entry, $past->text, TranslationStatus::Draft, TranslationSource::Manual, $data->comment, null);
        }

        $latest = $entry->latest;
        ApiProblem::when($entry->status() === TranslationStatus::Outdated, 409, 'translations.errors.source_changed');
        ApiProblem::unless($latest !== null && $entry->status()->can($transition), 409, 'translations.errors.transition');
        $text = $latest->text;
        $status = match ($transition) {
            TranslationTransition::Review => TranslationStatus::NeedsReview,
            TranslationTransition::Approve => TranslationStatus::Approved,
            TranslationTransition::Reject => TranslationStatus::Rejected,
            TranslationTransition::Publish => TranslationStatus::Published,
        };
        if ($transition !== TranslationTransition::Reject) {
            $this->quality->validate($entry->definition, $text ?? '');
        }
        $reviewer = match ($transition) {
            TranslationTransition::Approve, TranslationTransition::Reject => $actor->id,
            default => $latest->reviewer_id,
        };

        return $this->writes->append($actor, $entry, $text, $status, $latest->source, $data->comment, $reviewer, $sourceHash);
    }
}
