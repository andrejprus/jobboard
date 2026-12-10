<?php

namespace App\Actions\TranslationManagement;

use App\Data\TranslationManagement\TranslationEntry;
use App\Enums\Localization\TranslationPermission;
use App\Enums\TranslationManagement\DictionaryTranslationField;
use App\Enums\TranslationManagement\TranslationDomain;
use App\Enums\TranslationManagement\TranslationSource;
use App\Enums\TranslationManagement\TranslationStatus;
use App\Models\Users\User;
use App\Services\Localization\ManagedLanguage;
use App\Services\Localization\TranslationAccess;
use App\Services\TranslationManagement\DictionaryTranslationCatalog;
use App\Services\TranslationManagement\TranslationQuality;
use App\Services\TranslationManagement\TranslationWrites;
use Illuminate\Support\Facades\Gate;

final readonly class SaveDictionaryTranslationDraft
{
    public function __construct(
        private DictionaryTranslationCatalog $catalog,
        private TranslationWrites $writes,
        private TranslationQuality $quality,
        private ManagedLanguage $languages,
    ) {}

    public function handle(User $actor, string $kind, int $id, DictionaryTranslationField $field, string $locale, string $text, int $revision, ?string $comment): TranslationEntry
    {
        Gate::forUser($actor)->authorize(TranslationPermission::Edit->value);
        TranslationAccess::assert($actor, $locale, TranslationDomain::Dictionaries->value);
        $this->languages->requireAvailable($locale);

        return $this->writes->transaction(function () use ($actor, $kind, $id, $field, $locale, $text, $revision, $comment): TranslationEntry {
            $target = $this->catalog->get($kind, $id, $field);
            $entry = $target->entry($locale, $this->writes->revisions($locale, $target->key())->latest('revision')->first());
            $this->writes->verifyRevision($entry, $revision);
            $this->quality->validate($entry->definition, $text);
            $draft = $this->writes->append($actor, $entry, $text, TranslationStatus::Draft, TranslationSource::Manual, $comment, null);

            return $target->entry($locale, $draft);
        });
    }
}
