<?php

namespace App\Actions\Jobs;

use App\Enums\Jobs\PartnerFeed;
use App\Models\Jobs\PartnerVacancy;
use App\Services\Jobs\PartnerLocation;
use App\Services\Jobs\PartnerOccupation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final readonly class LinkPartnerVacancies
{
    private const LINKS = ['country_id', 'region_id', 'city_id', 'category_id', 'subcategory_id', 'profession_id'];

    public function __construct(private PartnerLocation $locations, private PartnerOccupation $occupations) {}

    /** @return array{country_id:?int,region_id:?int,city_id:?int,category_id:?int,subcategory_id:?int,profession_id:?int} */
    public function resolve(PartnerFeed $feed, ?string $location, ?string $category, string $title): array
    {
        return $this->locations->resolve($feed, $location) + $this->occupations->resolve($feed, $category, $title);
    }

    /** @return array<string,array<string,int>> */
    public function handle(?PartnerFeed $feed = null, bool $dryRun = false): array
    {
        $report = [];
        foreach ($feed ? [$feed] : PartnerFeed::cases() as $source) {
            $report[$source->value] = Cache::lock('partner:import:'.$source->value, 900)
                ->block(1, fn () => $this->link($source, $dryRun));
        }

        return $report;
    }

    /** @return array<string,int> */
    private function link(PartnerFeed $feed, bool $dryRun): array
    {
        $stats = ['read' => 0, 'changed' => 0] + array_fill_keys(self::LINKS, 0);
        $after = 0;
        do {
            $after = DB::transaction(function () use ($feed, $dryRun, $after, &$stats): ?int {
                $query = PartnerVacancy::query()->where('feed', $feed->value)->where('id', '>', $after)
                    ->orderBy('id')->limit(500);
                $rows = ($dryRun ? $query : $query->lockForUpdate())->get();
                $updates = [];
                foreach ($rows as $row) {
                    $links = $this->resolve($feed, $row->location, $row->category, $row->title);
                    $stats['read']++;
                    foreach ($links as $key => $id) {
                        $stats[$key] += (int) ($id !== null);
                    }
                    $row->forceFill($links);
                    if ($row->isDirty(self::LINKS)) {
                        $stats['changed']++;
                        $updates[] = $row->getAttributes();
                    }
                }
                if (! $dryRun && $updates) {
                    // Locked rows supply the required insert columns. On conflict only the six references may change.
                    PartnerVacancy::withoutTimestamps(static fn () => PartnerVacancy::query()->upsert($updates, ['id'], self::LINKS));
                    PartnerVacancy::invalidate();
                }

                return $rows->last()?->getKey();
            });
        } while ($after !== null);

        return $stats;
    }
}
