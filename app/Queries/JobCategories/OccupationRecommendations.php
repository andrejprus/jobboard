<?php

namespace App\Queries\JobCategories;

use App\Enums\JobCategories\OccupationLinkKind as Link;
use App\Enums\JobCategories\ReferenceKind;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\JobCategories\ReferenceSourceRecord;
use App\Services\JobCategories\LpkDataset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

final class OccupationRecommendations
{
    private const ESCO_REGULATED = 'http://data.europa.eu/esco/regulated-professions/regulated';

    public function forProfession(int $id, ?int $specializationId = null, ?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $profession = ReferenceEntry::query()->where('kind', ReferenceKind::Professions)->where('active', true)
            ->withoutInactiveAncestors()->findOrFail($id);
        $specialization = $specializationId === null ? null : ReferenceEntry::query()->where('active', true)
            ->withoutInactiveAncestors()->specializesOccupation($id)->findOrFail($specializationId);

        $data = [
            'qualification_review' => ReferenceSourceRecord::query()
                ->whereIn('reference_id', $specialization === null ? [$profession->id] : [$profession->id, $specialization->id])
                ->whereIn('source', ['esco', LpkDataset::SOURCE])
                ->where(fn (Builder $source) => $source->whereJsonContains('metadata->regulation', self::ESCO_REGULATED)
                    ->orWhere('classification_code', 'like', '0%'))
                ->exists(),
        ];
        foreach ([
            'essential_skills' => Link::EssentialSkill,
            'optional_skills' => Link::OptionalSkill,
            'certifications' => Link::Certification,
        ] as $key => $type) {
            $defaults = $this->recommendations($profession, $type, $locale);
            $data[$key] = $specialization === null ? $defaults : $this->recommendations($specialization, $type, $locale)
                ->merge($defaults)->take(50)->values();
        }

        $data['optional_skills'] = $data['optional_skills']->diff($data['essential_skills'])->values();

        return $data;
    }

    /** @return Collection<int, ReferenceEntry> */
    private function recommendations(ReferenceEntry $subject, Link $type, string $locale): Collection
    {
        $links = $subject->occupationReferences()->wherePivot('kind', $type);
        $related = $links->getRelated();

        return $links->where($related->qualifyColumn('active'), true)
            ->select($related->qualifyColumns(['id', 'native_id', 'name', 'labels']))
            ->withMin(['occupationTerms as local_order' => static fn (Builder $terms) => $terms->where('locale', $locale)], 'sort_key')
            ->orderBy('local_order')->orderBy($related->qualifyColumn('name'))
            ->orderBy($related->getQualifiedKeyName())
            ->limit(50)->get();
    }
}
