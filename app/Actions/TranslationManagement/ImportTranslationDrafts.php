<?php

namespace App\Actions\TranslationManagement;

use App\Data\TranslationManagement\TranslationImportData;
use App\Enums\Localization\TranslationPermission;
use App\Enums\TranslationManagement\TranslationSource;
use App\Enums\TranslationManagement\TranslationStatus;
use App\Models\Users\User;
use App\Services\Localization\ManagedLanguage;
use App\Services\Localization\TranslationAccess;
use App\Services\TranslationManagement\TranslationCatalog;
use App\Services\TranslationManagement\TranslationQuality;
use App\Services\TranslationManagement\TranslationWrites;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ImportTranslationDrafts
{
    public function __construct(
        private readonly ManagedLanguage $languages,
        private readonly TranslationCatalog $catalog,
        private readonly TranslationWrites $writes,
        private readonly TranslationQuality $quality,
    ) {}

    /** @return array{dry_run: bool, valid: int, invalid: int, imported: int, issues: array<string, list<string>>} */
    public function handle(User $actor, TranslationImportData $data): array
    {
        Gate::forUser($actor)->authorize(TranslationPermission::Import->value);
        TranslationAccess::assert($actor, $data->locale);
        $this->languages->requireAvailable($data->locale);

        return $this->writes->transaction(function () use ($actor, $data): array {
            $issues = [];
            $valid = [];
            $allowed = [];
            $position = 0;
            foreach ($data->entries as $key => $text) {
                $position++;
                $definition = is_string($key) ? $this->catalog->definition($key) : null;
                if ($definition === null) {
                    $issueKey = is_string($key) && ManagedLanguage::validTranslationKey($key) ? $key : '#'.$position;
                    $issues[$issueKey] = [__('translations.errors.unknown_key')];

                    continue;
                }
                $domain = $definition->domain->value;
                $allowed[$domain] ??= TranslationAccess::allows($actor, $data->locale, $domain);
                abort_unless($allowed[$domain], 403);
                $errors = $this->quality->issues($definition, $text);
                if ($errors !== []) {
                    $issues[$key] = $errors;

                    continue;
                }
                $valid[$key] = $definition;
            }

            $entries = $this->writes->entries($data->locale, $valid);
            foreach ($entries as $key => $entry) {
                if ($entry->latest?->status->protectsFromImport() || $entry->publishedOverride !== null) {
                    $issues[$key] = [__('translations.errors.import_protected')];
                    unset($entries[$key]);
                }
            }

            if (! $data->dryRun && $issues !== []) {
                throw ValidationException::withMessages(['entries' => [__('translations.errors.import_invalid')]]);
            }
            if (! $data->dryRun) {
                foreach ($entries as $key => $entry) {
                    $this->writes->append($actor, $entry, $data->entries[$key], TranslationStatus::Draft, TranslationSource::Imported, null, null);
                }
            }

            return [
                'dry_run' => $data->dryRun,
                'valid' => count($entries),
                'invalid' => count($issues),
                'imported' => $data->dryRun ? 0 : count($entries),
                'issues' => $issues,
            ];
        });
    }
}
