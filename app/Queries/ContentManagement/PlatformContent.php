<?php

namespace App\Queries\ContentManagement;

use App\Filters\BooleanSearch;
use App\Models\ContentManagement\EditorialPublication;
use App\Models\Localization\ManagedLocale;
use App\Services\Localization\ManagedLanguage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use stdClass;

final class PlatformContent
{
    public const POLICIES = ['privacy', 'terms', 'cookies', 'accessibility'];

    public function __construct(private readonly ManagedLanguage $languages) {}

    /** @return LengthAwarePaginator<int, stdClass> */
    public function paginate(int $page, array $filters = []): LengthAwarePaginator
    {
        $query = EditorialPublication::query();
        if (isset($filters['q'])) {
            $query->where(function (Builder $matches) use ($filters): void {
                foreach (['title', 'slug', 'locale', 'body'] as $column) {
                    BooleanSearch::whereContains($matches, $column, $filters['q'], 'or');
                }
                if (ctype_digit($filters['q'])) {
                    $matches->orWhere($matches->getModel()->getKeyName(), (int) $filters['q']);
                }
            });
        }
        foreach (['id', 'locale'] as $column) {
            if (isset($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }
        foreach (['title', 'slug', 'body'] as $column) {
            if (isset($filters[$column])) {
                BooleanSearch::whereContains($query, $column, $filters[$column]);
            }
        }
        foreach (['created_at', 'published_at', 'updated_at'] as $column) {
            if (isset($filters[$column])) {
                $start = Carbon::parse($filters[$column])->startOfDay();
                $query->where($column, '>=', $start)->where($column, '<', $start->copy()->addDay());
            }
        }
        if (isset($filters['status'])) {
            $query->whereNull('published_at', not: $filters['status'] === 'published');
        }

        return $query->orderBy('slug')->orderBy('locale')->paginate(20, page: $page)
            ->through(static fn (EditorialPublication $publication): stdClass => (object) $publication->getRawOriginal());
    }

    public function published(string $slug, ?string $locale): stdClass
    {
        return $this->findPublished($slug, $locale) ?? abort(404);
    }

    /** @return list<string> */
    public function publishedLocales(string $slug): array
    {
        return EditorialPublication::query()->where('slug', $slug)
            ->whereRelation('language', 'active', true)->whereNotNull('published_at')
            ->orderBy('locale')->pluck('locale')->all();
    }

    /** @return array<string, array<string, string>> */
    public function policySitemapPaths(): array
    {
        $paths = [];
        $publications = EditorialPublication::query()->whereIn('slug', self::POLICIES)
            ->whereRelation('language', 'active', true)->whereNotNull('published_at')
            ->orderBy('slug')->get(['slug', 'locale', 'published_at']);
        foreach ($publications as $publication) {
            $paths[$publication->getAttribute('locale')][route('web.public.policy', ['policy' => $publication->getAttribute('slug')], absolute: false)] = $publication->published_at->toAtomString();
        }

        return $paths;
    }

    public function findPublished(string $slug, ?string $locale): ?stdClass
    {
        $default = ManagedLocale::query()->where('is_default', true)->value('code');
        $locales = array_reverse($this->languages->fallbacks($locale ?? app()->getLocale(), $default));
        $translations = EditorialPublication::query()
            ->whereRelation('language', 'active', true)->whereNotNull('published_at')
            ->where('slug', $slug)->whereIn('locale', $locales)
            ->get(['slug', 'locale', 'title', 'body', 'body_document', 'published_at'])->keyBy('locale');
        foreach ($locales as $code) {
            if ($translations->has($code)) {
                $entry = (object) $translations->get($code)->getRawOriginal();
                $entry->title = $this->renderName($entry->title);
                $entry->body = $this->renderName($entry->body);
                if ($entry->body_document !== null && str_contains($entry->body_document, '{appName}')) {
                    $document = json_decode($entry->body_document, true, flags: JSON_THROW_ON_ERROR);
                    array_walk_recursive($document, function (mixed &$value, string|int $key): void {
                        if ($key === 'text' && is_string($value)) {
                            $value = $this->renderName($value);
                        }
                    });
                    $entry->body_document = json_encode($document, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                }
                if ($slug === 'terms') {
                    $entry->version = hash('sha256', json_encode([
                        $entry->slug, $entry->locale, $entry->title, $entry->body, $entry->body_document, $entry->published_at,
                    ], JSON_THROW_ON_ERROR));
                }

                return $entry;
            }
        }

        return null;
    }

    private function renderName(string $value): string
    {
        return str_replace('{appName}', (string) config('app.name'), $value);
    }
}
