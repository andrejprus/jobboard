<?php

namespace App\Http\Controllers\Api\V1\Candidate;

use App\Http\Requests\Candidate\ReorderWorkExperienceRequest;
use App\Http\Requests\Candidate\SearchProfileEntriesRequest;
use App\Http\Requests\Candidate\StoreProfileEntryRequest;
use App\Http\Requests\Candidate\UpdateProfileEntryRequest;
use App\Http\Resources\Candidate\ProfileEntryResource;
use App\Models\Candidate\ProfileEntry;
use App\Models\Skill;
use App\Support\Candidates\ProfileAssets;
use App\Support\Candidates\ProfileEntryWriter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProfileEntryController
{
    public function index(SearchProfileEntriesRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $entries = $this->ordered(ProfileEntry::query()->where('user_id', $request->user()->id)
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('type', $type)))
            ->paginate(25)->withQueryString();

        $this->loadSkills($entries->getCollection());

        return ProfileEntryResource::collection($entries);
    }

    public function store(StoreProfileEntryRequest $request): JsonResponse
    {
        $input = $request->validated();
        $entry = new ProfileEntry(['type' => $input['type'], 'user_id' => $request->user()->id]);
        ProfileEntryWriter::save($request->user(), $entry, $input['data']);

        $this->loadSkills(new Collection([$entry]));

        return (new ProfileEntryResource($entry))->response()->setStatusCode(201);
    }

    public function update(UpdateProfileEntryRequest $request, int $id): ProfileEntryResource
    {
        $entry = $request->entry();
        $input = $request->validated();
        ProfileEntryWriter::save($request->user(), $entry, $input['data']);

        $this->loadSkills(new Collection([$entry]));

        return new ProfileEntryResource($entry);
    }

    public function destroy(Request $request, int $id): Response
    {
        ProfileEntryWriter::destroy($request->user(), $this->owned($request, $id));

        return response()->noContent();
    }

    public function document(Request $request, int $id): StreamedResponse
    {
        $entry = $this->owned($request, $id);
        abort_unless($entry->type === 'certificate' && isset($entry->data['document_path']), 404);

        return ProfileAssets::read([
            'path' => $entry->data['document_path'],
            'name' => $entry->data['document_name'],
        ]);
    }

    public function orderWork(ReorderWorkExperienceRequest $request): JsonResponse
    {
        $data = $request->validated();
        $ids = array_map(intval(...), $data['ids']);

        DB::transaction(function () use ($request, $ids) {
            $userId = $request->user()->id;
            $all = $this->ordered(ProfileEntry::query()->where(['user_id' => $userId, 'type' => 'work']))->pluck('id')->all();
            abort_if(array_diff($ids, $all) !== [], 404);

            $positions = array_flip($ids);
            $ordered = $all;
            // The replacement order consumes the caller's ids sequentially.
            $next = 0;
            foreach ($all as $index => $id) {
                if (isset($positions[$id])) {
                    $ordered[$index] = $ids[$next++];
                }
            }

            foreach (array_chunk($ordered, 100, true) as $chunk) {
                ProfileEntry::query()->where(['user_id' => $userId, 'type' => 'work'])->whereKey(array_values($chunk))
                    ->update(['sort_order' => DB::raw('CASE id '.implode(' ', array_map(
                        fn ($position) => 'WHEN '.(int) $chunk[$position].' THEN '.(int) $position,
                        array_keys($chunk),
                    )).' END')]);
            }
        }, attempts: 3);

        return response()->json(['data' => ['saved' => true]]);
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

    private function owned(Request $request, int $id): ProfileEntry
    {
        return ProfileEntry::query()->where('user_id', $request->user()->id)->findOrFail($id);
    }
}
