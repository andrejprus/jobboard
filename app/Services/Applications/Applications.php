<?php

namespace App\Services\Applications;

use App\Models\Applications\Application;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class Applications
{
    public static function attachHistory(Collection $applications): void
    {
        $transitions = collect();

        if ($applications->isNotEmpty()) {
            $transitions = DB::table('recruitment_stage_transitions')
                ->whereIn('application_id', $applications->modelKeys())->whereNotNull('public_status')
                ->oldest('created_at')->orderBy('id')
                ->get(['application_id', 'public_status', 'created_at'])->groupBy('application_id');
        }

        foreach ($applications as $application) {
            $history = [
                ['status' => 'sent', 'created_at' => $application->created_at?->toIso8601String()],
            ];
            foreach ($transitions[$application->id] ?? [] as $transition) {
                if ($transition->public_status !== end($history)['status']) {
                    $history[] = ['status' => $transition->public_status, 'created_at' => Carbon::parse($transition->created_at, 'UTC')->toIso8601String()];
                }
            }

            $last = end($history)['status'];
            if (count($history) === 1 && $application->status !== 'pending') {
                $history[] = ['status' => $application->status, 'created_at' => $application->updated_at?->toIso8601String()];
                $last = $application->status;
            }

            if ($application->withdrawn_at && $last !== 'withdrawn') {
                $history[] = ['status' => 'withdrawn', 'created_at' => Carbon::parse($application->withdrawn_at, 'UTC')->toIso8601String()];
            }

            $application->setRelation('public_history', collect($history));
        }
    }

    public static function publicStatus(Application $application): string
    {
        $latest = $application->getRelation('public_history')->last()['status'];

        if ($application->withdrawn_at) {
            return 'withdrawn';
        }

        return $application->job?->status === 'closed' && self::canWithdraw($application, $latest) ? 'closed' : $latest;
    }

    public static function canWithdraw(Application $application, string $status): bool
    {
        return in_array(self::lastState($application, $status), ['sent', 'pending', 'reviewed', 'shortlisted', 'interview', 'offer'], true);
    }

    private static function lastState(Application $application, string $status): string
    {
        if ($status !== 'viewed') {
            return $status;
        }

        $latest = $application->getRelation('public_history')->last(static fn (array $entry) => $entry['status'] !== 'viewed');

        return $latest['status'] ?? 'sent';
    }

    public static function candidateStatus(Application $application, string $status): string
    {
        return self::normalizeStatus(self::lastState($application, $status));
    }

    private static function normalizeStatus(string $status): string
    {
        return match ($status) {
            'sent', 'pending' => 'submitted',
            'reviewed' => 'reviewing',
            'offer_accepted' => 'offer',
            default => $status,
        };
    }

    /** @return list<array{status: string, kind: string, created_at: ?string}> */
    public static function candidateTimeline(Application $application, string $status): array
    {
        $timeline = [];
        $lastStatus = null;
        foreach ($application->getRelation('public_history') as $entry) {
            $event = in_array($entry['status'], ['viewed', 'offer_accepted'], true);
            $code = $event ? $entry['status'] : self::normalizeStatus($entry['status']);
            if (! $event) {
                if ($lastStatus === $code) {
                    continue;
                }
                $lastStatus = $code;
            }
            $timeline[] = ['status' => $code, 'kind' => $event ? 'event' : 'status', 'created_at' => $entry['created_at']];
        }

        if ($status === 'closed' && $lastStatus !== 'closed' && $application->job?->closed_at !== null) {
            $timeline[] = ['status' => 'closed', 'kind' => 'status', 'created_at' => $application->job->closed_at->toIso8601String()];
            usort($timeline, static fn (array $first, array $second) => $first['created_at'] <=> $second['created_at']);
        }

        return $timeline;
    }
}
