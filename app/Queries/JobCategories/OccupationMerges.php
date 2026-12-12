<?php

namespace App\Queries\JobCategories;

use App\Enums\JobCategories\OccupationLinkKind;
use App\Enums\JobCategories\ReferenceKind;
use App\Enums\Jobs\JobDraftStatus;
use App\Models\Audit\AuditLog;
use App\Models\JobCategories\OccupationReferenceLink;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobFormDraft;
use App\Models\Resumes\ResumeVersion;
use App\Services\JobCategories\OccupationIndex;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

final readonly class OccupationMerges
{
    /** A catalog import never qualifies as administrator-created merely because it has no ESCO identifier. */
    public function authored(int $entry): bool
    {
        return AuditLog::query()->where('action', 'reference.created')->where('meta->kind', ReferenceKind::Professions->value)
            ->where('meta->registry_id', $entry)->exists();
    }

    /** @return array{source:ReferenceEntry,revision:string,targets:Collection<int,ReferenceEntry>,blocked:bool} */
    public function preview(int $id, bool $lock = false): array
    {
        $source = ReferenceEntry::query()->where('kind', ReferenceKind::Professions)
            ->where('active', true)->withoutInactiveAncestors()->whereDoesntHave('sourceRecords')
            ->whereDoesntHave('merge')->with(['synonyms', 'outgoingLinks'])
            ->withExists(['children', 'incomingLinks', 'mergedDuplicates'])
            ->when($lock, static fn (Builder $entries) => $entries->lockForUpdate())->findOrFail($id);
        abort_unless($this->authored($id), 404);

        $names = [$source->name, ...array_values(json_decode($source->labels ?? '{}', true, flags: JSON_THROW_ON_ERROR))];
        $normalized = array_values(array_unique(array_filter(array_map(OccupationIndex::normalize(...), $names))));
        $targets = ReferenceEntry::query()->where('kind', ReferenceKind::Professions)->whereKeyNot($id)
            ->where('parent_id', $source->parent_id)->where('active', true)->withoutInactiveAncestors()
            ->where(static fn (Builder $entries) => $entries->whereIn('name', $names)
                ->orWhereHas('occupationTerms', static fn (Builder $terms) => $terms->whereIn('normalized', $normalized))
                ->orWhereHas('synonyms', static fn (Builder $aliases) => $aliases->visible()->whereIn('normalized', $normalized)))
            ->orderBy('id')->limit(30)->when($lock, static fn (Builder $entries) => $entries->lockForUpdate())
            ->get(['id', 'name', 'code', 'labels', 'description_labels', 'description_revisions', 'updated_at']);

        // Never change a signed version, a draft's base fingerprint or the meaning of a dependent branch.
        $blocked = $source->getAttribute('children_exists') || $source->getAttribute('incoming_links_exists')
            || $source->getAttribute('merged_duplicates_exists')
            || $source->outgoingLinks->contains(static fn (OccupationReferenceLink $link) => ! in_array($link->kind, [
                OccupationLinkKind::EssentialSkill, OccupationLinkKind::OptionalSkill, OccupationLinkKind::Certification, OccupationLinkKind::Industry,
            ], true))
            || JobFormDraft::query()->where('status', JobDraftStatus::Draft)
                ->where(static fn (Builder $draft) => $draft->whereIn('data->profession_id', [$id, (string) $id])
                    ->orWhere('data->profession_code', $source->code)
                    ->orWhereRelation('job.jobFormDetails', 'profession_id', $id))->exists()
            || ResumeVersion::query()->where('content->profession_code', $source->code)->exists();
        $revision = hash('sha256', json_encode([
            $source->getAttributes(), $source->synonyms->toArray(), $source->outgoingLinks->toArray(),
            $targets->toArray(), $blocked,
        ], JSON_THROW_ON_ERROR));

        return compact('source', 'revision', 'targets', 'blocked');
    }
}
