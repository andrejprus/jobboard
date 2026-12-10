<?php

namespace App\Actions\TranslationManagement;

use App\Data\TranslationManagement\TranslationDraftData;
use App\Enums\Localization\TranslationPermission;
use App\Enums\TranslationManagement\TranslationSource;
use App\Enums\TranslationManagement\TranslationStatus;
use App\Models\TranslationManagement\TranslationRevision;
use App\Models\Users\User;
use App\Services\TranslationManagement\TranslationQuality;
use App\Services\TranslationManagement\TranslationWrites;
use Illuminate\Support\Facades\Gate;

final class SaveTranslationDraft
{
    public function __construct(private readonly TranslationWrites $writes, private readonly TranslationQuality $quality) {}

    public function handle(User $actor, TranslationDraftData $data): TranslationRevision
    {
        Gate::forUser($actor)->authorize(TranslationPermission::Edit->value);
        $definition = $this->writes->resolve($actor, $data->locale, $data->key);
        $this->quality->validate($definition, $data->text);

        return $this->writes->transaction(function () use ($actor, $data, $definition): TranslationRevision {
            $entry = $this->writes->entry($data->locale, $definition);
            $this->writes->verifyRevision($entry, $data->expectedRevision);

            return $this->writes->append($actor, $entry, $data->text, TranslationStatus::Draft, TranslationSource::Manual, $data->comment, null);
        });
    }
}
