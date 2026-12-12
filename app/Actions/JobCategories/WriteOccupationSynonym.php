<?php

namespace App\Actions\JobCategories;

use App\Exceptions\ApiProblem;
use App\Models\JobCategories\OccupationSynonym;
use App\Queries\JobCategories\OccupationSynonyms;
use App\Services\Audit\AuditLogger;
use App\Services\JobCategories\OccupationIndex;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class WriteOccupationSynonym
{
    public function __construct(private OccupationSynonyms $aliases, private AuditLogger $audit) {}

    /** @param array{name:string,locale:string,active:bool,kind:string,revision?:string} $data */
    public function execute(int $entryId, ?int $id, array $data): OccupationSynonym
    {
        return DB::transaction(function () use ($entryId, $id, $data): OccupationSynonym {
            $entry = $this->aliases->entry($entryId);
            $locale = $data['locale'];
            $alias = $id === null
                ? $entry->synonyms()->make(['source' => 'editor', 'locale' => $locale])
                : $entry->synonyms()->where('locale', $locale)->lockForUpdate()->findOrFail($id);
            if ($id !== null && ! hash_equals($alias->revision(), $data['revision'] ?? '')) {
                throw ApiProblem::translated(409, 'api_errors.conflict', code: 'occupation_alias_revision_conflict');
            }

            if (! $alias->exists || $alias->name !== $data['name']) {
                if ($alias->source !== 'editor') {
                    throw ValidationException::withMessages(['name' => [__('validation.prohibited', ['attribute' => __('validation.attributes.name')])]]);
                }
                $normalized = OccupationIndex::normalize($data['name']);
                $others = $entry->synonyms()->where('locale', $locale)->where('normalized', $normalized);
                if ($id !== null) {
                    $others->whereKeyNot($id);
                }
                if ($normalized === '' || $normalized === OccupationIndex::normalize(ReferenceCatalog::label($entry, $locale)) || $others->exists()) {
                    throw ValidationException::withMessages(['name' => [__('validation.unique', ['attribute' => __('validation.attributes.name')])]]);
                }
            }

            $alias->fill(['name' => $data['name'], 'active' => $data['active'], 'kind' => $data['kind']]);
            if ($alias->isDirty()) {
                $alias->save();
                $this->audit->record('reference.occupation_alias_updated', null, [
                    'entry_id' => $entryId, 'alias_id' => $alias->id, 'locale' => $locale, 'active' => $alias->active,
                ]);
            }

            return $alias;
        }, 3);
    }
}
