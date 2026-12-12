<?php

namespace App\Queries\Candidates;

use App\Models\Notifications\ResumeAlert;
use App\Models\Users\User;
use App\Queries\Jobs\JobFilterLabels;
use Illuminate\Pagination\CursorPaginator;

final class ResumeAlerts
{
    public function __construct(private readonly JobFilterLabels $labels) {}

    /** @param list<ResumeAlert> $alerts */
    public function loadLabels(array $alerts): void
    {
        $selections = array_map(static fn (ResumeAlert $alert): array => $alert->search_criteria ?? [], $alerts);
        $labels = $this->labels->resolve($selections);
        foreach ($alerts as $index => $alert) {
            $alert->setRelation('filterLabels', collect($labels[$index]));
        }
    }

    public function labeled(ResumeAlert $alert): ResumeAlert
    {
        $this->loadLabels([$alert]);

        return $alert;
    }

    /** @return CursorPaginator<int, ResumeAlert> */
    public function paginate(User $actor, int $limit, ?string $cursor): CursorPaginator
    {
        $page = ResumeAlert::query()->whereBelongsTo($actor, 'user')->whereNull('company_id')
            ->latest()->latest('id')->cursorPaginate($limit, cursor: $cursor);
        $this->loadLabels($page->items());

        return $page;
    }
}
