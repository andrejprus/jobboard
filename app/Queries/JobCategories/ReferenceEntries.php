<?php

namespace App\Queries\JobCategories;

use App\Models\Skills\SkillSynonym;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final readonly class ReferenceEntries
{
    public function __construct(private ReferenceCatalog $catalog) {}

    public function paginate(
        string $kind, int $pageSize, int $page, bool $includeInactive = false, ?int $parentId = null, ?string $search = null, array $ids = [],
    ): LengthAwarePaginator {
        $entries = $this->catalog->entries($kind, $includeInactive)
            ->when($parentId !== null, fn (Builder $query) => $query->where('registry.parent_id', $parentId));

        if (filled($search) || $ids !== []) {
            $entries = DB::query()->fromSub($entries->reorder(), 'reference_options')
                ->when($ids !== [], fn (Builder $query) => $query->whereIn('id', $ids))
                ->when(filled($search), fn (Builder $query) => $query->where(fn (Builder $matches) => $matches
                    ->whereRaw('instr(LOWER(reference_options.code), LOWER(?)) > 0', [$search])
                    ->orWhereRaw('instr(LOWER(reference_options.name), LOWER(?)) > 0', [$search])
                    ->orWhereExists(fn (Builder $translation) => $translation->selectRaw('1')
                        ->fromRaw('json_each(reference_options.labels) AS reference_label')
                        ->whereRaw('instr(LOWER(reference_label.value), LOWER(?)) > 0', [$search]))
                    ->when($kind === 'skills', fn (Builder $skills) => $skills
                        ->orWhereIn('reference_options.id', SkillSynonym::matchingSkills([$search])))))
                ->orderBy('sort_order')->orderBy('name')->orderBy('id');
        }

        $pageOfEntries = $entries->paginate($pageSize, page: $page);

        if ($includeInactive && $kind === 'skills') {
            $this->catalog->loadSkillSynonyms($pageOfEntries->getCollection());
        }

        return $pageOfEntries;
    }

    public function defaultLocale(): ?string
    {
        return DB::table('managed_languages')->where('is_default', true)->value('code');
    }
}
