<?php

namespace App\Queries\JobCategories;

use App\Enums\JobCategories\ProfessionSuggestionStatus;
use App\Filters\JobCategories\OccupationSearch;
use App\Models\JobCategories\ProfessionSuggestion;
use App\Models\JobCategories\ReferenceEntry;
use App\Services\JobCategories\LpkDataset;
use App\Services\JobCategories\OccupationIndex;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

final class ProfessionSuggestions
{
    /** @return LengthAwarePaginator<int, ProfessionSuggestion> */
    public function paginate(ProfessionSuggestionStatus $status, int $page): LengthAwarePaginator
    {
        $suggestions = ProfessionSuggestion::query()->where('status', $status)->orderBy('id')->paginate(15, page: $page);
        $this->loadReferences($suggestions->getCollection());

        return $suggestions;
    }

    public function details(ProfessionSuggestion $suggestion): ProfessionSuggestion
    {
        $this->loadReferences(collect([$suggestion]));

        return $suggestion;
    }

    /** @param Collection<int, ProfessionSuggestion> $suggestions */
    private function loadReferences(Collection $suggestions): void
    {
        if ($suggestions->isEmpty()) {
            return;
        }
        $locale = app()->getLocale();
        $categories = $suggestions->pluck('category_id')->unique();
        $ids = $suggestions->flatMap(static fn (ProfessionSuggestion $row) => [
            $row->subcategory_id, $row->profession_id, ...$row->possible_duplicate_ids,
        ])->filter()->unique();
        $catalog = ReferenceEntry::query()->where('active', true)->withoutInactiveAncestors()
            ->where(static fn (Builder $entries) => $entries->whereKey($ids->all())
                ->orWhere(static fn (Builder $roots) => $roots->where('kind', 'categories')->whereIn('native_id', $categories)))
            ->get(['id', 'kind', 'native_id', 'parent_id', 'code', 'name', 'labels'])->keyBy('id');
        $roots = $catalog->where('kind', 'categories')->keyBy('native_id');
        $labels = $catalog->map(static fn (ReferenceEntry $entry) => ReferenceCatalog::label($entry, $locale, config('app.fallback_locale')));
        foreach ($suggestions as $row) {
            $category = $roots->get($row->category_id);
            $subcategory = $catalog->get($row->subcategory_id);
            $duplicates = [];
            foreach ($row->possible_duplicate_ids as $id) {
                $entry = $catalog->get($id);
                if ($entry?->kind === 'professions') {
                    $duplicates[] = ['id' => $entry->id, 'code' => $entry->code, 'name' => $labels->get($entry->id)];
                }
            }
            $row->setRelation('catalogDetails', [
                'category_label' => $category ? $labels->get($category->id) : null,
                'subcategory_label' => $category && $subcategory?->parent_id === $category->id ? $labels->get($subcategory->id) : null,
                'profession_id' => $catalog->get($row->profession_id)?->kind === 'professions' ? $row->profession_id : null,
                'possible_duplicates' => $duplicates,
            ]);
        }
    }

    /**
     * Use the same normalized labels and indexed synonym tokens as the catalog.
     * Partial matches help the reviewer, but do not prevent distinct occupations being added.
     *
     * @param  list<string>  $aliases
     * @return list<int>
     */
    public function possibleDuplicates(string $name, array $aliases): array
    {
        $exact = $this->exact($name, $aliases)->where('active', true)->withoutInactiveAncestors()
            ->orderBy('code')->limit(10)->pluck('id')->all();
        if ($exact !== []) {
            return $exact;
        }

        return OccupationSearch::matching('professions', $name)->orderBy('code')->limit(5)->pluck('id')->all();
    }

    /**
     * Include disabled records when checking a proposed addition to the global catalog.
     *
     * @param  list<string>  $aliases
     * @return Builder<ReferenceEntry>
     */
    public function exact(string $name, array $aliases): Builder
    {
        $names = [$name, ...$aliases];
        $normalized = array_unique(array_map(OccupationIndex::normalize(...), $names));
        $tokens = array_unique([...$names, ...$normalized, ...array_map(mb_strtolower(...), $names)]);

        return ReferenceEntry::query()->where('kind', 'professions')->where(static function (Builder $entries) use ($normalized, $tokens): void {
            $entries->whereIn('name', $tokens)
                ->orWhereHas('occupationTerms', static fn (Builder $terms) => $terms->whereIn('normalized', $normalized))
                ->orWhereHas('synonyms', static fn (Builder $aliases) => $aliases->visible()
                    ->whereIn('normalized', $normalized))
                ->orWhere(static fn (Builder $legacy) => $legacy->whereDoesntHave('occupationTerms')
                    ->where(static fn (Builder $names) => self::matchTerms($names, $tokens)))
                ->orWhereHas('sourceRecords', static fn (Builder $sources) => $sources
                    ->where(static fn (Builder $legacy) => $legacy->where('source', LpkDataset::SOURCE)
                        ->orWhereDoesntHave('reference.synonyms'))
                    ->where(static fn (Builder $names) => self::matchTerms($names, $tokens)));
        });
    }

    /**
     * ReferenceSearchTerms separates indexed labels and aliases with ASCII unit separators.
     * Match whole tokens so a broad title does not prevent the addition of a specialization.
     *
     * @param  Builder<*>  $names
     * @param  array<int,string>  $tokens
     */
    private static function matchTerms(Builder $names, array $tokens): void
    {
        $names->whereIn('search_terms', $tokens);
        foreach ($tokens as $token) {
            if (strpbrk($token, "%_\x1f") !== false) {
                continue;
            }
            $names->orWhereLike('search_terms', $token."\x1f%")
                ->orWhereLike('search_terms', "%\x1f".$token)
                ->orWhereLike('search_terms', "%\x1f".$token."\x1f%");
        }
    }
}
