<?php

namespace App\Queries\JobOffers;

use App\Models\Applications\Application;
use App\Models\JobOffers\RecruitmentOffer;
use App\Models\Users\User;
use App\Queries\Applications\ApplicationQuery;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\JobOffers\OfferLifecycle;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Database\Eloquent\Builder;

final class RecruitmentOffers
{
    public function candidatePage(User $candidate, int $application, int $page): array
    {
        $record = self::candidateApplication($candidate, $application);

        return [
            'page' => self::forApplication($record, $record->company_id)->whereNotNull('sent_at')->orderByDesc('version')->paginate(10, page: $page),
            'meta' => ['can_respond' => OfferLifecycle::isOpen($record)
                && ($record->public_status ?? $record->status) === 'offer'],
        ];
    }

    public function employerPage(RecruitmentScope $scope, int $application, int $page): array
    {
        $record = ApplicationQuery::withCases($scope, CompanyAccess::OFFERS_VIEW)->findOrFail($application);
        $offers = self::forApplication($record, $scope->company->id);
        $open = OfferLifecycle::isOpen($record);
        $canManage = $scope->can(CompanyAccess::OFFERS_MANAGE);

        return [
            'page' => (clone $offers)->orderByDesc('version')->paginate(10, page: $page),
            'meta' => [
                'can_manage' => $canManage,
                'can_approve' => $scope->can(CompanyAccess::OFFERS_APPROVE),
                'application_open' => $open,
                'can_create' => $open && $canManage && ! $offers->whereIn('status', RecruitmentOffer::ACTIVE)
                    ->where(fn ($query) => $query->where('status', '!=', 'sent')->orWhere('expires_on', '>=', now()->toDateString()))
                    ->exists(),
            ],
        ];
    }

    public static function forApplication(Application $application, int $company): Builder
    {
        return RecruitmentOffer::query()->where('application_id', $application->id)->where('company_id', $company);
    }

    public static function candidateApplication(User $candidate, int $id, bool $lock = false): Application
    {
        return $candidate->applications()
            ->join('job_listings as offer_jobs', 'offer_jobs.id', '=', 'applications.job_id')
            ->leftJoin('recruitment_cases as cases', 'cases.application_id', '=', 'applications.id')
            ->select(['applications.*', 'offer_jobs.company_id', 'cases.stage_key', 'cases.public_status'])
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->findOrFail($id);
    }
}
