<?php

namespace App\Queries\JobOffers;

use App\Enums\Applications\ApplicationStatus;
use App\Enums\JobOffers\OfferStatus;
use App\Models\Applications\Application;
use App\Models\JobOffers\RecruitmentOffer;
use App\Models\Users\User;
use App\Queries\Applications\ApplicationQuery;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\JobOffers\OfferLifecycle;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

final class RecruitmentOffers
{
    public function candidateSummaries(User $candidate): Builder
    {
        return RecruitmentOffer::query()
            ->join('applications', 'applications.id', '=', 'recruitment_offers.application_id')
            ->join('job_listings', 'job_listings.id', '=', 'applications.job_id')
            ->join('companies', 'companies.id', '=', 'job_listings.company_id')
            ->where('applications.user_id', $candidate->id)
            ->whereColumn('recruitment_offers.company_id', 'job_listings.company_id')
            ->whereNotNull('recruitment_offers.sent_at')
            ->whereIn('recruitment_offers.status', OfferStatus::CANDIDATE_VISIBLE)
            ->select([
                'recruitment_offers.id', 'recruitment_offers.application_id', 'recruitment_offers.title',
                'recruitment_offers.status', 'recruitment_offers.expires_on', 'recruitment_offers.sent_at',
                'job_listings.title as job', 'companies.name as company',
            ])->orderByDesc('recruitment_offers.sent_at')->orderByDesc('recruitment_offers.id');
    }

    public function candidateInbox(User $candidate, ?int $offerId, int $page): LengthAwarePaginator
    {
        return $this->candidateSummaries($candidate)
            ->when($offerId !== null, fn (Builder $offers) => $offers->whereKey($offerId))
            ->paginate(20, page: $page)->appends($offerId === null ? [] : ['offer_id' => $offerId]);
    }

    public function candidatePage(User $candidate, int $application, int $page, ?int $offerId = null): array
    {
        $record = self::candidateApplication($candidate, $application);

        return [
            'page' => self::forApplication($record, $record->company_id)->whereNotNull('sent_at')
                ->when($offerId !== null, fn (Builder $offers) => $offers->whereKey($offerId))->orderByDesc('version')
                ->paginate(10, page: $page)->appends($offerId === null ? [] : ['offer_id' => $offerId])
                ->through(self::prepareForDisplay(...)),
            'meta' => ['can_respond' => OfferLifecycle::isOpen($record)
                && $record->recruitmentStatus() === ApplicationStatus::Offer],
        ];
    }

    public function employerPage(RecruitmentScope $scope, int $application, int $page): array
    {
        $record = ApplicationQuery::withCases($scope, CompanyAccess::OFFERS_VIEW)->findOrFail($application);
        $offers = self::forApplication($record, $scope->company->id);
        $open = OfferLifecycle::isOpen($record);
        $canManage = $scope->can(CompanyAccess::OFFERS_MANAGE);

        return [
            'page' => (clone $offers)->orderByDesc('version')->paginate(10, page: $page)->through(self::prepareForDisplay(...)),
            'meta' => [
                'can_manage' => $canManage,
                'can_approve' => $scope->can(CompanyAccess::OFFERS_APPROVE),
                'application_open' => $open,
                'can_create' => $open && $canManage && ! $offers->whereIn('status', OfferStatus::CURRENT)
                    ->where(fn ($query) => $query->where('status', '!=', OfferStatus::Sent)->orWhere('expires_on', '>=', now()->toDateString()))
                    ->exists(),
            ],
        ];
    }

    public function companyPage(RecruitmentScope $scope, int $page): LengthAwarePaginator
    {
        return RecruitmentOffer::query()->where('company_id', $scope->company->id)
            ->whereIn('application_id', $scope->applications(CompanyAccess::OFFERS_VIEW)->select('applications.id'))
            ->with(['application:id,job_id,user_id', 'application.job:id,title', 'application.user:id,name'])
            ->latest('updated_at')->orderByDesc('id')->paginate(25, page: $page)->through(self::prepareForDisplay(...));
    }

    public static function forApplication(Application $application, int $company): Builder
    {
        return RecruitmentOffer::query()->where('application_id', $application->id)->where('company_id', $company);
    }

    /**
     * @param  list<int>  $applicationIds
     * @return array<int, OfferStatus>
     */
    public function latestStatuses(int $company, array $applicationIds): array
    {
        if ($applicationIds === []) {
            return [];
        }

        $offers = RecruitmentOffer::query()->where('company_id', $company)
            ->whereIntegerInRaw('recruitment_offers.application_id', $applicationIds);
        $versions = (clone $offers)->select('application_id')->selectRaw('MAX(version) AS version')->groupBy('application_id');

        return $offers->joinSub($versions, 'latest', fn ($join) => $join
            ->on('latest.application_id', '=', 'recruitment_offers.application_id')
            ->on('latest.version', '=', 'recruitment_offers.version'))
            ->get(['recruitment_offers.application_id', 'status', 'expires_on'])
            ->mapWithKeys(fn (RecruitmentOffer $offer) => [$offer->application_id => $offer->displayStatus()])->all();
    }

    public static function prepareForDisplay(RecruitmentOffer $offer): RecruitmentOffer
    {
        return $offer->setAttribute('display_status', $offer->displayStatus());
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
