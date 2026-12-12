<?php

namespace App\Services\Applications;

use App\Enums\Applications\ApplicationStatus;
use App\Enums\Applications\CandidateApplicationStatus;
use App\Models\Applications\Application;
use App\Models\AtsPipeline\RecruitmentStageTransition;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

final class Applications
{
    /** @param Collection<int, Application> $applications */
    public static function attachHistory(Collection $applications): void
    {
        $transitions = collect();

        if ($applications->isNotEmpty()) {
            $transitions = RecruitmentStageTransition::query()
                ->whereIn('application_id', $applications->modelKeys())->whereNotNull('public_status')
                ->oldest('created_at')->orderBy('id')
                ->get(['application_id', 'public_status', 'created_at'])->groupBy('application_id');
        }

        foreach ($applications as $application) {
            $history = [
                ['status' => ApplicationStatus::Sent, 'created_at' => $application->created_at?->toIso8601String()],
            ];
            foreach ($transitions[$application->id] ?? [] as $transition) {
                $status = ApplicationStatus::from($transition->public_status);
                if ($status !== end($history)['status']) {
                    $history[] = ['status' => $status, 'created_at' => Carbon::parse($transition->created_at, 'UTC')->toIso8601String()];
                }
            }

            $last = end($history)['status'];
            if (count($history) === 1 && $application->status !== ApplicationStatus::Pending) {
                $history[] = ['status' => $application->status, 'created_at' => $application->updated_at?->toIso8601String()];
                $last = $application->status;
            }

            if ($application->withdrawn_at && $last !== ApplicationStatus::Withdrawn) {
                $history[] = ['status' => ApplicationStatus::Withdrawn, 'created_at' => $application->withdrawn_at->toIso8601String()];
            }

            $application->setRelation('public_history', collect($history));
        }
    }

    public static function publicStatus(Application $application): ApplicationStatus
    {
        $latest = $application->getRelation('public_history')->last()['status'];

        if ($application->withdrawn_at) {
            return ApplicationStatus::Withdrawn;
        }

        return $application->job?->isClosed() && self::canWithdraw($application, $latest)
            ? ApplicationStatus::Closed : $latest;
    }

    public static function canWithdraw(Application $application, ApplicationStatus $status): bool
    {
        return self::lastState($application, $status)->canWithdraw();
    }

    private static function lastState(Application $application, ApplicationStatus $status): ApplicationStatus
    {
        if ($status !== ApplicationStatus::Viewed) {
            return $status;
        }

        $latest = $application->getRelation('public_history')->last(static fn (array $entry) => $entry['status'] !== ApplicationStatus::Viewed);

        return $latest['status'] ?? ApplicationStatus::Sent;
    }

    public static function candidateStatus(Application $application, ApplicationStatus $status): CandidateApplicationStatus
    {
        return CandidateApplicationStatus::forStatus(self::lastState($application, $status));
    }

    /** @return list<array{status: string, kind: string, created_at: ?string}> */
    public static function candidateTimeline(Application $application, ApplicationStatus $status): array
    {
        $timeline = [];
        $lastStatus = null;
        foreach ($application->getRelation('public_history') as $entry) {
            $event = $entry['status']->isTimelineEvent();
            $code = $event ? $entry['status'] : CandidateApplicationStatus::forStatus($entry['status']);
            if (! $event) {
                if ($lastStatus === $code) {
                    continue;
                }
                $lastStatus = $code;
            }
            $timeline[] = ['status' => $code->value, 'kind' => $event ? 'event' : 'status', 'created_at' => $entry['created_at']];
        }

        if ($status === ApplicationStatus::Closed && $lastStatus !== CandidateApplicationStatus::Closed && $application->job?->closed_at !== null) {
            $timeline[] = ['status' => CandidateApplicationStatus::Closed->value, 'kind' => 'status', 'created_at' => $application->job->closed_at->toIso8601String()];
            usort($timeline, static fn (array $first, array $second) => $first['created_at'] <=> $second['created_at']);
        }

        return $timeline;
    }
}
