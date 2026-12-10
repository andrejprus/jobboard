<?php

namespace App\Actions\Localization;

use App\Enums\Localization\TranslationPermission;
use App\Models\Localization\GlossaryEntry;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use App\Services\Localization\TranslationAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class DeleteGlossaryTerm
{
    public function __construct(private AuditLogger $audit) {}

    public function handle(User $actor, GlossaryEntry $entry): void
    {
        Gate::forUser($actor)->authorize(TranslationPermission::ManageGlossary->value);
        DB::transaction(function () use ($actor, $entry): void {
            $entry = GlossaryEntry::query()->lockForUpdate()->findOrFail($entry->id);
            TranslationAccess::assert($actor, $entry->target_locale);
            $this->audit->record('translation.glossary.deleted', $entry);
            $entry->delete();
        }, 3);
    }
}
