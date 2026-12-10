<?php

namespace App\Services\Interviews;

use App\Data\Interviews\InterviewSchedule;
use App\Enums\Interviews\InterviewStatus;
use App\Exceptions\ApiProblem;
use App\Models\Interviews\RecruitmentInterview;
use App\Models\Users\User;
use App\Queries\Interviews\InterviewQuery;
use App\Rules\Interviews\ValidInterviewPeriod;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Notifications\RecruitmentActivity;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

final class InterviewScheduling
{
    public function save(RecruitmentScope $scope, RecruitmentInterview $interview, InterviewSchedule $data): RecruitmentInterview
    {
        $application = $scope->applications(CompanyAccess::INTERVIEWS_MANAGE)->lockForUpdate()->findOrFail($interview->application_id);
        ApiProblem::when($application->withdrawn_at !== null, 409, 'recruitment_validation.pipeline.withdrawn');
        ApiProblem::when(
            $interview->exists && ! $interview->status->canTransitionTo(InterviewStatus::Invited),
            409,
            'recruitment_validation.interview.closed',
        );
        ValidInterviewPeriod::assertSchedule($data->start, $data->end);

        $organizerId = $data->organizerId ?? $interview->organizer_id ?? $scope->actor->id;
        // A shared participant serializes competing bookings on databases with row locks.
        $participants = User::query()->whereKey([$application->user_id, $organizerId])
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $organizer = $participants->get($organizerId);
        if (! $organizer || ! CompanyAccess::allows($organizer, $scope->company, CompanyAccess::APPLICATIONS_VIEW, $application->job_id)) {
            throw ValidationException::withMessages(['organizer_id' => __('recruitment_validation.interview.organizer')]);
        }

        $activity = $interview->exists ? 'interview.rescheduled' : 'interview.scheduled';
        $interview->fill([
            'organizer_id' => $organizer->id, 'starts_at' => $data->start, 'ends_at' => $data->end,
            'proposed_at' => null, 'timezone' => $data->timezone ?? $interview->timezone ?? 'UTC', 'format' => $data->format,
            'location' => $data->location, 'contact' => $data->contact,
            ...$data->preparation,
            'status' => InterviewStatus::Invited,
        ]);
        if (! $interview->isDirty()) {
            return $interview;
        }

        $overlap = RecruitmentInterview::query()->whereIn('status', InterviewStatus::UPCOMING)
            ->when($interview->exists, fn (Builder $query) => $query->whereKeyNot($interview->id))
            ->where('starts_at', '<', $data->end)->where('ends_at', '>', $data->start)
            ->where(fn (Builder $query) => $query->where('organizer_id', $organizer->id)
                ->orWhereHas('application', fn (Builder $applications) => $applications->where('user_id', $application->user_id)->whereNull('withdrawn_at')))
            ->lockForUpdate()->first(['id']);
        if ($overlap !== null) {
            throw ValidationException::withMessages(['starts_at' => __('recruitment_validation.interview.overlap')]);
        }

        $interview->save();
        RecruitmentActivity::record($scope->company->id, $scope->actor->id, $activity, 'interview', $interview->id);

        return $interview->load(InterviewQuery::RELATIONS);
    }
}
