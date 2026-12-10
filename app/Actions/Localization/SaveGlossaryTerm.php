<?php

namespace App\Actions\Localization;

use App\Enums\Localization\TranslationPermission;
use App\Models\Localization\GlossaryEntry;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use App\Services\Localization\TranslationAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class SaveGlossaryTerm
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  array{source_locale: string, target_locale: string, source_term: string, preferred_translation: string, context?: ?string, notes?: ?string, alternatives?: list<string>, forbidden?: list<string>, is_required?: bool}  $attributes
     */
    public function handle(User $actor, array $attributes, ?GlossaryEntry $entry = null): GlossaryEntry
    {
        Gate::forUser($actor)->authorize(TranslationPermission::ManageGlossary->value);
        TranslationAccess::assert($actor, $attributes['target_locale']);

        try {
            return DB::transaction(function () use ($actor, $attributes, $entry): GlossaryEntry {
                if ($entry !== null) {
                    $entry = GlossaryEntry::query()->lockForUpdate()->findOrFail($entry->id);
                    TranslationAccess::assert($actor, $entry->target_locale);
                }

                $context = $attributes['context'] ?? '';
                $entry ??= new GlossaryEntry;
                $entry->fill([
                    ...$attributes,
                    'source_normalized' => GlossaryEntry::normalize($attributes['source_term']),
                    'preferred_normalized' => GlossaryEntry::normalize($attributes['preferred_translation']),
                    'context' => $context,
                    'context_normalized' => GlossaryEntry::normalize($context),
                    'notes' => $attributes['notes'] ?? null,
                    'alternatives' => $attributes['alternatives'] ?? [],
                    'forbidden' => $attributes['forbidden'] ?? [],
                    'is_required' => $attributes['is_required'] ?? false,
                ])->save();
                $this->audit->record('translation.glossary.saved', $entry);

                return $entry;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'source_term' => [__('translations.settings.terminology.duplicate')],
            ]);
        }
    }
}
