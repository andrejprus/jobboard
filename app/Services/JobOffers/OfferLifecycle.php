<?php

namespace App\Services\JobOffers;

use App\Actions\AtsPipeline\TransitionApplicationStage;
use App\Actions\Notifications\SendCabinetNotification;
use App\Data\JobOffers\OfferTerms;
use App\Data\Notifications\NotificationContext;
use App\Enums\Applications\ApplicationStatus;
use App\Enums\JobOffers\OfferStatus;
use App\Enums\Notifications\NotificationCategory;
use App\Exceptions\ApiProblem;
use App\Models\Applications\Application;
use App\Models\JobOffers\RecruitmentOffer;
use App\Models\Users\User;
use App\Queries\Applications\ApplicationQuery;
use App\Queries\JobOffers\RecruitmentOffers;
use App\Services\AtsPipeline\RecruitmentStage;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\ContentManagement\RichTextDocument;
use App\Services\Localization\ManagedLanguage;
use App\Services\Notifications\RecruitmentActivity;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class OfferLifecycle
{
    public function __construct(private SendCabinetNotification $notifications, private ManagedLanguage $languages) {}

    public static function assertOpen(Application $application): void
    {
        ApiProblem::unless(self::isOpen($application), 409, 'recruitment_offers.application_closed');
    }

    public static function isOpen(Application $application): bool
    {
        $status = $application->recruitmentStatus();

        return $application->withdrawn_at === null && ! $status->isTerminal() && $status !== ApplicationStatus::OfferAccepted;
    }

    public static function assertManualStageAllowed(Application $application, int $company, ApplicationStatus $status): void
    {
        $latest = RecruitmentOffers::forApplication($application, $company)->orderByDesc('version')->first(['status', 'expires_on']);
        ApiProblem::unless(self::allowsManualStage($latest?->displayStatus(), $status), 409, 'recruitment_offers.stage_conflict');
    }

    public static function allowsManualStage(?OfferStatus $offer, ApplicationStatus $status): bool
    {
        return match ($offer) {
            null => true,
            OfferStatus::Sent => $status === ApplicationStatus::Offer,
            OfferStatus::Accepted => $status !== ApplicationStatus::Offer,
            default => ! in_array($status, [ApplicationStatus::Offer, ApplicationStatus::OfferAccepted, ApplicationStatus::Hired], true),
        };
    }

    public function withdrawWithApplication(Application $application): void
    {
        $offer = RecruitmentOffer::query()->where('application_id', $application->id)
            ->where('status', OfferStatus::Sent)->first();
        if ($offer && ! $offer->expired()) {
            $this->changeState($offer, OfferStatus::Withdrawn, $application->user_id);
        }
    }

    public function employerApplication(RecruitmentScope $scope, int $id, string $ability = CompanyAccess::OFFERS_MANAGE): Application
    {
        return ApplicationQuery::withCases($scope, $ability)->lockForUpdate()->findOrFail($id);
    }

    public function normalizeTerms(OfferTerms $terms): array
    {
        $fields = ['title' => $terms->title, 'terms' => $terms->terms, 'expires_on' => $terms->expiresOn];
        if ($terms->document === null) {
            return $fields;
        }

        $document = RichTextDocument::document($terms->document, 'terms_document', RecruitmentOffer::TERMS_LIMIT);
        $terms = Str::trim(RichTextDocument::plain($document));
        if ($terms === '') {
            throw ValidationException::withMessages([
                'terms_document' => __('validation.required', ['attribute' => __('validation.attributes')['terms'] ?? 'terms']),
            ]);
        }

        return [...$fields, 'terms' => $terms, 'terms_document' => $document];
    }

    public function assertRevision(RecruitmentOffer $offer, int $revision): void
    {
        ApiProblem::unless($offer->revision === $revision, 409, 'recruitment_offers.stale');
    }

    public function changeState(RecruitmentOffer $offer, OfferStatus $status, int $actor): void
    {
        ApiProblem::unless($offer->status->canTransitionTo($status), 409, 'recruitment_offers.invalid_state');
        $offer->forceFill(['status' => $status, 'revision' => $offer->revision + 1])->save();
        $this->audit($offer, $actor, $status->value);
    }

    public function audit(RecruitmentOffer $offer, int $actor, string $event): void
    {
        RecruitmentActivity::record($offer->company_id, $actor, 'offer.'.$event, 'offer', $offer->id, [
            'application_id' => $offer->application_id, 'version' => $offer->version, 'revision' => $offer->revision,
        ]);
    }

    public function closePublicOffer(RecruitmentOffer $offer, Application $application, int $actor): void
    {
        if (self::isOpen($application) && $application->recruitmentStatus() === ApplicationStatus::Offer) {
            $this->publicStatus($offer, $application, $actor, ApplicationStatus::Reviewed);
        }
    }

    public function publicStatus(RecruitmentOffer $offer, Application $application, int $actor, ApplicationStatus $status): void
    {
        $stages = RecruitmentStage::forCompany($offer->company_id);
        $previous = RecruitmentStage::currentKey($application, $stages);
        $stage = $stages->firstWhere('public_status', $status)['key'] ?? $previous;
        TransitionApplicationStage::record($application, $offer->company_id, $actor, $previous, $stage, $status);
    }

    public function notify(Application $application, OfferStatus $status): void
    {
        $candidate = User::query()->findOrFail($application->user_id);
        $translator = $this->languages->translatorFor($candidate->preferred_locale ?? app()->getLocale());
        [$title, $message] = match ($status) {
            OfferStatus::Sent => ['recruitment_offers.notifications.sent.title', 'recruitment_offers.notifications.sent.message'],
            OfferStatus::Withdrawn => ['recruitment_offers.notifications.withdrawn.title', 'recruitment_offers.notifications.withdrawn.message'],
            default => throw new \LogicException('The offer status has no candidate notification.'),
        };
        $this->notifications->handle(
            $candidate,
            $translator->get($title),
            $translator->get($message),
            context: new NotificationContext(NotificationCategory::Applications, $application->id),
        );
    }
}
