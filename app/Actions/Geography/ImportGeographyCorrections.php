<?php

namespace App\Actions\Geography;

use App\Models\CandidateProfiles\Profile;
use App\Models\CandidateProfiles\ProfileEntry;
use App\Models\Companies\CompanyProfile;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobFormDraft;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

final class ImportGeographyCorrections
{
    public static function city(int $city, ?int $region): void
    {
        self::cities([$city => $region]);
    }

    /** @param array<int, int|null> $corrections */
    public static function cities(array $corrections): void
    {
        if ($corrections === []) {
            return;
        }

        // Old forms stored geography IDs inside JSON. Keep the saved parent in step with the city.
        foreach ([
            [new JobFormDetails, 'data->location->'],
            [new JobFormDraft, 'data->location->'],
            [new Profile, 'data->'],
            [new ProfileEntry, 'data->'],
        ] as [$model, $prefix]) {
            self::updateParents($model, $prefix.'city_id', $prefix.'region_id', $corrections);
        }

        $company = new CompanyProfile;
        if (Schema::hasColumns($company->getTable(), ['city_id', 'region_id'])) {
            self::updateParents($company, 'city_id', 'region_id', $corrections);
        }

        self::updatePreferredRegions(array_filter($corrections, static fn (?int $region): bool => $region !== null));
    }

    /** @param array<int, int|null> $corrections */
    private static function updateParents(Model $model, string $cityField, string $regionField, array $corrections): void
    {
        $model->newQuery()->whereNotNull($cityField)->select([$model->getKeyName(), $cityField.' as stored_city'])
            ->chunkById(250, static function (Collection $rows) use ($model, $regionField, $corrections): void {
                $groups = $rows->filter(static fn (Model $row): bool => array_key_exists((int) $row->getAttribute('stored_city'), $corrections))
                    ->groupBy(static fn (Model $row): int => $corrections[(int) $row->getAttribute('stored_city')] ?? 0);

                $model::withoutTimestamps(static function () use ($model, $groups, $regionField): void {
                    foreach ($groups as $region => $records) {
                        $model->newQuery()->whereKey($records->modelKeys())->update([$regionField => $region === 0 ? null : $region]);
                    }
                });
            });
    }

    /** @param array<int, int> $corrections */
    private static function updatePreferredRegions(array $corrections): void
    {
        if ($corrections === []) {
            return;
        }

        Profile::query()->whereJsonLength('data->job_preferences->preferred_regions', '>', 0)
            ->whereNotNull('data->job_preferences->preferred_cities')->select(['id', 'user_id', 'data'])
            ->chunkById(250, static function (Collection $rows) use ($corrections): void {
                $updates = [];
                foreach ($rows as $profile) {
                    $data = $profile->data;
                    $preferences = $data['job_preferences'];
                    $regions = $preferences['preferred_regions'];
                    $added = array_intersect_key($corrections, array_fill_keys(array_map('intval', (array) $preferences['preferred_cities']), true));
                    $added = array_diff(array_unique($added), array_map('intval', $regions));
                    if ($added !== []) {
                        $data['job_preferences']['preferred_regions'] = [...$regions, ...array_values($added)];
                        $profile->data = $data;
                        $updates[] = $profile->getAttributes();
                    }
                }

                Profile::withoutTimestamps(static fn () => Profile::query()->upsert($updates, ['id'], ['data']));
            });
    }
}
