<?php

namespace App\Queries\Localization;

use App\Models\Localization\GlossaryEntry;
use App\Models\Users\User;
use App\Services\Localization\TranslationAccess;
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
    public function glossary(User $actor, string $locale, ?string $source, ?string $query, int $page): LengthAwarePaginator
    {
        TranslationAccess::assert($actor, $locale);
        $entries = GlossaryEntry::query()->where('target_locale', $locale)
            ->when($source !== null, fn ($builder) => $builder->where('source_locale', $source));
        if ($query !== null) {
            $search = GlossaryEntry::normalize($query);
            $entries->whereRaw('(instr(source_normalized, ?) > 0 OR instr(preferred_normalized, ?) > 0)', [$search, $search]);
        }

        return $entries->orderBy('source_normalized')->orderBy('id')->paginate(self::PAGE_SIZE, page: $page);
    }
}
