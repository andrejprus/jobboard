<?php

namespace App\Actions\Interviews;

use App\Enums\Interviews\InterviewResponse;
use App\Exceptions\ApiProblem;
use App\Models\Interviews\RecruitmentInterview;
use App\Models\Users\User;
use App\Queries\Interviews\InterviewQuery;
use App\Services\Notifications\RecruitmentActivity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final readonly class RespondToInterview
{
    public function __construct(private InterviewQuery $query) {}

    public function handle(User $candidate, int $id, InterviewResponse $status, ?CarbonImmutable $proposedAt): RecruitmentInterview
    {
        return DB::transaction(function () use ($candidate, $id, $status, $proposedAt) {
            $record = $this->query->candidateInterviews($candidate)->lockForUpdate()->findOrFail($id);
            $target = $status->targetStatus();
            ApiProblem::when(
                ! $record->status->canTransitionTo($target) || $record->starts_at->isPast() || $record->application->withdrawn_at !== null,
                409,
                'recruitment_validation.interview.closed',
            );

            $record->fill([
                'status' => $target,
                'proposed_at' => $status === InterviewResponse::RescheduleRequested ? $proposedAt : null,
            ]);
            if ($record->isDirty()) {
                $record->save();
                RecruitmentActivity::record($record->company_id, $candidate->id, 'interview.responded', 'interview', $record->id,
                    ['status' => $target->value, 'proposed_at' => $record->proposed_at?->toIso8601String()]);
            }

            return $record;
        }, attempts: 3);
    }
}
