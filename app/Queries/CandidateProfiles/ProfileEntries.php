<?php

namespace App\Queries\CandidateProfiles;

use App\Filters\BooleanSearch;
use App\Models\CandidateProfiles\ProfileEntry;
use App\Models\Geography\Country;
use App\Models\JobCategories\JobType;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Skills\Skill;
use App\Rules\CandidateProfiles\ProfileSchema;
use App\Services\JobCategories\ReferenceCatalog;
use App\Support\CandidateProfiles\ProfileEvidence;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

final class ProfileEntries
{
    /** @return LengthAwarePaginator<int, ProfileEntry> */
    public function paginate(int $userId, ?string $type, int $page, ?string $search = null): LengthAwarePaginator
    {
        $entries = ProfileEntry::query()->where('user_id', $userId)
            ->when($type, fn ($query, $type) => $query->where('type', $type))
            ->when($search !== null && $search !== '', fn (Builder $query) => $query
                ->where(function (Builder $text) use ($search): void {
                    BooleanSearch::whereContains($text, 'data->name', $search);
                    $text->orWhere(fn (Builder $title) => BooleanSearch::whereContains(
                        $title->whereNull('data->name'), 'data->title', $search,
                    ));
                }))
            ->inTimelineOrder()->paginate(25, page: $page);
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

    /** @param Collection<int, ProfileEntry> $entries */
    private function loadDetails(Collection $entries): void
    {
        $this->loadSkills($entries);
        $this->loadEvidence($entries);
        $this->loadCatalogLabels($entries);
        self::loadWorkLabels($entries);
        self::loadCertificateLabels($entries);
        $work = $entries->where('type', 'work');
        $ids = $work->map(fn (ProfileEntry $entry) => $entry->data['job_type_id'] ?? null)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return;
        }

        $labels = JobType::query()->whereKey($ids->all())->select(['id', 'name'])
            ->withAggregate('referenceEntry as labels', 'labels')->get()
            ->mapWithKeys(fn (JobType $entry) => [$entry->id => ReferenceCatalog::label($entry, app()->getLocale(), config('app.fallback_locale'))]);
        foreach ($work as $entry) {
            $entry->setAttribute('employment_type_label', $labels->get($entry->data['job_type_id'] ?? 0));
        }
    }

    /** @param Collection<int, ProfileEntry> $entries */
    public static function loadCertificateLabels(Collection $entries): void
    {
        $certificates = $entries->where('type', 'certificate');
        $ids = $certificates->pluck('data.certification_id')->filter()->unique()->values()->all();
        if (! $ids) {
            return;
        }
        $labels = ReferenceEntry::query()->where('kind', 'certifications')->where('active', true)
            ->whereKey($ids)->get(['id', 'name', 'labels'])->keyBy('id');
        foreach ($certificates as $certificate) {
            $entry = $labels->get($certificate->data['certification_id'] ?? null);
            if ($entry !== null) {
                $certificate->setAttribute('catalog_labels', [
                    'certification_id' => ReferenceCatalog::label($entry, app()->getLocale(), config('app.fallback_locale'), 'certifications'),
                ]);
            }
        }
    }

