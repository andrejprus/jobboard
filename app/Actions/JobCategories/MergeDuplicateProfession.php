<?php

namespace App\Actions\JobCategories;

use App\Enums\JobCategories\OccupationAliasKind;
use App\Exceptions\ApiProblem;
use App\Models\JobCategories\OccupationMerge;
use App\Models\JobCategories\OccupationReferenceLink;
use App\Models\JobCategories\OccupationSynonym;
use App\Models\JobCategories\ReferenceEntry;
use App\Queries\JobCategories\OccupationMerges;
use App\Services\Audit\AuditLogger;
use App\Services\JobCategories\OccupationIndex;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class MergeDuplicateProfession
{
    public function __construct(
        private OccupationMerges $merges,
        private ReassignProfessionUsage $usage,
        private AuditLogger $audit,
    ) {}

    public function execute(int $sourceId, int $targetId, string $revision): OccupationMerge
    {
        return DB::transaction(function () use ($sourceId, $targetId, $revision) {
            $previous = OccupationMerge::query()->lockForUpdate()->find($sourceId);
            if ($previous) {
                $this->check($previous->canonical_id === $targetId && hash_equals($previous->revision, $revision));

                return $previous;
            }

            $plan = $this->merges->preview($sourceId, lock: true);
            $this->check(! $plan['blocked'] && hash_equals($plan['revision'], $revision));
            $source = $plan['source'];
            $target = $plan['targets']->find($targetId);
            if (! $target) {
                throw ValidationException::withMessages(['target_id' => __('jobboard_validation.occupation_branch')]);
            }
            $this->mergeLabels($source, $target);
            $this->mergeLinks($source, $target);
            $this->usage->execute($source, $target);
            $record = $source->merge()->create(['canonical_id' => $target->id, 'revision' => $revision]);
            $source->forceFill(['active' => false])->save();
            $this->audit->record('reference.occupation_merged', null, ['entry_id' => $source->id, 'canonical_id' => $target->id]);
            OccupationIndex::invalidate();

            return $record;
        }, attempts: 3);
    }

    private function check(bool $valid): void
    {
        if (! $valid) {
            throw ApiProblem::translated(409, 'api_errors.conflict', code: 'occupation_merge_conflict');
        }
    }

    private function mergeLabels(ReferenceEntry $source, ReferenceEntry $target): void
    {
        $labels = json_decode($source->labels ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        $preferred = json_decode($target->labels ?? '{}', true, flags: JSON_THROW_ON_ERROR) + $labels;
        $retained = json_decode($target->description_labels ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        $notes = $retained + json_decode($source->description_labels ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        $revisions = ($target->description_revisions ?? []) + array_diff_key($source->description_revisions ?? [], $retained);
        $target->forceFill([
            'labels' => json_encode($preferred, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'description_revisions' => $revisions ?: null,
            'description_labels' => json_encode($notes, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ])->save();

        $known = [];
        foreach ($target->synonyms()->get(['locale', 'normalized']) as $row) {
            $known[$row->locale][$row->normalized] = true;
        }
        foreach ($preferred as $locale => $name) {
            $known[$locale][OccupationIndex::normalize($name)] = true;
        }
        $aliases = [];
        $add = static function (string $locale, string $name, OccupationAliasKind $kind) use (&$known, &$aliases, $target): void {
            $normalized = OccupationIndex::normalize($name);
            if ($normalized === '' || isset($known[$locale][$normalized])) {
                return;
            }
            $known[$locale][$normalized] = true;
            $aliases[] = [
                'reference_id' => $target->id, 'name' => $name, 'locale' => $locale, 'normalized' => $normalized,
                'source' => 'editor', 'kind' => $kind->value, 'active' => true,
            ];
        };
        foreach ($source->synonyms as $alias) {
            if ($alias->active) {
                $add($alias->locale, $alias->name, $alias->kind);
            }
        }
        foreach ($labels as $locale => $name) {
            $add($locale, $name, OccupationAliasKind::Historical);
        }
        foreach (array_chunk($aliases, 100) as $batch) {
            OccupationSynonym::query()->insert($batch);
        }
    }

    private function mergeLinks(ReferenceEntry $source, ReferenceEntry $target): void
    {
        $existing = $target->outgoingLinks()->pluck('reference_id')->all();
        $new = [];
        foreach ($source->outgoingLinks as $link) {
            if ($link->enabled && ! in_array($link->reference_id, $existing, true)) {
                $new[] = [
                    'occupation_id' => $target->id, 'reference_id' => $link->reference_id,
                    'kind' => $link->kind->value, 'enabled' => true,
                ];
            }
        }
        foreach (array_chunk($new, 200) as $batch) {
            OccupationReferenceLink::query()->insert($batch);
        }
    }
}
