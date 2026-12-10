<?php

namespace App\Actions\Candidates;

use App\Enums\Notifications\CandidateActivityKind;
use App\Actions\Notifications\SendCabinetNotification;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Services\Settings\CandidateVisibility;
use App\Services\Localization\ManagedLanguage;
use App\Services\Notifications\CandidateActivity;
use Illuminate\Support\Facades\DB;

final readonly class InviteCandidate
{
    public function __construct(private SendCabinetNotification $notifications, private ManagedLanguage $languages) {}

    public function __invoke(User $actor, Company $company, JobListing $job, int $candidate): bool
    {
        return DB::transaction(function () use ($candidate, $actor, $company, $job): bool {
            $profile = CandidateVisibility::query($company)->lockForUpdate()->findOrFail($candidate);
            $key = ['user_id' => $profile->id, 'company_id' => $company->id, 'kind' => 'application_invite', 'subject_id' => $job->id];
            if (DB::table('candidate_activity_events')->where($key)->exists()) {
                return false;
            }
            CandidateActivity::record($profile, CandidateActivityKind::ApplicationInvite, $actor, $company, $job->id);
            $translator = $this->languages->translatorFor($profile->preferred_locale ?? app()->getLocale());
            $this->notifications->handle(
                $profile,
                $translator->get('jobboard_messages.invitation_title'),
                $translator->get('jobboard_messages.invitation_body', ['company' => $company->name, 'job' => $job->title]),
                "candidate-invite:{$company->id}:{$job->id}",
            );

            return true;
        }, attempts: 3);
    }
}
