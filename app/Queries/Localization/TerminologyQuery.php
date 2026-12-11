<?php

namespace App\Queries\Localization;

use App\Models\Localization\GlossaryEntry;
use App\Models\Localization\ManagedLocale;
use App\Models\Users\User;
use App\Services\Localization\TranslationAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

final readonly class TerminologyQuery
{
    private const PAGE_SIZE = 25;

    /** @return list<array{code: string, name: string, available_as_target: bool}> */
    public function languages(User $actor): array
    {
        return ManagedLocale::query()->orderByDesc('is_default')->orderBy('sort_order')->orderBy('name')
            ->limit(100)->get(['code', 'name', 'native_name'])->map(static fn (ManagedLocale $locale): array => [
                'code' => $locale->code,
                'name' => $locale->native_name ?? $locale->name,
                'available_as_target' => TranslationAccess::allows($actor, $locale->code),
            ])->all();
    }

    /** @return LengthAwarePaginator<int, GlossaryEntry> */
    public function glossary(User $actor, string $locale, ?string $source, ?string $query, int $page, ?string $sourceText = null): LengthAwarePaginator
    {
        TranslationAccess::assert($actor, $locale);
        $entries = GlossaryEntry::query()->where('target_locale', $locale)
            ->when($source !== null, fn ($builder) => $builder->where('source_locale', $source));
        $search = $query === null ? null : GlossaryEntry::normalize($query);
        $literal = $search !== null && strpbrk($search, '%_') !== false ? $search : null;
        if ($search !== null && $search !== '') {
            $pattern = '%'.$search.'%';
            $entries->where(static fn (Builder $terms) => $terms->whereLike('source_normalized', $pattern)
                ->orWhereLike('preferred_normalized', $pattern));
        }

        if ($sourceText !== null) {
            $entries->where('source_locale', 'en')->orderByDesc('is_required');
        }
        $entries->orderBy('source_normalized')->orderBy('id');

        return $sourceText === null && $literal === null
            ? $entries->paginate(self::PAGE_SIZE, page: $page)
            : $this->filteredPage($entries, $literal, $sourceText === null ? null : GlossaryEntry::normalize($sourceText), $page);
    }

    /**
     * @param  Builder<GlossaryEntry>  $entries
     * @return LengthAwarePaginator<int, GlossaryEntry>
     */
    private function filteredPage(Builder $entries, ?string $literal, ?string $text, int $page): LengthAwarePaginator
    {
        $start = ($page - 1) * self::PAGE_SIZE;
        $total = 0;
        $items = [];
        foreach ($entries->cursor() as $entry) {
            if ($literal !== null && ! str_contains($entry->source_normalized, $literal)
                && ! str_contains($entry->preferred_normalized, $literal)) {
                continue;
            }
            if ($text !== null && ! $this->appearsInContext($entry, $text)) {
                continue;
            }
            if ($total >= $start && count($items) < self::PAGE_SIZE) {
                $items[] = $entry;
            }
            $total++;
        }

        return new LengthAwarePaginator($items, $total, self::PAGE_SIZE, $page);
    }

    private function appearsInContext(GlossaryEntry $entry, string $text): bool
    {
        return str_contains($text, $entry->source_normalized)
            && preg_match('/(?<![\p{L}\p{M}\p{N}])'.preg_quote(GlossaryEntry::normalize($entry->source_term), '/').'(?![\p{L}\p{M}\p{N}])/u', $text) === 1;
    }
}
