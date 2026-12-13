<?php

namespace App\Http\Resources\Jobs;

use App\Enums\Jobs\JobDiscoveryKind;
use App\Http\Resources\Media\PublicImageResource;
use App\Models\Companies\Company;
use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Media\MediaAsset;
use App\Models\Skills\Skill;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class JobDiscoveryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $page = $this->resource;
        $locale = app()->getLocale();
        $cover = self::cover($page['hierarchy'][0]['entry'] ?? null);

        return [
            'kind' => $page['kind']->value,
            'root' => $page['root']->value,
            'hierarchy' => array_map(fn (array $node) => self::node($node['kind'], $node['entry'], $locale, $cover), $page['hierarchy']),
            'filters' => (object) $page['filters'],
            'children_kind' => $page['children_kind']?->value,
            'children' => $this->nodes($page['children_kind'], $page['children'], $locale, $cover),
            'page' => $page['page'],
            'last_page' => $page['last_page'],
            'jobs_count' => $page['jobs_count'],
            ...UztVacancyResource::section($page['uzt'] ?? null),
            ...PartnerVacancyResource::section($page['partners'] ?? null),
            'latest_jobs' => HomeJobResource::collection($page['latest_jobs']),
            'cities' => $this->nodes(JobDiscoveryKind::Cities, $page['cities'], $locale),
            'popular_professions' => collect($page['popular_professions'])->map(static fn (ReferenceEntry $profession): array => [
                'id' => $profession->id,
                'name' => ReferenceCatalog::label($profession, $locale, config('app.fallback_locale')),
                'jobs_count' => (int) $profession->getAttribute('jobs_count'),
            ])->values()->all(),
            'categories' => $this->nodes(JobDiscoveryKind::Categories, $page['categories'], $locale),
            'companies' => collect($page['companies'])->map(static fn (Company $company): array => [
                'id' => (int) $company->id,
                'name' => $company->name,
                'slug' => $company->slug,
                'logo' => $company->logo,
                'verified' => $company->verified_at !== null,
                'jobs_count' => (int) $company->getAttribute('jobs_count'),
            ])->values()->all(),
            'skills' => collect($page['skills'])->map(static fn (Skill $skill): array => [
                'id' => (int) $skill->id,
                'name' => ReferenceCatalog::label($skill->getRelation('referenceEntry') ?? $skill, $locale, config('app.fallback_locale'), fallbackName: $skill->name),
            ])->values()->all(),
        ];
    }

    private function nodes(?JobDiscoveryKind $kind, iterable $entries, string $locale, ?MediaAsset $cover = null): array
    {
        return $kind === null ? [] : collect($entries)
            ->map(fn (object $entry) => self::node(isset($entry->kind) ? JobDiscoveryKind::from($entry->kind) : $kind, $entry, $locale, $cover))->values()->all();
    }

    public static function node(JobDiscoveryKind $kind, object $entry, string $locale, ?MediaAsset $inherited = null): array
    {
        $fallback = config('app.fallback_locale');
        $reference = $entry instanceof Category && $entry->relationLoaded('referenceEntry')
            ? $entry->getRelation('referenceEntry') ?? $entry
            : $entry;

        $cover = self::cover($entry) ?? $inherited;

        return [
            ...($cover === null ? [] : ['image' => new PublicImageResource($cover)]),
            'id' => (int) $entry->id,
            'kind' => $kind->value,
            ...($entry instanceof City && $entry->getAttribute('country_code') !== null ? [
                'country_code' => $entry->getAttribute('country_code'), 'region_id' => $entry->region_id,
            ] : []),
            ...($entry instanceof Country ? ['country_code' => $entry->code] : []),
            'name' => ReferenceCatalog::label($reference, $locale, $fallback, fallbackName: $entry->name),
            'description' => ReferenceCatalog::description($reference, $locale, $fallback),
            'icon' => ReferenceCatalog::icon($reference, $kind->value),
            'jobs_count' => isset($entry->jobs_count) ? (int) $entry->jobs_count : null,
        ];
    }

    public static function letterGroups(array $nodes, string $locale): array
    {
        $letters = [];
        foreach ($nodes as $node) {
            $letter = mb_strtoupper(mb_substr(trim($node['name']), 0, 1));
            $letters[$letter][] = $node;
        }
        $collator = class_exists(\Collator::class) ? new \Collator($locale) : null;
        $compare = static fn ($a, $b): int => $collator ? (int) $collator->compare($a, $b) : strnatcasecmp($a, $b);
        uksort($letters, $compare);
        foreach ($letters as $letter => $items) {
            usort($items, static fn ($a, $b): int => $compare($a['name'], $b['name']));
            $letters[$letter] = $items;
        }

        return $letters;
    }

    private static function cover(?object $entry): ?MediaAsset
    {
        if ((! $entry instanceof Category && ! $entry instanceof City) || ! $entry->relationLoaded('coverImage')) {
            return null;
        }
        $attachment = $entry->getRelation('coverImage');

        return $attachment?->relationLoaded('asset') ? $attachment->getRelation('asset') : null;
    }
}