    /** @param Collection<int, ProfileEntry> $entries */
    public static function loadWorkLabels(Collection $entries): void
    {
        $work = $entries->where('type', 'work');
        $codes = [];
        foreach ($work as $entry) {
            foreach (ProfileSchema::OCCUPATION as $field => [$kind]) {
                $code = $entry->data[$field] ?? null;
                if (is_string($code) && $code !== '') {
                    $codes[$kind][$code] = $code;
                }
            }
        }
        if ($codes === []) {
            return;
        }

        $specializations = $work->pluck('data.specialization_id')->filter()->unique()->values()->all();
        $records = ReferenceEntry::query()->where('active', true)->withoutInactiveAncestors()
            ->when($specializations, static fn (Builder $roles) => $roles->with('broaderLinks:occupation_id,reference_id'))
            ->where(static function (Builder $catalog) use ($codes, $specializations): void {
                if ($specializations) {
                    $catalog->whereKey($specializations);
                }
                foreach ($codes as $kind => $values) {
                    $catalog->orWhere(static fn (Builder $matches) => $matches
                        ->where('kind', $kind)->whereIn('code', array_values($values)));
                }
            })->get(['id', 'parent_id', 'kind', 'code', 'name', 'labels', 'active'])->keyBy('id');
        $labels = $records->keyBy(static fn (ReferenceEntry $entry) => $entry->kind.':'.$entry->code);
        foreach ($work as $entry) {
            $resolved = [];
            foreach (ProfileSchema::OCCUPATION as $field => [$kind]) {
                $code = $entry->data[$field] ?? null;
                if (is_string($code) && ($choice = $labels->get($kind.':'.$code))) {
                    $resolved[$field] = ReferenceCatalog::label($choice, app()->getLocale(), config('app.fallback_locale'));
                }
            }
            $role = $records->get($entry->data['specialization_id'] ?? null);
            if ($role?->specializes($labels->get('professions:'.($entry->data['profession_code'] ?? '')))) {
                $resolved['specialization_id'] = ReferenceCatalog::label($role, app()->getLocale(), config('app.fallback_locale'));
            }
            if ($resolved !== []) {
                $entry->setAttribute('catalog_labels', $resolved);
            }
        }
    }

    /** @param Collection<int, ProfileEntry> $entries */
    private function loadSkills(Collection $entries): void
    {
        $idsFor = fn (ProfileEntry $entry) => $entry->type === 'skill' ? (array) ($entry->data['skill_id'] ?? []) : ($entry->data['skill_ids'] ?? []);
        $ids = $entries->flatMap($idsFor)->map(fn ($id) => (int) $id)->unique();
        $skills = $ids->isEmpty() ? collect() : Skill::query()->whereKey($ids->all())
            ->select(['id', 'name'])->withAggregate('referenceEntry as labels', 'labels')->get()
            ->mapWithKeys(fn (Skill $skill) => [$skill->id => [
                'id' => $skill->id, 'name' => ReferenceCatalog::label($skill, app()->getLocale(), config('app.fallback_locale')),
            ]]);

        foreach ($entries as $entry) {
            $entry->setRelation('skillOptions', collect($idsFor($entry))->map(fn ($id) => $skills->get($id))->filter()
                ->values());
        }
    }

    /** @param Collection<int, ProfileEntry> $entries */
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
            $catalog = $kind === 'countries'
                ? Country::query()->where(static function (Builder $countries) use ($codes): void {
                    foreach ($codes as $code) {
                        BooleanSearch::whereCaseInsensitiveEquals($countries, 'code', $code, 'or');
                    }
                })
                : ReferenceEntry::query()->where('kind', $kind)->whereIn('code', $codes);
            $labels = $catalog->get(['code', 'name', 'labels'])
                ->mapWithKeys(fn (Country|ReferenceEntry $row) => [mb_strtolower($row->code) => ReferenceCatalog::label(
                    $row, app()->getLocale(), config('app.fallback_locale'), $kind,
                )]);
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

    /** @param Collection<int, ProfileEntry> $entries */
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
            ->select(['id', 'type', 'data->name as evidence_name', 'data->title as evidence_title'])
            ->get()->keyBy('id');
        foreach ($owners as $entry) {
            $evidence = [];
            foreach ($links[$entry->id] as [$id, $type]) {
                $target = $targets->get($id);
                $title = $target?->getAttribute('evidence_name') ?? $target?->getAttribute('evidence_title');
                if ($target?->type === $type && is_string($title)) {
                    $evidence[] = ['id' => $id, 'type' => $type, 'title' => $title];
                }
            }
            $entry->setAttribute('evidence_options', $evidence);
        }
    }
}
