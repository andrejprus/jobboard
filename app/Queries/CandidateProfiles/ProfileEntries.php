<?php

namespace App\Queries\CandidateProfiles;

use App\Models\CandidateProfiles\ProfileEntry;
use App\Services\JobCategories\ReferenceCatalog;
use App\Support\CandidateProfiles\ProfileEvidence;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

final class ProfileEntries
{
    public const ORDER = "sort_order IS NULL, sort_order, json_extract(data, '$.current') DESC, json_extract(data, '$.starts_at') DESC, id DESC";

    public function __construct(private readonly ReferenceCatalog $references) {}

    public function paginate(int $userId, ?string $type, int $page, ?string $search = null): LengthAwarePaginator
    {
        $entries = $this->ordered(ProfileEntry::query()->where('user_id', $userId)
            ->when($type, fn ($query, $type) => $query->where('type', $type))
            ->when($search !== null && $search !== '', fn ($query) => $query
                ->whereRaw("instr(lower(coalesce(json_extract(data, '$.name'), json_extract(data, '$.title'), '')), lower(?)) > 0", [$search])))
            ->paginate(25, page: $page);
        $this->loadDetails($entries->getCollection());

        return $entries;
    }

    public function owned(int $userId, int $id): ProfileEntry
    {
        return ProfileEntry::query()->where('user_id', $userId)->findOrFail($id);
    }

    public function withDetails(ProfileEntry $entry): ProfileEntry
    {
        $this->loadDetails(new Collection([$entry]));

        return $entry;
    }

    private function loadDetails(Collection $entries): void
    {
        $this->loadSkills($entries);
        $this->loadEvidence($entries);
        $this->loadCatalogLabels($entries);
        $work = $entries->where('type', 'work');
        $ids = $work->map(fn (ProfileEntry $entry) => $entry->data['job_type_id'] ?? null)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return;
        }

        $labels = $this->references->entries('employment_types', includeInactive: true)->whereIn('native.id', $ids)
            ->select(['native.id', 'native.name', 'registry.labels'])->get()
            ->mapWithKeys(fn (object $entry) => [$entry->id => ReferenceCatalog::label($entry, app()->getLocale(), config('app.fallback_locale'))]);
        foreach ($work as $entry) {
            $entry->setAttribute('employment_type_label', $labels->get($entry->data['job_type_id'] ?? 0));
        }
    }

    private function loadSkills(Collection $entries): void
    {
        $idsFor = fn (ProfileEntry $entry) => $entry->type === 'skill' ? (array) ($entry->data['skill_id'] ?? []) : ($entry->data['skill_ids'] ?? []);
        $ids = $entries->flatMap($idsFor)->map(fn ($id) => (int) $id)->unique();
        $skills = $ids->isEmpty() ? collect() : $this->references->entries('skills', includeInactive: true)
            ->whereIn('native.id', $ids)->select(['native.id', 'native.name', 'registry.labels'])->get()
            ->mapWithKeys(fn (object $skill) => [$skill->id => [
                'id' => $skill->id, 'name' => ReferenceCatalog::label($skill, app()->getLocale(), config('app.fallback_locale')),
            ]]);

        foreach ($entries as $entry) {
            $entry->setRelation('skillOptions', collect($idsFor($entry))->map(fn ($id) => $skills->get($id))->filter()
                ->values());
        }
    }

    private function loadCatalogLabels(Collection $entries): void
    {
        $education = $entries->where('type', 'education');
        $languages = $entries->where('type', 'language');
        $groups = [
            ['countries', $education, ['country_code' => 'country_code']],
            ['education_levels', $education, ['education_level_code' => 'education_level_code']],
            ['languages', $education->merge($languages), ['language_code' => 'language_code', 'locale' => 'language_code']],
            ['language_levels', $languages, [
                'proficiency' => 'proficiency_level', 'speaking' => 'speaking_level', 'writing' => 'writing_level',
                'reading' => 'reading_level', 'listening' => 'listening_level',
            ]],
        ];
        foreach ($groups as [$kind, $records, $fields]) {
            $codes = $records->flatMap(fn (ProfileEntry $entry) => array_values(array_intersect_key($entry->data, $fields)))
                ->filter(fn ($code) => is_string($code) && $code !== '')->map(fn (string $code) => mb_strtolower($code))->unique();
            if ($codes->isEmpty()) {
                continue;
            }
            $labels = $this->references->entries($kind, includeInactive: true)->whereIn('registry.code', $codes)
                ->select(['registry.code', 'registry.name', 'registry.labels'])->get()
                ->mapWithKeys(fn (object $row) => [$row->code => ReferenceCatalog::label($row, app()->getLocale(), config('app.fallback_locale'), $kind)]);
            foreach ($records as $entry) {
                $catalogLabels = $entry->getAttribute('catalog_labels') ?? [];
                foreach ($fields as $field => $output) {
                    $value = $entry->data[$field] ?? null;
                    if (is_string($value) && $labels->has($code = mb_strtolower($value))) {
                        $catalogLabels[$output] = $labels->get($code);
                    }
                }
                if ($catalogLabels !== []) {
                    $entry->setAttribute('catalog_labels', $catalogLabels);
                }
            }
        }
    }

    private function loadEvidence(Collection $entries): void
    {
        $owners = $entries->whereIn('type', ['skill', 'language']);
        if ($owners->isEmpty()) {
            return;
        }

        $links = $owners->mapWithKeys(fn (ProfileEntry $entry) => [$entry->id => ProfileEvidence::links($entry->type, $entry->data)]);
        $ids = $links->flatMap(fn (array $items) => array_column($items, 0))->unique()->values();
        $targets = $ids->isEmpty() ? collect() : ProfileEntry::query()
            ->where('user_id', $owners->first()->user_id)->whereKey($ids->all())
            ->select(['id', 'type'])
            ->selectRaw("coalesce(json_extract(data, '$.name'), json_extract(data, '$.title')) AS evidence_title")
            ->get()->keyBy('id');
        foreach ($owners as $entry) {
            $evidence = [];
            foreach ($links[$entry->id] as [$id, $type]) {
                $target = $targets->get($id);
                if ($target?->type === $type && is_string($target->getAttribute('evidence_title'))) {
                    $evidence[] = ['id' => $id, 'type' => $type, 'title' => $target->getAttribute('evidence_title')];
                }
            }
            $entry->setAttribute('evidence_options', $evidence);
        }
    }

    private function ordered(Builder $entries): Builder
    {
        return $entries->orderByRaw(self::ORDER);
    }
}
