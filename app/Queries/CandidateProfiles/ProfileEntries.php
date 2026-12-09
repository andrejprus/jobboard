<?php

namespace App\Queries\CandidateProfiles;

use App\Models\CandidateProfiles\ProfileEntry;
use App\Models\Skills\Skill;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

final class ProfileEntries
{
    public function paginate(int $userId, ?string $type, int $page): LengthAwarePaginator
    {
        $entries = $this->ordered(ProfileEntry::query()->where('user_id', $userId)
            ->when($type, fn ($query, $type) => $query->where('type', $type)))->paginate(25, page: $page);
        $this->loadSkills($entries->getCollection());

        return $entries;
    }

    public function workIds(int $userId): array
    {
        return $this->ordered(ProfileEntry::query()->where(['user_id' => $userId, 'type' => 'work']))->pluck('id')->all();
    }

    public function owned(int $userId, int $id): ProfileEntry
    {
        return ProfileEntry::query()->where('user_id', $userId)->findOrFail($id);
    }

    public function withSkills(ProfileEntry $entry): ProfileEntry
    {
        $this->loadSkills(new Collection([$entry]));

        return $entry;
    }

    private function loadSkills(Collection $entries): void
    {
        $idsFor = fn (ProfileEntry $entry) => $entry->type === 'skill' ? [$entry->data['skill_id']] : ($entry->data['skill_ids'] ?? []);
        $ids = $entries->flatMap($idsFor)->map(intval(...))->unique();
        $skills = Skill::query()->whereKey($ids->all())->get(['id', 'name'])->keyBy('id');

        foreach ($entries as $entry) {
            $entry->setRelation('skillOptions', collect($idsFor($entry))->map(fn ($id) => $skills->get($id))->filter()->values());
        }
    }

    private function ordered(Builder $entries): Builder
    {
        return $entries->orderByRaw('sort_order IS NULL')->orderBy('sort_order')
            ->orderByDesc('data->current')->orderByDesc('data->starts_at')->latest('id');
    }
}
