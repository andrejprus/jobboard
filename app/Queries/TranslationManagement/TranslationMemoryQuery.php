<?php

namespace App\Queries\TranslationManagement;

use App\Data\TranslationManagement\TranslationKey;
use App\Enums\TranslationManagement\TranslationDomain;
use App\Enums\TranslationManagement\TranslationSource;
use App\Enums\TranslationManagement\TranslationStatus;
use App\Models\TranslationManagement\TranslationRevision;
use App\Models\Users\User;
use App\Services\Localization\TranslationAccess;
use App\Services\TranslationManagement\TranslationCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** @phpstan-type MemoryRow array{key: string, domain: string, source_text: string, target_text: string, match?: 'exact'|'similar', score?: int} */
final readonly class TranslationMemoryQuery
{
    private const RESULT_LIMIT = 25;

    private const MAX_CANDIDATES = 100;

    private const MAX_SIMILAR_CANDIDATES = 250;

    private const MIN_SIMILAR_CHARACTERS = 6;

    private const MAX_SIMILAR_CHARACTERS = 256;

    private const MIN_SIMILAR_SCORE = 60;

    public function __construct(private TranslationCatalog $catalog) {}

    /** @return list<MemoryRow> */
    public function search(User $actor, string $locale, string $sourceText, ?TranslationDomain $domain, bool $includeSimilar = false): array
    {
        TranslationAccess::assert($actor, $locale, $domain?->value);
        $search = $this->normalize($sourceText);
        $definitions = $this->catalog->definitions();
        $candidates = [];
        foreach ($definitions as $key => $definition) {
            if (($domain === null || $definition->domain === $domain)
                && $this->normalize($definition->sourceText) === $search
                && TranslationAccess::allows($actor, $locale, $definition->domain->value)) {
                $candidates[$key] = $definition;
            }
            if (count($candidates) >= self::MAX_CANDIDATES) {
                break;
            }
        }
        $results = [];
        if ($candidates !== []) {
            foreach ($this->reviewed($locale, array_keys($candidates))->get() as $revision) {
                $row = $this->matchingRevision($revision, $candidates[$revision->key]);
                if ($row !== null) {
                    $results[] = $includeSimilar ? [...$row, 'match' => 'exact', 'score' => 100] : $row;
                }
                if (count($results) >= self::RESULT_LIMIT) {
                    return $results;
                }
            }
        }

        if (! $includeSimilar) {
            return $results;
        }

        return [
            ...$results,
            ...$this->similar($actor, $locale, $domain, $search, $definitions, self::RESULT_LIMIT - count($results)),
        ];
    }

    /**
     * @param  array<string, TranslationKey>  $definitions
     * @return list<MemoryRow>
     */
    private function similar(User $actor, string $locale, ?TranslationDomain $domain, string $search, array $definitions, int $limit): array
    {
        $pattern = $this->trigrams($search);
        if ($pattern === []) {
            return [];
        }

        $matches = [];
        foreach ($this->reviewed($locale)->limit(self::MAX_SIMILAR_CANDIDATES)->get() as $revision) {
            $definition = $definitions[$revision->key] ?? null;
            if ($definition === null || ($domain !== null && $definition->domain !== $domain)
                || ! TranslationAccess::allows($actor, $locale, $definition->domain->value)) {
                continue;
            }
            $row = $this->matchingRevision($revision, $definition);
            $source = $this->normalize($definition->sourceText);
            if ($row === null || $source === $search) {
                continue;
            }
            $score = $this->similarity($pattern, $this->trigrams($source));
            if ($score >= self::MIN_SIMILAR_SCORE) {
                $matches[] = ['review' => $revision->id, 'score' => $score, 'row' => [...$row, 'match' => 'similar', 'score' => $score]];
            }
        }
        usort($matches, static fn (array $a, array $b): int => [$b['score'], $b['review']] <=> [$a['score'], $a['review']]);

        return array_column(array_slice($matches, 0, $limit), 'row');
    }

    /**
     * @param  list<string>|null  $keys
     * @return Builder<TranslationRevision>
     */
    private function reviewed(string $locale, ?array $keys = null): Builder
    {
        $revision = new TranslationRevision;
        $reviewStatuses = [TranslationStatus::Approved, TranslationStatus::Published, TranslationStatus::Rejected, TranslationStatus::Missing];

        return TranslationRevision::query()->where('locale', $locale)
            ->when($keys !== null, static fn (Builder $query) => $query->whereIn('key', $keys))
            ->whereDoesntHave('versionsOfKey', static fn (Builder $newer) => $newer
                ->whereColumn($newer->getModel()->qualifyColumn('locale'), $revision->qualifyColumn('locale'))
                ->whereColumn($newer->getModel()->getQualifiedKeyName(), '>', $revision->getQualifiedKeyName())
                ->whereIn('status', $reviewStatuses))
            ->whereIn('status', [TranslationStatus::Approved, TranslationStatus::Published])
            ->where('source', '!=', TranslationSource::LanguageFile)
            ->whereNotNull('text')
            ->latest('id');
    }

    /** @return MemoryRow|null */
    private function matchingRevision(TranslationRevision $revision, TranslationKey $definition): ?array
    {
        if ($revision->source_hash !== $definition->sourceHash() || $revision->text === null || trim($revision->text) === '') {
            return null;
        }

        return [
            'key' => $definition->key,
            'domain' => $definition->domain->value,
            'source_text' => $definition->sourceText,
            'target_text' => $revision->text,
        ];
    }

    private function normalize(string $text): string
    {
        return mb_convert_case(Str::squish($text), MB_CASE_FOLD, 'UTF-8');
    }

    /** @return array<string|int, int> */
    private function trigrams(string $value): array
    {
        if (mb_strlen($value) > self::MAX_SIMILAR_CHARACTERS) {
            return [];
        }
        $characters = mb_str_split(trim(preg_replace('/[^\p{L}\p{M}\p{N}]+/u', ' ', $value) ?? ''));
        if (count($characters) < self::MIN_SIMILAR_CHARACTERS) {
            return [];
        }

        $grams = [];
        for ($i = 0; $i + 2 < count($characters); $i++) {
            $sequence = $characters[$i].$characters[$i + 1].$characters[$i + 2];
            $grams[$sequence] = ($grams[$sequence] ?? 0) + 1;
        }

        return $grams;
    }

    /** @param array<string|int, int> $search @param array<string|int, int> $candidate */
    private function similarity(array $search, array $candidate): int
    {
        $overlap = 0;
        foreach ($search as $gram => $count) {
            $overlap += min($count, $candidate[$gram] ?? 0);
        }

        return min(99, intdiv(200 * $overlap, array_sum($search) + array_sum($candidate)));
    }
}
