<?php

namespace App\Actions\JobCategories;

use App\Enums\JobCategories\OccupationLinkKind;
use App\Exceptions\ApiProblem;
use App\Models\JobCategories\OccupationReferenceLink;
use App\Models\JobCategories\ReferenceEntry;
use App\Queries\JobCategories\OccupationLinks;
use App\Services\Audit\AuditLogger;
use App\Services\JobCategories\LpkDataset;
use App\Services\JobCategories\OccupationIndex;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class UpdateOccupationLinks
{
    public function __construct(private OccupationLinks $links, private AuditLogger $audit) {}

    /** @param list<int> $targets */
    public function run(int $id, OccupationLinkKind $kind, string $revision, array $targets): array
    {
        return DB::transaction(function () use ($id, $kind, $revision, $targets): array {
            $profession = $this->links->profession($id);
            $current = $this->links->read($profession, $kind);
            if (! hash_equals($current['revision'], $revision)) {
                throw ApiProblem::translated(409, 'api_errors.conflict', code: 'occupation_links_revision_conflict');
            }

            $previous = $current['entries']->modelKeys();
            $added = array_values(array_diff($targets, $previous));
            $removed = array_values(array_diff($previous, $targets));
            if ($added === [] && $removed === []) {
                return $current;
            }

            $this->validateTargets($profession, $kind, $added);
            OccupationReferenceLink::query()->where('occupation_id', $id)->where('kind', $kind)
                ->whereIn('reference_id', $removed)->update(['enabled' => false]);
            OccupationReferenceLink::query()->upsert(array_map(static fn (int $target): array => [
                'occupation_id' => $id, 'kind' => $kind->value, 'reference_id' => $target, 'enabled' => true,
            ], $added), ['occupation_id', 'kind', 'reference_id'], ['enabled']);
            OccupationIndex::invalidate();
            $this->audit->record('reference.occupation_links_updated', null, [
                'entry_id' => $id, 'kind' => $kind->value, 'added' => count($added), 'removed' => count($removed),
            ]);

            return $this->links->read($profession, $kind);
        }, 3);
    }

    /** @param list<int> $added */
    private function validateTargets(ReferenceEntry $profession, OccupationLinkKind $kind, array $added): void
    {
        if ($added === []) {
            return;
        }
        if ($kind === OccupationLinkKind::Category && $profession->sourceRecords()->where('source', LpkDataset::SOURCE)->exists()) {
            throw ValidationException::withMessages(['reference_ids' => __('jobboard_validation.occupation_branch')]);
        }
        if ($kind === OccupationLinkKind::Related && (in_array($profession->id, $added, true)
            || $profession->linkedOccupations()->wherePivot('kind', $kind)->whereKey($added)->exists())) {
            throw ValidationException::withMessages(['reference_ids' => __('jobboard_validation.active_option')]);
        }
        $valid = ReferenceEntry::query()->whereKey($added)->whereIn('kind', $kind->targetKinds())
            ->where('active', true)->withoutInactiveAncestors()
            ->when($kind === OccupationLinkKind::Category && $profession->parent_id !== null,
                fn (Builder $targets) => $targets->whereKeyNot($profession->parent_id))
            ->count();
        if ($valid !== count($added)) {
            throw ValidationException::withMessages(['reference_ids' => __('jobboard_validation.active_option')]);
        }

        $other = $kind->otherSkillLink();
        if ($other !== null && $profession->occupationReferences()->wherePivot('kind', $other)->whereKey($added)->exists()) {
            throw ValidationException::withMessages(['reference_ids' => __('jobboard_validation.occupation_skill_overlap')]);
        }
    }
}
