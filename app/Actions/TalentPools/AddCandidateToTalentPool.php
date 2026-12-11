<?php

namespace App\Actions\TalentPools;

use App\Data\TalentPools\TalentPoolEntry;
use App\Models\TalentPools\RecruitmentTalentEntry;
use App\Queries\TalentPools\TalentPoolQuery;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Recruitment\RecruitmentScope;
use App\Services\Settings\CandidateVisibility;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class AddCandidateToTalentPool
{
    public function __construct(private TalentPoolQuery $query) {}

    public function handle(RecruitmentScope $scope, int $list, int $application, TalentPoolEntry $entry): ?RecruitmentTalentEntry
    {
        return DB::transaction(function () use ($scope, $list, $application, $entry) {
            $this->query->companyLists($scope->company)->where('id', $list)->lockForUpdate()->firstOrFail(['id']);
            $record = $scope->applications(CompanyAccess::TALENT_MANAGE)->whereNull('withdrawn_at')->with('user')->lockForUpdate()->findOrFail($application);
            if (! CandidateVisibility::allows($record->user, $scope->company)) {
                throw ValidationException::withMessages(['application' => __('recruitment_validation.talent.candidate_visibility')]);
            }

            $key = ['list_id' => $list, 'application_id' => $record->id];
            $values = $entry->attributes();
            $existing = RecruitmentTalentEntry::query()->where($key)->first(array_keys($values));
            $desired = [...$values, 'tags' => $entry->tags];
            $previous = $existing === null ? null : [
                ...$existing->getRawOriginal(),
                'tags' => $existing->tags ?? [],
            ];
            if ($previous !== $desired) {
                RecruitmentTalentEntry::query()->upsert([[
                    ...$key, ...$values, 'processing_basis' => 'submitted_application',
                    'created_at' => now(), 'updated_at' => now(),
                ]], ['list_id', 'application_id'], [...array_keys($values), 'updated_at']);
            }

            return $this->query->entries($scope, $list)->where('application_id', $application)->first();
        }, attempts: 3);
    }
}
