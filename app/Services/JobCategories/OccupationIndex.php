<?php

namespace App\Services\JobCategories;

use App\Models\JobCategories\OccupationTerm;
use App\Support\Settings\ReferenceSearchTerms;
use Collator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class OccupationIndex
{
    public const KINDS = ['categories', 'subcategories', 'professions'];

    public const INDEXED = [...self::KINDS, 'positions', 'skills', 'skill_groups', 'isco_groups', 'industries', 'certifications'];

    private const REVISION = 'jobboard:occupations:revision';

    /** @var array<string, Collator> */
    private array $collators = [];

    public static function revision(): string
    {
        return Cache::rememberForever(self::REVISION, static fn (): string => (string) Str::uuid());
    }

    public static function invalidate(): void
    {
        DB::afterCommit(static fn () => Cache::forever(self::REVISION, (string) Str::uuid()));
    }

    public static function normalize(string $name): string
    {
        $text = mb_strtolower(Str::transliterate($name, '', true));
        $search = preg_replace('/[^a-z0-9+#]+/', ' ', $text);

        return trim($search ?? '') ?: Str::squish(mb_strtolower($name));
    }

    public static function terms(array $aliases): string
    {
        $names = array_filter(Arr::flatten($aliases), static fn ($value) => is_string($value) && trim($value) !== '');
        $folded = array_map(static fn (string $name): string => mb_strtolower(Str::squish($name)), $names);

        $phonetic = [];
        foreach ($folded as $label) {
            if (preg_match('/\p{Cyrillic}/u', $label)) {
                $phonetic[] = self::normalize(strtr($label, [
                    'ж' => 'zh', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'shch', 'х' => 'kh', 'ц' => 'ts', 'й' => 'y', 'ю' => 'yu', 'я' => 'ya',
                    'ё' => 'yo', 'э' => 'e', 'ы' => 'y', 'є' => 'ye', 'ї' => 'yi', 'і' => 'i', 'ъ' => '', 'ь' => '',
                ]));
            }
        }

        return ReferenceSearchTerms::flatten([...$names, ...$folded, ...array_map(self::normalize(...), $folded), ...$phonetic]);
    }

    public function key(string $label, string $locale): string
    {
        if (class_exists(Collator::class)) {
            $collator = $this->collators[$locale] ??= new Collator($locale);
            $key = $collator->getSortKey($label);
            if ($key) {
                return bin2hex($key);
            }
        }

        return bin2hex(self::normalize($label));
    }

    /** @param array<int, array<string,string>> $translations */
    public function update(array $translations): void
    {
        $rows = [];
        foreach ($translations as $id => $labels) {
            foreach ($labels as $locale => $label) {
                $rows[] = [
                    'reference_id' => $id, 'locale' => $locale, 'normalized' => self::normalize($label),
                    'sort_key' => $this->key($label, $locale),
                ];
            }
        }
        foreach (array_chunk($rows, 200) as $batch) {
            OccupationTerm::query()->upsert($batch, ['reference_id', 'locale'], ['normalized', 'sort_key']);
        }
    }
}
