<?php

namespace App\Actions\Messaging;

use App\Data\Messaging\OutgoingMessage;
use App\Data\Messaging\StartedConversation;
use App\Models\Jobs\JobListing;
use App\Models\Messaging\Conversation;
use App\Models\Users\User;
use App\Services\CandidateProfiles\CandidateVisibility;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Messaging\ChatBlocks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class StartConversation
{
    public function __construct(private readonly SendMessage $send) {}

    public function run(User $user, int $seekerId, ?int $jobId, ?int $companyId, OutgoingMessage $message): StartedConversation
    {
        $seeker = User::findOrFail($seekerId);
        $job = $jobId !== null ? JobListing::with('company')->findOrFail($jobId) : null;
        $company = $job?->company ?? CompanyAccess::resolve($user, $companyId);
        abort_if($companyId !== null && $companyId !== (int) $company?->id, 403);

        if ($job && ! CompanyAccess::allows($user, $job->company, CompanyAccess::JOBS_VIEW, $job->id)) {
            throw ValidationException::withMessages(['job_listing_id' => __('jobboard_validation.job_company_missing')]);
        }

        $applicant = $job && CompanyAccess::allows($user, $company, CompanyAccess::APPLICATIONS_MANAGE, $job->id)
            && $job->applications()->where('user_id', $seeker->id)->whereNull('withdrawn_at')->exists();
        $discoverable = $company && CompanyAccess::allows($user, $company, CompanyAccess::CANDIDATES_SEARCH)
            && CandidateVisibility::allows($seeker, $company);
        abort_unless($applicant || $discoverable, 403, __('jobboard_messages.candidate_contact_forbidden'));

        return DB::transaction(function () use ($user, $seeker, $company, $job, $message): StartedConversation {
            $blocks = ChatBlocks::state($user->id, $seeker->id);
            abort_if($blocks['blocked_by_me'] || $blocks['blocked_by_contact'], 403, __('jobboard_messages.contact_messaging_unavailable'));
            $conversation = Conversation::query()->where([
                'employer_id' => $user->id, 'seeker_id' => $seeker->id, 'job_listing_id' => $job?->id,
            ])->where(fn (Builder $query) => $query->where('company_id', $company->id)
                ->when($job !== null, fn (Builder $legacy) => $legacy->orWhereNull('company_id'))
                ->when($job === null && CompanyAccess::isOwner($user, $company), fn (Builder $legacy) => $legacy
                    ->orWhere(['company_id' => null, 'company_bound' => false])))
                ->oldest('id')->first();

            if ($conversation === null) {
                $conversation = Conversation::create([
                    'employer_id' => $user->id, 'seeker_id' => $seeker->id,
                    'job_listing_id' => $job?->id, 'company_id' => $company->id, 'company_bound' => true,
                ]);
            } elseif ($conversation->company_id === null) {
                $conversation->update(['company_id' => $company->id, 'company_bound' => true]);
            }
            $delivery = $this->send->handle($user, $conversation, $message);

            return new StartedConversation($conversation, $delivery);
        }, attempts: 5);
    }
}
