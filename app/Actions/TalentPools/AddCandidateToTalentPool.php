<?php

namespace App\Actions\TalentPools;

use App\Data\TalentPools\TalentPoolEntry;
use App\Queries\TalentPools\TalentPoolQuery;
use App\Services\CandidateProfiles\CandidateVisibility;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

final readonly class AddCandidateToTalentPool
{
    public function __construct(private TalentPoolQuery $query) {}

    public function handle(RecruitmentScope $scope, int $list, int $application, TalentPoolEntry $entry): ?stdClass
    {
        return DB::transaction(function () use ($scope, $list, $application, $entry) {
            $this->query->companyLists($scope->company)->where('id', $list)->lockForUpdate()->firstOrFail(['id']);
            $record = $scope->applications(CompanyAccess::TALENT_MANAGE)->whereNull('withdrawn_at')->with('user')->lockForUpdate()->findOrFail($application);
            if (! CandidateVisibility::allows($record->user, $scope->company)) {
                throw ValidationException::withMessages(['application' => __('recruitment_validation.talent.candidate_visibility')]);
            }

            $key = ['list_id' => $list, 'application_id' => $record->id];
            $values = $entry->attributes();
            $existing = DB::table('recruitment_talent_entries')->where($key)->first(array_keys($values));
            $desired = [...$values, 'tags' => $entry->tags];
            $previous = $existing === null ? null : [
                ...(array) $existing,
                'tags' => json_decode($existing->tags ?? '[]', true, flags: JSON_THROW_ON_ERROR),
            ];
            if ($previous !== $desired) {
                DB::table('recruitment_talent_entries')->upsert([[
                    ...$key, ...$values, 'processing_basis' => 'submitted_application',
                    'created_at' => now(), 'updated_at' => now(),
                ]], ['list_id', 'application_id'], [...array_keys($values), 'updated_at']);
            }

            return $this->query->entries($scope, $list)->where('application_id', $application)->first();
        }, attempts: 3);
    }
}
