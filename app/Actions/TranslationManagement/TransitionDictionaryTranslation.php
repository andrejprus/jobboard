<?php

namespace App\Actions\TranslationManagement;

use App\Data\TranslationManagement\TranslationEntry;
use App\Data\TranslationManagement\TranslationTransitionData;
use App\Enums\TranslationManagement\DictionaryTranslationField;
use App\Enums\TranslationManagement\TranslationDomain;
use App\Enums\TranslationManagement\TranslationTransition;
use App\Models\Users\User;
use App\Services\Localization\ManagedLanguage;
use App\Services\Localization\TranslationAccess;
use App\Services\TranslationManagement\DictionaryTranslationCatalog;
use App\Services\TranslationManagement\TranslationWrites;
use Illuminate\Support\Facades\Gate;

final readonly class TransitionDictionaryTranslation
{
    public function __construct(
        private DictionaryTranslationCatalog $catalog,
        private TranslationWrites $writes,
        private TransitionTranslation $transition,
        private ManagedLanguage $languages,
    ) {}

    public function handle(User $actor, string $kind, int $id, DictionaryTranslationField $field, string $locale, TranslationTransition $operation, int $expected, ?int $restore, ?string $comment): TranslationEntry
    {
        abort_if($operation === TranslationTransition::Reset, 404);
        Gate::forUser($actor)->authorize($operation->permission()->value);
        TranslationAccess::assert($actor, $locale, TranslationDomain::Dictionaries->value);
        $this->languages->requireAvailable($locale);

        return $this->writes->transaction(function () use ($actor, $kind, $id, $field, $locale, $operation, $expected, $restore, $comment): TranslationEntry {
            $target = $this->catalog->get($kind, $id, $field);
            $key = $target->key();
            $latest = $this->writes->revisions($locale, $key)->latest('revision')->first();
            $entry = $target->entry($locale, $latest);
            $this->writes->verifyRevision($entry, $expected);

            $publication = $operation === TranslationTransition::Publish ? $latest?->text : null;
            $data = new TranslationTransitionData($locale, $key, $operation, $expected, $restore, $comment);
            $updated = $this->transition->apply($actor, $entry, $operation, $data,
                $publication === null ? null : $target->definition($publication)->sourceHash());
            if ($publication !== null) {
                $this->catalog->publish($target, $locale, $publication);
            }

            return $target->entry($locale, $updated, $publication);
        });
    }
}
