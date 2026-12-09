<?php

namespace App\Http\Resources\AtsPipeline;

use App\Http\Resources\Applications\Employer\ApplicationEmployerResource;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ApplicationDetailsResource extends JsonResource
{
    public function __construct(array $details, private readonly RecruitmentScope $scope)
    {
        parent::__construct($details);
    }

    public function toArray(Request $request): array
    {
        ['application' => $record, 'notes' => $notes, 'history' => $history] = $this->resource;
        $record->setAttribute('show_application_details', true);

        return [
            ...(new ApplicationEmployerResource($record))->resolve($request),
            'notes' => $notes,
            'history' => $history,
            'can_manage' => $this->scope->can(CompanyAccess::APPLICATIONS_MANAGE),
            'can_write_notes' => $this->scope->can(CompanyAccess::NOTES_VIEW) && $this->scope->can(CompanyAccess::APPLICATIONS_MANAGE),
            'can_score' => $this->scope->can(CompanyAccess::SCORECARDS_WRITE),
            'can_view_offers' => $this->scope->can(CompanyAccess::OFFERS_VIEW),
        ];
    }
}
