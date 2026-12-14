<?php

namespace App\Actions\Jobs;

use App\Enums\Jobs\PartnerFeed;
use App\Models\Jobs\PartnerVacancy;
use App\Models\Jobs\UztVacancy;
use App\Services\Jobs\ExternalVacancyProjection;

final readonly class BackfillExternalVacancyFacts
{
    public function __construct(private ExternalVacancyProjection $projection) {}

    /** Run under the source import lock after the current generation has been written. */
    public function handle(?PartnerFeed $feed): void
    {
        $model = $feed ? PartnerVacancy::class : UztVacancy::class;
        $archive = $feed ? PartnerVacancy::query()->where('feed', $feed) : UztVacancy::query();
        $archive->whereNull('facts')->where('listed', false)->chunkById(100, function ($rows) use ($model, $feed): void {
            $batch = [];
            foreach ($rows as $row) {
                $values = $row->getAttributes();
                $values['facts'] = $this->projection->encode($feed->value ?? 'LT', $values);
                $batch[] = $values;
            }
            // Preserve the timestamp of the last real source update and never relist a closed advert.
            $model::withoutTimestamps(static fn () => $model::query()->upsert($batch, ['id'], ['facts']));
        });
    }
}
