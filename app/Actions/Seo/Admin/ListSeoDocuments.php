<?php

namespace App\Actions\Seo\Admin;

use App\Services\Seo\SeoConfiguration;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class ListSeoDocuments
{
    public function __invoke(string $section, ?string $locale, ?string $search, ?string $historySection, int $page, ?string $check = null): LengthAwarePaginator
    {
        $columns = match ($section) {
            'settings' => ['locale'],
            'templates' => ['type', 'locale'],
            'metadata' => ['path', 'locale'],
            'landings' => ['title', 'slug'],
            'redirects' => ['source_path', 'target_path'],
            'revisions' => ['operation', 'section'],
            'audit' => ['check', 'path'],
            default => throw new \InvalidArgumentException('Unknown SEO document section.'),
        };
        $query = SeoConfiguration::DOCUMENTS[$section]::query()
            ->when($locale && in_array($section, ['settings', 'templates', 'metadata', 'landings'], true),
                fn (Builder $query) => $query->where('locale', $locale))
            ->when($historySection && $section === 'revisions', fn (Builder $query) => $query->where('section', $historySection))
            ->when($check !== null && $section === 'audit', fn (Builder $query) => $query->where('check', $check));
        if ($search !== null && $search !== '') {
            $query->where(function (Builder $query) use ($columns, $search): void {
                foreach ($columns as $column) {
                    $query->orWhereLike($column, "%{$search}%");
                }
            });
        }

        return $query->orderByDesc('id')->paginate(20, page: $page);
    }
}
