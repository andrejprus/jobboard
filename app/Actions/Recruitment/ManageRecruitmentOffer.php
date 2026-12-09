<?php

namespace App\Actions\Recruitment;

use App\Models\Application;
use App\Models\Recruitment\RecruitmentOffer;
use App\Models\User;
use App\Support\Companies\CompanyAccess;
use App\Support\Recruitment\ApplicationQuery;
use App\Support\Recruitment\RecruitmentActivity;
use App\Support\Recruitment\RecruitmentScope;
use App\Support\Recruitment\RecruitmentStage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class ManageRecruitmentOffer
{
    public const TRANSITIONS = [
        'submit' => ['draft', 'pending'],
        'approve' => ['pending', 'approved'],
        'return' => ['pending', 'draft'],
        'send' => ['approved', 'sent'],
    ];

    public static function offers(Application $application, int $company): Builder
    {
        return RecruitmentOffer::query()->where('application_id', $application->id)->where('company_id', $company);
    }

    public static function assertOpen(Application $application): void
    {
        abort_unless(self::isOpen($application), 409, __('recruitment_offers.application_closed'));
    }

    public static function isOpen(Application $application): bool
    {
        return $application->withdrawn_at === null
            && ! in_array($application->public_status ?? $application->status, ['hired', 'rejected', 'closed', 'offer_accepted'], true);
    }

    public static function assertManualStageAllowed(Application $application, int $company, string $status): void
    {
        $latest = self::offers($application, $company)->orderByDesc('version')->first(['status', 'expires_on']);
        if ($latest === null) {
            return;
        }

        $allowed = match ($latest->displayStatus()) {
            'sent' => $status === 'offer',
            'accepted' => $status !== 'offer',
            default => ! in_array($status, ['offer', 'offer_accepted', 'hired'], true),
        };
        abort_unless($allowed, 409, __('recruitment_offers.stage_conflict'));
    }

    public function withdrawWithApplication(Application $application): void
    {
        $offer = RecruitmentOffer::query()->where('application_id', $application->id)
            ->where('status', 'sent')->first();
        if ($offer && ! $offer->expired()) {
            $this->changeState($offer, 'withdrawn', $application->user_id);
        }
    }

    public function create(RecruitmentScope $scope, int $id, array $fields): RecruitmentOffer
    {
        try {
            return DB::transaction(function () use ($scope, $id, $fields): RecruitmentOffer {
                $application = $this->employerApplication($scope, $id);
                self::assertOpen($application);
                $offers = self::offers($application, $scope->company->id);
                $current = (clone $offers)->whereIn('status', RecruitmentOffer::ACTIVE)->first();
                if ($current) {
                    abort_unless($current->status === 'sent' && $current->expired(), 409, __('recruitment_offers.active_offer'));
                    $this->changeState($current, 'expired', $scope->actor->id);
                    $this->closePublicOffer($current, $application, $scope->actor->id);
                }

                $offer = new RecruitmentOffer($fields);
                $offer->forceFill([
                    'application_id' => $application->id,
                    'company_id' => $scope->company->id,
                    'version' => ((int) $offers->max('version')) + 1,
                    'revision' => 1,
                    'status' => 'draft',
                ])->save();
                $this->audit($offer, $scope->actor->id, 'draft_created');

                return $offer;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            abort(409, __('recruitment_offers.active_offer'));
        }
    }

    public function update(RecruitmentScope $scope, int $id, int $offerId, array $fields, int $revision): RecruitmentOffer
    {
        return DB::transaction(function () use ($scope, $id, $offerId, $fields, $revision): RecruitmentOffer {
            $application = $this->employerApplication($scope, $id);
            $offer = self::offers($application, $scope->company->id)->findOrFail($offerId);
            self::assertOpen($application);
            $this->assertRevision($offer, $revision);
            abort_unless($offer->status === 'draft', 409, __('recruitment_offers.invalid_state'));
            $offer->fill($fields)->forceFill(['revision' => $revision + 1])->save();
            $this->audit($offer, $scope->actor->id, 'draft_updated');

            return $offer;
        }, attempts: 3);
    }

    public function transition(RecruitmentScope $scope, int $id, int $offerId, string $action, int $revision): RecruitmentOffer
    {
        $ability = in_array($action, ['approve', 'return'], true) ? CompanyAccess::OFFERS_APPROVE : CompanyAccess::OFFERS_MANAGE;

        return DB::transaction(function () use ($scope, $id, $offerId, $action, $revision, $ability): RecruitmentOffer {
            $application = $this->employerApplication($scope, $id, $ability);
            $offer = self::offers($application, $scope->company->id)->findOrFail($offerId);
            $this->assertRevision($offer, $revision);
            if ($action === 'withdraw') {
                abort_unless(in_array($offer->displayStatus(), ['draft', 'pending', 'approved', 'sent'], true), 409, __('recruitment_offers.invalid_state'));
                $this->changeState($offer, 'withdrawn', $scope->actor->id);
                if ($offer->sent_at) {
                    $this->closePublicOffer($offer, $application, $scope->actor->id);
                    $this->notify($application, 'withdrawn');
                }

                return $offer;
            }

            self::assertOpen($application);
            [$from, $to] = self::TRANSITIONS[$action];
            abort_unless($offer->status === $from, 409, __('recruitment_offers.invalid_state'));
            if ($action === 'send') {
                abort_if($offer->expired(), 409, __('recruitment_offers.expired'));
                $offer->sent_at = now();
            }
            $this->changeState($offer, $to, $scope->actor->id);
            if ($action === 'send') {
                $this->publicStatus($offer, $application, $scope->actor->id, 'offer');
                $this->notify($application, 'sent');
            }

            return $offer;
        }, attempts: 3);
    }

    public function respond(User $candidate, int $id, int $offerId, string $response): RecruitmentOffer
    {
        return DB::transaction(function () use ($candidate, $id, $offerId, $response): RecruitmentOffer {
            $application = self::candidateApplication($candidate, $id, lock: true);
            $offer = self::offers($application, $application->company_id)->whereNotNull('sent_at')->findOrFail($offerId);
            $state = $response === 'accept' ? 'accepted' : 'declined';
            if ($offer->status === $state) {
                return $offer;
            }
            self::assertOpen($application);
            abort_if($offer->expired(), 409, __('recruitment_offers.expired'));
            abort_unless($offer->status === 'sent' && ($application->public_status ?? $application->status) === 'offer', 409, __('recruitment_offers.invalid_state'));

            $offer->responded_at = now();
            $this->changeState($offer, $state, $candidate->id);
            if ($state === 'accepted') {
                $this->publicStatus($offer, $application, $candidate->id, 'offer_accepted');
            } else {
                $this->closePublicOffer($offer, $application, $candidate->id);
            }

            return $offer;
        }, attempts: 3);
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

    private function employerApplication(RecruitmentScope $scope, int $id, string $ability = CompanyAccess::OFFERS_MANAGE): Application
    {
        return ApplicationQuery::withCases($scope, $ability)->lockForUpdate()->findOrFail($id);
    }

    private function assertRevision(RecruitmentOffer $offer, int $revision): void
    {
        abort_unless($offer->revision === $revision, 409, __('recruitment_offers.stale'));
    }

    private function changeState(RecruitmentOffer $offer, string $status, int $actor): void
    {
        $offer->forceFill(['status' => $status, 'revision' => $offer->revision + 1])->save();
        $this->audit($offer, $actor, $status);
    }

    private function audit(RecruitmentOffer $offer, int $actor, string $event): void
    {
        RecruitmentActivity::record($offer->company_id, $actor, 'offer.'.$event, 'offer', $offer->id, [
            'application_id' => $offer->application_id, 'version' => $offer->version, 'revision' => $offer->revision,
        ]);
    }

    private function closePublicOffer(RecruitmentOffer $offer, Application $application, int $actor): void
    {
        if (self::isOpen($application) && ($application->public_status ?? $application->status) === 'offer') {
            $this->publicStatus($offer, $application, $actor, 'reviewed');
        }
    }

    private function publicStatus(RecruitmentOffer $offer, Application $application, int $actor, string $status): void
    {
        $stages = RecruitmentStage::forCompany($offer->company_id);
        $previous = RecruitmentStage::currentKey($application, $stages);
        $stage = $stages->firstWhere('public_status', $status)['key'] ?? $previous;
        TransitionApplicationStage::record($application, $offer->company_id, $actor, $previous, $stage, $status);
    }

    private function notify(Application $application, string $event): void
    {
        $locale = User::query()->whereKey($application->user_id)->value('preferred_locale');
        DB::table('cabinet_notifications')->insert([
            'user_id' => $application->user_id,
            'title' => __("recruitment_offers.notifications.$event.title", locale: $locale),
            'message' => __("recruitment_offers.notifications.$event.message", locale: $locale),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
