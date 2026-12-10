<?php

namespace App\Queries\Localization;

use App\Models\Localization\GlossaryEntry;
use App\Models\Users\User;
use App\Services\Localization\TranslationAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final readonly class TerminologyQuery
{
    private const PAGE_SIZE = 25;

    /** @return list<array{code: string, name: string, available_as_target: bool}> */
    public function languages(User $actor): array
    {
        return DB::table('managed_languages')->orderByDesc('is_default')->orderBy('sort_order')->orderBy('name')
            ->limit(100)->get(['code', 'name', 'native_name'])->map(static fn (object $locale): array => [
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
        if ($query !== null) {
            $search = GlossaryEntry::normalize($query);
            $entries->whereRaw('(instr(source_normalized, ?) > 0 OR instr(preferred_normalized, ?) > 0)', [$search, $search]);
        }

        if ($sourceText !== null) {
            return $this->contextPage($entries, GlossaryEntry::normalize($sourceText), $page);
        }

        return $entries->orderBy('source_normalized')->orderBy('id')->paginate(self::PAGE_SIZE, page: $page);
    }

    /**
     * @param  Builder<GlossaryEntry>  $entries
     * @return LengthAwarePaginator<int, GlossaryEntry>
     */
    private function contextPage(Builder $entries, string $text, int $page): LengthAwarePaginator
    {
        $start = ($page - 1) * self::PAGE_SIZE;
        $total = 0;
        $items = [];
        $candidates = $entries->where('source_locale', 'en')
            ->whereRaw('instr(?, source_normalized) > 0', [$text])
            ->orderByDesc('is_required')->orderBy('source_normalized')->orderBy('id')->cursor();
        foreach ($candidates as $entry) {
            $term = preg_quote(GlossaryEntry::normalize($entry->source_term), '/');
            if (preg_match('/(?<![\p{L}\p{M}\p{N}])'.$term.'(?![\p{L}\p{M}\p{N}])/u', $text) !== 1) {
                continue;
            }
            if ($total >= $start && count($items) < self::PAGE_SIZE) {
                $items[] = $entry;
            }
            $total++;
        }

        return new LengthAwarePaginator($items, $total, self::PAGE_SIZE, $page);
    }
}
