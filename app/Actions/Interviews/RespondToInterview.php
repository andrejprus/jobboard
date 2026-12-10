<?php

namespace App\Actions\Interviews;

use App\Enums\Interviews\InterviewResponse;
use App\Enums\Interviews\InterviewStatus;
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
            ApiProblem::when(
                $record->status === InterviewStatus::Cancelled->value || $record->starts_at->isPast() || $record->application->withdrawn_at !== null,
                409,
                'recruitment_validation.interview.closed',
            );

            $record->fill([
                'status' => $status->value,
                'proposed_at' => $status === InterviewResponse::RescheduleRequested ? $proposedAt : null,
            ]);
            if ($record->isDirty()) {
                $record->save();
                RecruitmentActivity::record($record->company_id, $candidate->id, 'interview.responded', 'interview', $record->id, ['status' => $record->status]);
            }

            return $record;
        }, attempts: 3);
    }
}
