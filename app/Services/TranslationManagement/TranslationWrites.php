<?php

namespace App\Services\TranslationManagement;

use App\Data\TranslationManagement\TranslationEntry;
use App\Data\TranslationManagement\TranslationKey;
use App\Enums\TranslationManagement\TranslationSource;
use App\Enums\TranslationManagement\TranslationStatus;
use App\Exceptions\ApiProblem;
use App\Models\TranslationManagement\TranslationRevision;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use App\Services\Localization\ManagedLanguage;
use App\Services\Localization\TranslationAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TranslationWrites
{
    public function __construct(
        private readonly ManagedLanguage $languages,
        private readonly TranslationCatalog $catalog,
        private readonly AuditLogger $audit,
    ) {}

    public function resolve(User $actor, string $locale, string $key): TranslationKey
    {
        return $this->resolveMany($actor, $locale, [$key])[$key];
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, TranslationKey>
     */
    public function resolveMany(User $actor, string $locale, array $keys): array
    {
        TranslationAccess::assert($actor, $locale);
        $this->languages->requireAvailable($locale);
        $allowed = [];
        $definitions = [];
        foreach ($keys as $key) {
            $definition = $this->catalog->definition($key);
            if ($definition === null) {
                throw ValidationException::withMessages(['key' => __('translations.errors.unknown_key')]);
            }
            $domain = $definition->domain->value;
            $allowed[$domain] ??= TranslationAccess::allows($actor, $locale, $domain);
            abort_unless($allowed[$domain], 403);
            $definitions[$key] = $definition;
        }

        return $definitions;
    }

    public function entry(string $locale, TranslationKey $definition): TranslationEntry
    {
        return new TranslationEntry(
            $definition, $locale,
            $this->revisions($locale, $definition->key)->latest('revision')->first(),
            $this->catalog->shipped($locale)[$definition->key] ?? null,
            $this->catalog->published($this->languages->latest($locale))[$definition->key] ?? null,
        );
    }

    /** @param array<string, TranslationKey> $definitions @return array<string, TranslationEntry> */
    public function entries(string $locale, array $definitions): array
    {
        if ($definitions === []) {
            return [];
        }

        $revisions = $this->latestRevisions($locale, array_keys($definitions));
        $shipped = $this->catalog->shipped($locale);
        $published = $this->catalog->published($this->languages->latest($locale));

        return array_map(static fn (TranslationKey $definition): TranslationEntry => new TranslationEntry(
            $definition, $locale, $revisions->get($definition->key),
            $shipped[$definition->key] ?? null, $published[$definition->key] ?? null,
        ), $definitions);
    }

    /** @param list<string> $keys @return \Illuminate\Support\Collection<string, TranslationRevision> */
    public function latestRevisions(string $locale, array $keys): Collection
    {
        if ($keys === []) {
            return collect();
        }

        $latest = TranslationRevision::query()->where('locale', $locale)->whereIn('key', $keys)
            ->selectRaw('MAX(revision) AS revision, key')->groupBy('key');

        return TranslationRevision::query()->where('translation_revisions.locale', $locale)
            ->joinSub($latest, 'latest', fn ($join) => $join
                ->on('translation_revisions.key', '=', 'latest.key')
                ->on('translation_revisions.revision', '=', 'latest.revision'))
            ->get('translation_revisions.*')->keyBy('key');
    }

    public function verifyRevision(TranslationEntry $entry, int $expected): void
    {
        ApiProblem::when(($entry->latest->revision ?? 0) !== $expected, 409, 'translations.errors.revision_conflict');
    }

    public function append(User $actor, TranslationEntry $entry, ?string $text, TranslationStatus $status, TranslationSource $source, ?string $comment, ?int $reviewer, ?string $sourceHash = null): TranslationRevision
    {
        $change = TranslationRevision::query()->create([
            'locale' => $entry->locale,
            'key' => $entry->definition->key,
            'revision' => ($entry->latest->revision ?? 0) + 1,
            'text' => $text,
            'previous_text' => $entry->text(),
            'status' => $status,
            'previous_status' => $entry->status(),
            'source' => $source,
            'source_hash' => $sourceHash ?? $entry->definition->sourceHash(),
            'actor_id' => $actor->id,
            'reviewer_id' => $reviewer,
            'comment' => $comment,
            'published_at' => match ($status) {
                TranslationStatus::Published => now(),
                TranslationStatus::Missing => null,
                default => $entry->latest?->published_at,
            },
        ]);
        $this->audit->record('translation.'.$status->value, null, [
            'locale' => $entry->locale,
            'key' => $entry->definition->key,
            'revision' => $change->revision,
        ]);

        return $change;
    }

    /** @return Builder<TranslationRevision> */
    public function revisions(string $locale, string $key): Builder
    {
        return TranslationRevision::query()->where('locale', $locale)->where('key', $key);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $operation
     * @return T
     */
    public function transaction(callable $operation): mixed
    {
        try {
            return DB::transaction($operation, 3);
        } catch (UniqueConstraintViolationException) {
            throw ApiProblem::translated(409, 'translations.errors.revision_conflict');
        }
    }
}
