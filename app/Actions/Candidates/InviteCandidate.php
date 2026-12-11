<?php

namespace App\Actions\Candidates;

use App\Actions\Notifications\SendCabinetNotification;
use App\Data\Notifications\NotificationContext;
use App\Enums\Notifications\CandidateActivityKind;
use App\Enums\Notifications\NotificationCategory;
use App\Exceptions\ApiProblem;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Notifications\CandidateActivityEvent;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Localization\ManagedLanguage;
use App\Services\Messaging\ChatBlocks;
use App\Services\Notifications\CandidateActivity;
use App\Services\Settings\CandidateVisibility;
use Illuminate\Support\Facades\DB;

final readonly class InviteCandidate
{
    public function __construct(private SendCabinetNotification $notifications, private ManagedLanguage $languages) {}

    public function __invoke(User $actor, Company $company, JobListing $job, int $candidate): bool
    {
        return DB::transaction(function () use ($candidate, $actor, $company, $job): bool {
            $profile = CandidateVisibility::query($company)->lockForUpdate()->findOrFail($candidate);
            abort_if(ChatBlocks::blockedContacts($actor->id, [$candidate]) !== [], 403, __('jobboard_messages.candidate_contact_forbidden'));
            $job = $company->jobs()->with('jobFormDetails')->lockForUpdate()->findOrFail($job->id);
            abort_unless(CompanyAccess::allows($actor, $company, CompanyAccess::JOBS_VIEW, $job->id), 403);
            $key = ['user_id' => $profile->id, 'company_id' => $company->id, 'kind' => CandidateActivityKind::ApplicationInvite, 'subject_id' => $job->id];
            if (CandidateActivityEvent::query()->where($key)->exists()) {
                return false;
            }
            $form = $job->jobFormDetails?->data ?? [];
            ApiProblem::unless($job->acceptsApplications($form['conditions']['application_deadline'] ?? null), 422, 'jobboard_validation.applications_closed');
            ApiProblem::when(($form['application']['method'] ?? 'internal') === 'external', 422, 'jobboard_validation.applications_external');
            CandidateActivity::record($profile, CandidateActivityKind::ApplicationInvite, $actor, $company, $job->id);
            $translator = $this->languages->translatorFor($profile->preferred_locale ?? app()->getLocale());
            $this->notifications->handle(
                $profile,
                $translator->get('jobboard_messages.invitation_title'),
                $translator->get('jobboard_messages.invitation_body', ['company' => $company->name, 'job' => $job->title]),
                "candidate-invite:{$company->id}:{$job->id}",
                context: new NotificationContext(NotificationCategory::Jobs, $job->id),
            );

            return true;
        }, attempts: 3);
    }
}
