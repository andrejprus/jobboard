<?php

namespace App\Services\Interviews;

use App\Actions\Notifications\SendCabinetNotification;
use App\Data\Interviews\InterviewSchedule;
use App\Data\Notifications\NotificationContext;
use App\Enums\Interviews\InterviewStatus;
use App\Enums\Notifications\NotificationCategory;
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
    public function __construct(private readonly SendCabinetNotification $notifications) {}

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
        $previousTeam = $interview->exists ? $interview->interviewers()->orderBy((new User)->qualifyColumn('id'))->pluck((new User)->qualifyColumn('id'))->all() : [];
        $team = array_values(array_diff($data->interviewerIds ?? $previousTeam, [$organizerId]));
        sort($team);
        $staff = [$organizerId, ...$team];
        // A shared participant serializes competing bookings on databases with row locks.
        $participants = User::query()->whereKey([$application->user_id, ...$staff])
            ->orderBy('id')->lockForUpdate()->get(['id'])->keyBy('id');
        $eligible = CompanyAccess::eligibleStaff($scope->company, $application->job_id, CompanyAccess::APPLICATIONS_VIEW)
            ->whereKey($staff)->pluck((new User)->qualifyColumn('id'))->all();
        if (! in_array($organizerId, $eligible, true)) {
            throw ValidationException::withMessages(['organizer_id' => __('recruitment_validation.interview.organizer')]);
        }
        if (array_diff($team, $eligible) !== []) {
            throw ValidationException::withMessages(['interviewers' => __('recruitment_validation.interview.organizer')]);
        }

        $existing = $interview->exists;
        $previousStart = $existing ? $interview->starts_at->toIso8601String() : null;
        $previousEnd = $existing ? $interview->ends_at->toIso8601String() : null;
        $interview->fill([
            'organizer_id' => $organizerId, 'starts_at' => $data->start, 'ends_at' => $data->end,
            'timezone' => $data->timezone ?? $interview->timezone ?? 'UTC', 'format' => $data->format,
            'title' => $data->title ?? $interview->title,
            'location' => $data->location, 'contact' => $data->contact,
            ...$data->preparation, ...$data->details,
        ]);
        $timingChanged = $interview->isDirty(['starts_at', 'ends_at', 'timezone', 'format', 'location']);
        $notify = $interview->isDirty('candidate_message') || $timingChanged;
        $teamChanged = $team !== $previousTeam;
        if (! $interview->isDirty() && ! $teamChanged) {
            return $interview->load(InterviewQuery::EMPLOYER_RELATIONS);
        }
        if ($timingChanged || ! $existing) {
            $interview->fill(['status' => InterviewStatus::Invited, 'proposed_at' => null]);
        }

        $overlap = RecruitmentInterview::query()->whereIn('status', InterviewStatus::UPCOMING)
            ->when($interview->exists, fn (Builder $query) => $query->whereKeyNot($interview->id))
            ->where('starts_at', '<', $data->end)->where('ends_at', '>', $data->start)
            ->where(fn (Builder $query) => $query->whereIn('organizer_id', $staff)
                ->orWhereHas('interviewers', fn (Builder $users) => $users->whereKey($staff))
                ->orWhereHas('application', fn (Builder $applications) => $applications->where('user_id', $application->user_id)->whereNull('withdrawn_at')))
            ->lockForUpdate()->first(['id']);
        if ($overlap !== null) {
            throw ValidationException::withMessages(['starts_at' => __('recruitment_validation.interview.overlap')]);
        }

        $interview->save();
        if ($teamChanged) {
            $interview->interviewers()->sync($team);
        }
        RecruitmentActivity::record($scope->company->id, $scope->actor->id, $existing ? 'interview.rescheduled' : 'interview.scheduled', 'interview', $interview->id, [
            'status' => $interview->status->value, 'starts_at' => $interview->starts_at->toIso8601String(),
            'ends_at' => $interview->ends_at->toIso8601String(), 'timezone' => $interview->timezone,
            'previous_starts_at' => $previousStart, 'previous_ends_at' => $previousEnd,
        ]);
        $recipient = $participants->get($application->user_id);
        if ($recipient && $notify) {
            $this->notifications->handle($recipient, $interview->title ?? $application->job->title, $interview->candidate_message ?? '',
                context: new NotificationContext(NotificationCategory::Interviews, $application->id));
        }

        return $interview->load(InterviewQuery::EMPLOYER_RELATIONS);
    }
}
