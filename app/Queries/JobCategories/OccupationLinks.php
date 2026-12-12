<?php

namespace App\Queries\JobCategories;

use App\Enums\JobCategories\OccupationLinkKind;
use App\Enums\JobCategories\ReferenceKind;
use App\Models\JobCategories\ReferenceEntry;

final class OccupationLinks
{
    public function profession(int $id): ReferenceEntry
    {
        return ReferenceEntry::query()->where('kind', ReferenceKind::Professions)->whereDoesntHave('merge')->findOrFail($id);
    }

    public function read(ReferenceEntry $profession, OccupationLinkKind $kind): array
    {
        abort_if($kind->targetKinds() === [], 404);
        $references = $profession->occupationReferences()->wherePivot('kind', $kind)->with('parent:id,name,labels');
        $model = $references->getRelated();
        $entries = $references->orderBy($model->getQualifiedKeyName())
            ->get($model->qualifyColumns(['id', 'kind', 'name', 'labels', 'active', 'parent_id']));

        return [
            'revision' => hash('sha256', implode(',', $entries->modelKeys())),
            'entries' => $entries,
        ];
    }
}
