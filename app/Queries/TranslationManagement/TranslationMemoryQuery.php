<?php

namespace App\Queries\TranslationManagement;

use App\Enums\TranslationManagement\TranslationDomain;
use App\Enums\TranslationManagement\TranslationSource;
use App\Enums\TranslationManagement\TranslationStatus;
use App\Models\TranslationManagement\TranslationRevision;
use App\Models\Users\User;
use App\Services\Localization\TranslationAccess;
use App\Services\TranslationManagement\TranslationCatalog;
use Illuminate\Support\Str;

final readonly class TranslationMemoryQuery
{
    private const RESULT_LIMIT = 25;

    private const MAX_CANDIDATES = 100;

    public function __construct(private TranslationCatalog $catalog) {}

    /** @return list<array{key: string, domain: string, source_text: string, target_text: string}> */
    public function search(User $actor, string $locale, string $sourceText, ?TranslationDomain $domain): array
    {
        TranslationAccess::assert($actor, $locale, $domain?->value);
        $search = mb_convert_case(Str::squish($sourceText), MB_CASE_FOLD, 'UTF-8');
        $candidates = [];
        foreach ($this->catalog->definitions() as $key => $definition) {
            if (($domain === null || $definition->domain === $domain)
                && mb_convert_case(Str::squish($definition->sourceText), MB_CASE_FOLD, 'UTF-8') === $search
                && TranslationAccess::allows($actor, $locale, $definition->domain->value)) {
                $candidates[$key] = $definition;
            }
            if (count($candidates) >= self::MAX_CANDIDATES) {
                break;
            }
        }
        if ($candidates === []) {
            return [];
        }

        $latestReview = TranslationRevision::query()
            ->where('locale', $locale)
            ->whereIn('key', array_keys($candidates))
            ->whereIn('status', [TranslationStatus::Approved, TranslationStatus::Published, TranslationStatus::Rejected, TranslationStatus::Missing])
            ->groupBy('key')
            ->selectRaw('MAX(id)');
        $results = [];
        foreach (TranslationRevision::query()->whereIn('id', $latestReview)->latest('id')->get() as $revision) {
            if (! in_array($revision->status, [TranslationStatus::Approved, TranslationStatus::Published], true)
                || $revision->source === TranslationSource::LanguageFile) {
                continue;
            }
            $definition = $candidates[$revision->key];
            if ($revision->source_hash === $definition->sourceHash() && $revision->text !== null && trim($revision->text) !== '') {
                $results[] = [
                    'key' => $definition->key,
                    'domain' => $definition->domain->value,
                    'source_text' => $definition->sourceText,
                    'target_text' => $revision->text,
                ];
            }
            if (count($results) >= self::RESULT_LIMIT) {
                break;
            }
        }

        return $results;
    }
}
