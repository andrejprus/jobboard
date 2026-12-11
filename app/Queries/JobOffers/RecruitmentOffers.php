<?php

namespace App\Queries\JobOffers;

use App\Enums\Applications\ApplicationStatus;
use App\Enums\JobOffers\OfferStatus;
use App\Models\Applications\Application;
use App\Models\JobOffers\RecruitmentOffer;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Queries\Applications\ApplicationQuery;
use App\Queries\Avatars\VisibleAvatar;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\JobOffers\OfferLifecycle;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Pagination\LengthAwarePaginator;

final class RecruitmentOffers
{
    /** @return Builder<RecruitmentOffer> */
    public function candidateSummaries(User $candidate): Builder
    {
        $offer = new RecruitmentOffer;
        $application = new Application;
        $job = JobListing::query()->whereIn('id', Application::query()
            ->whereColumn($application->getQualifiedKeyName(), $offer->qualifyColumn('application_id'))->select('job_id'));

        return RecruitmentOffer::query()->has('company')
            ->whereHas('application', fn (Builder $applications) => $applications->where('user_id', $candidate->id)
                ->whereHas('job', fn (Builder $jobs) => $jobs->whereColumn('company_id', $offer->qualifyColumn('company_id'))))
            ->whereNotNull('sent_at')->whereIn('status', OfferStatus::CANDIDATE_VISIBLE)
            ->select(['id', 'application_id', 'title', 'status', 'expires_on', 'sent_at'])
            ->addSelect(['job' => $job->select('title')->limit(1)])
            ->withAggregate('company as company', 'name')->orderByDesc('sent_at')->orderByDesc('id');
    }

    /** @return LengthAwarePaginator<int, RecruitmentOffer> */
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
            'page' => self::forApplication($record, $record->getAttribute('company_id'))->whereNotNull('sent_at')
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

    /** @return LengthAwarePaginator<int, RecruitmentOffer> */
    public function companyPage(RecruitmentScope $scope, int $page): LengthAwarePaginator
    {
        $visible = VisibleAvatar::candidates($scope->actor, $scope->company)->select((new User)->getQualifiedKeyName());

        return RecruitmentOffer::query()->where('company_id', $scope->company->id)
            ->whereIn('application_id', $scope->applications(CompanyAccess::OFFERS_VIEW)->select((new Application)->getQualifiedKeyName()))
            ->withExists(['application as avatar_visible' => static fn (Builder $applications) => $applications->whereIn('user_id', $visible)])
            ->with(['application:id,job_id,user_id', 'application.job:id,title', 'application.user:id,name'])
            ->latest('updated_at')->orderByDesc('id')->paginate(25, page: $page)->through(self::prepareForDisplay(...));
    }

    /** @return Builder<RecruitmentOffer> */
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

        return Application::query()->whereKey($applicationIds)->whereRelation('job', 'company_id', $company)
            ->with(['latestRecruitmentOffer' => static fn (HasOne $offers) => $offers
                ->select($offers->getRelated()->qualifyColumns(['id', 'application_id', 'status', 'expires_on']))])
            ->get(['id'])
            ->mapWithKeys(static function (Application $application): array {
                $offer = $application->latestRecruitmentOffer;

                return $offer === null ? [] : [$application->id => $offer->displayStatus()];
            })->all();
    }

    public static function prepareForDisplay(RecruitmentOffer $offer): RecruitmentOffer
    {
        return $offer->setAttribute('display_status', $offer->displayStatus());
    }

    public static function candidateApplication(User $candidate, int $id, bool $lock = false): Application
    {
        return Application::query()->whereBelongsTo($candidate, 'user')
            ->has('job')->withAggregate('job as company_id', 'company_id')
            ->withAggregate('recruitmentCase as stage_key', 'stage_key')
            ->withAggregate('recruitmentCase as public_status', 'public_status')
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->findOrFail($id);
    }
}
