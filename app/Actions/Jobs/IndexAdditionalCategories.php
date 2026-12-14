<?php

namespace App\Actions\Jobs;

use App\Models\JobCategories\Category;
use App\Models\Jobs\JobFormDetails;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class IndexAdditionalCategories
{
    /** The form stays authoritative, including historical references that no longer resolve. */
    private static function ids(?array $data): array
    {
        return array_values(array_unique(array_map(intval(...), array_filter(
            (array) ($data['additional_category_ids'] ?? []),
            static fn ($value) => is_int($value) || (is_string($value) && ctype_digit($value)),
        ))));
    }

    public function execute(JobFormDetails $details, bool $force = false): void
    {
        $ids = self::ids($details->data);
        if (! $force && $ids === self::ids($details->getOriginal('data'))) {
            return;
        }

        $details->additionalCategories()->sync($ids ? Category::query()->whereKey($ids)->pluck('id')->all() : []);
        $details->unsetRelation('additionalCategories');
    }

    public function rebuild(): void
    {
        JobFormDetails::query()->select(['job_id', 'data'])->whereJsonLength('data->additional_category_ids', '>', 0)
            ->chunkById(100, function (Collection $details): void {
                DB::transaction(function () use ($details): void {
                    foreach ($details as $form) {
                        $this->execute($form, true);
                    }
                });
            });
    }
}
