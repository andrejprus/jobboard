<?php

namespace App\Http\Resources\Jobs;

use App\Enums\Jobs\JobDiscoveryKind;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class JobDiscoveryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $page = $this->resource;
        $locale = app()->getLocale();

        return [
            'kind' => $page['kind']->value,
            'root' => $page['root']->value,
            'hierarchy' => array_map(fn (array $node) => self::node($node['kind'], $node['entry'], $locale), $page['hierarchy']),
            'filters' => (object) $page['filters'],
            'children_kind' => $page['children_kind']?->value,
            'children' => $this->nodes($page['children_kind'], $page['children'], $locale),
            'page' => $page['page'],
            'last_page' => $page['last_page'],
            'jobs_count' => $page['jobs_count'],
            'latest_jobs' => HomeJobResource::collection($page['latest_jobs']),
            'cities' => $this->nodes(JobDiscoveryKind::Cities, $page['cities'], $locale),
            'categories' => $this->nodes(JobDiscoveryKind::Categories, $page['categories'], $locale),
            'companies' => array_values(array_map(fn (object $company) => [
                'id' => (int) $company->id,
                'name' => $company->name,
                'slug' => $company->slug,
                'logo' => $company->logo,
                'verified' => $company->verified_at !== null,
                'jobs_count' => (int) $company->jobs_count,
            ], is_array($page['companies']) ? $page['companies'] : $page['companies']->all())),
            'skills' => array_values(array_map(fn (object $skill) => [
                'id' => (int) $skill->id,
                'name' => ReferenceCatalog::label($skill, $locale, config('app.fallback_locale')),
            ], is_array($page['skills']) ? $page['skills'] : $page['skills']->all())),
        ];
    }

    private function nodes(?JobDiscoveryKind $kind, iterable $entries, string $locale): array
    {
        return $kind === null ? [] : collect($entries)
            ->map(fn (object $entry) => self::node(isset($entry->kind) ? JobDiscoveryKind::from($entry->kind) : $kind, $entry, $locale))->values()->all();
    }

    public static function node(JobDiscoveryKind $kind, object $entry, string $locale): array
    {
        $fallback = config('app.fallback_locale');

        return [
            'id' => (int) $entry->id,
            'kind' => $kind->value,
            'name' => ReferenceCatalog::label($entry, $locale, $fallback),
            'description' => ReferenceCatalog::description($entry, $locale, $fallback),
            'jobs_count' => isset($entry->jobs_count) ? (int) $entry->jobs_count : null,
        ];
    }
}
