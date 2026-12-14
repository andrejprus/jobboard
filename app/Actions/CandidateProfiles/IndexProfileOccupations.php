<?php

namespace App\Actions\CandidateProfiles;

use App\Models\CandidateProfiles\OccupationSelection;
use App\Models\CandidateProfiles\Profile;
use App\Models\JobCategories\ReferenceEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class IndexProfileOccupations
{
    /** Direct selections only. Parent paths are resolved through the current catalog at read time. */
    private static function selections(array $data): array
    {
        $preferences = (array) ($data['job_preferences'] ?? []);
        $codes = [
            'categories' => [$data['category_key'] ?? null],
            'subcategories' => [$data['subcategory_code'] ?? null, ...(array) ($preferences['desired_subcategory_codes'] ?? [])],
            'professions' => [$data['profession_code'] ?? null, ...(array) ($data['additional_profession_codes'] ?? []), ...(array) ($preferences['desired_profession_codes'] ?? [])],
        ];

        $codes = array_map(static fn (array $values): array => array_values(array_unique(array_filter($values, is_string(...)))), $codes);
        $categories = $preferences['desired_categories'] ?? $data['preferences']['category_ids'] ?? [];
        $codes['category_ids'] = array_values(array_unique(array_map(intval(...), array_filter((array) $categories,
            static fn ($value) => (is_int($value) || is_string($value)) && ctype_digit((string) $value) && (int) $value > 0))));

        if (isset($data['specialization_id'], $data['profession_code'])) {
            $codes['specialization'] = [(int) $data['specialization_id']];
            $codes['primary'] = [$data['profession_code']];
        }

        return array_filter($codes);
    }

    public function execute(Profile $profile, bool $force = false): void
    {
        $codes = self::selections($profile->data ?? []);
        if (! $force && $codes === self::selections($profile->getOriginal('data') ?? [])) {
            return;
        }

        $this->refresh(collect([$profile]));
        $profile->unsetRelation('occupationReferences')->unsetRelation('visibleOccupations')->unsetRelation('visibleSpecializations');
    }

    /** @param Builder<Profile>|null $scope */
    public function rebuild(?Builder $scope = null): void
    {
        ($scope ?? Profile::query())->select(['id', 'data'])->chunkById(100, function (Collection $profiles): void {
            DB::transaction(fn () => $this->refresh($profiles));
        });
    }

    /** @param Collection<int, Profile> $profiles */
    public function refresh(Collection $profiles): void
    {
        $selections = $profiles->mapWithKeys(static fn (Profile $profile) => [$profile->id => self::selections($profile->data ?? [])]);
        $requested = array_merge_recursive(...$selections->values()->all());
        $lookup = $this->lookup($requested);
        $current = OccupationSelection::query()->whereIn('profile_id', $profiles->pluck('id'))->get()->groupBy('profile_id');
        $changed = $remove = [];

        foreach ($profiles as $profile) {
            $values = $selections[$profile->id];
            $profileId = $profile->id;
            $existing = $current->get($profileId, collect())->keyBy('reference_id');
            $rows = [];
            foreach ($values as $kind => $codes) {
                if ($kind === 'primary' || $kind === 'specialization') {
                    continue;
                }
                foreach ($codes as $code) {
                    if ($id = $lookup[$kind][$code] ?? null) {
                        $rows[$id] = ['independent' => true, 'specialization_parent_id' => null];
                    }
                }
            }

            $parent = $lookup['professions'][$values['primary'][0] ?? ''] ?? null;
            $role = $values['specialization'][0] ?? null;
            if ($parent && $role && isset($lookup['specialization'][$role])) {
                $rows[$role] = ['independent' => isset($rows[$role]), 'specialization_parent_id' => $parent];
            }
            $obsolete = $existing->keys()->diff(array_keys($rows))->values()->all();
            if ($obsolete !== []) {
                $remove[$profileId] = $obsolete;
            }

            foreach ($rows as $id => $flags) {
                $previous = $existing->get($id);
                if ($previous && (bool) ($previous->independent ?? true) === $flags['independent']
                    && $previous->specialization_parent_id === $flags['specialization_parent_id']) {
                    continue;
                }
                $changed[] = ['profile_id' => $profileId, 'reference_id' => $id] + $flags;
            }
        }

        if ($remove) {
            OccupationSelection::query()->where(static function (Builder $obsolete) use ($remove): void {
                foreach ($remove as $profileId => $ids) {
                    $obsolete->orWhere(static fn (Builder $row) => $row->where('profile_id', $profileId)->whereIn('reference_id', $ids));
                }
            })->delete();
        }
        if ($changed) {
            // The original index migration can call rebuild before the later path columns exist.
            $paths = Schema::hasColumn((new OccupationSelection)->getTable(), 'specialization_parent_id');
            foreach (array_chunk($changed, 200) as $rows) {
                if (! $paths) {
                    OccupationSelection::query()->insert(array_map(static fn (array $row) => array_slice($row, 0, 2), $rows));

                    continue;
                }
                OccupationSelection::query()->upsert($rows, ['profile_id', 'reference_id'], ['specialization_parent_id', 'independent']);
            }
        }
    }

    private function lookup(array $requested): array
    {
        $lookup = [];
        unset($requested['primary']);
        foreach ($requested as $key => $values) {
            $field = match ($key) {
                'category_ids' => 'native_id',
                'specialization' => 'id',
                default => 'code',
            };
            $kinds = match ($key) {
                'category_ids' => ['categories'],
                'specialization' => ['positions', 'professions'],
                default => [$key],
            };
            foreach (array_chunk(array_unique($values), 400) as $batch) {
                $lookup[$key] = ($lookup[$key] ?? []) + ReferenceEntry::query()
                    ->whereIn('kind', $kinds)->whereIn($field, $batch)->pluck('id', $field)->all();
            }
        }

        return $lookup;
    }
}
