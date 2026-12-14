<?php

namespace App\Listeners\CandidateProfiles;

use App\Actions\CandidateProfiles\IndexProfileOccupations;
use App\Enums\CandidateProfiles\ProfileEntryType;
use App\Events\JobCategories\ProfessionConsolidating;
use App\Models\CandidateProfiles\Profile;
use App\Models\CandidateProfiles\ProfileEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

final readonly class ReassignProfileOccupations
{
    public function __construct(private IndexProfileOccupations $index) {}

    public function handle(ProfessionConsolidating $event): void
    {
        $old = $event->old;
        $new = $event->new;
        Profile::query()->where(static fn (Builder $links) => $links->where('data->profession_code', $old)
            ->orWhereJsonContains('data->additional_profession_codes', $old)
            ->orWhereJsonContains('data->job_preferences->desired_profession_codes', $old))
            ->chunkById(100, function (Collection $profiles) use ($old, $new, $event): void {
                $rows = $profiles->map(static function (Profile $profile) use ($old, $new, $event): array {
                    $content = $profile->data;
                    if (($content['profession_code'] ?? null) === $old) {
                        $content['profession_code'] = $new;
                    }
                    if (isset($content['additional_profession_codes'])) {
                        $all = $event->remap($content['additional_profession_codes']);
                        $content['additional_profession_codes'] = array_values(array_diff($all, [$content['profession_code'] ?? null]));
                    }
                    if (isset($content['job_preferences']['desired_profession_codes'])) {
                        $content['job_preferences']['desired_profession_codes'] = $event->remap(
                            $content['job_preferences']['desired_profession_codes']);
                    }
                    $profile->data = $content;

                    return $profile->getAttributes();
                });
                // Only stable occupation codes change. Rebuild the materialized links for this bounded set in one pass.
                Profile::query()->upsert($rows->all(), ['id'], ['data']);
                $this->index->refresh($profiles);
            });
        ProfileEntry::query()->where('type', ProfileEntryType::Work)->where('data->profession_code', $old)
            ->update(['data->profession_code' => $new]);
    }
}
