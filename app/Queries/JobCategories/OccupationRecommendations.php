<?php

namespace App\Queries\JobCategories;

use App\Enums\JobCategories\OccupationLinkKind as Link;
use App\Enums\JobCategories\ReferenceKind;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\JobCategories\ReferenceSourceRecord;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

final class OccupationRecommendations
{
    private const ESCO_REGULATED = 'http://data.europa.eu/esco/regulated-professions/regulated';

    public function forProfession(int $id, ?int $specializationId = null): array
    {
        $profession = ReferenceEntry::query()->where('kind', ReferenceKind::Professions)->where('active', true)
            ->withoutInactiveAncestors()->findOrFail($id);
        $specialization = $specializationId === null ? null : ReferenceEntry::query()->where('active', true)
            ->withoutInactiveAncestors()->specializesOccupation($id)->findOrFail($specializationId);

        $data = [
            'qualification_review' => ReferenceSourceRecord::query()
                ->whereIn('reference_id', $specialization === null ? [$profession->id] : [$profession->id, $specialization->id])
                ->where('source', 'esco')
                ->where(fn (Builder $source) => $source->whereJsonContains('metadata->regulation', self::ESCO_REGULATED)
                    ->orWhere('classification_code', 'like', '0%'))
                ->exists(),
        ];
        foreach ([
            'essential_skills' => Link::EssentialSkill,
            'optional_skills' => Link::OptionalSkill,
            'certifications' => Link::Certification,
        ] as $key => $type) {
            $defaults = $this->recommendations($profession, $type);
            $data[$key] = $specialization === null ? $defaults : $this->recommendations($specialization, $type)
                ->merge($defaults)->take(50)->values();
        }

        return $data;
    }

    /** @return Collection<int, ReferenceEntry> */
    private function recommendations(ReferenceEntry $subject, Link $type): Collection
    {
        $links = $subject->occupationReferences()->wherePivot('kind', $type);
        $related = $links->getRelated();

        return $links->where($related->qualifyColumn('active'), true)
            ->orderBy($related->qualifyColumn('sort_order'))->orderBy($related->qualifyColumn('name'))
            ->orderBy($related->getQualifiedKeyName())
            ->limit(50)->get($related->qualifyColumns(['id', 'native_id', 'name', 'labels']));
    }
}
