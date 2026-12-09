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

        return $application->job?->status === 'closed' && self::canWithdraw($latest) ? 'closed' : $latest;
    }

    public static function canWithdraw(string $status): bool
    {
        return in_array($status, ['sent', 'viewed', 'reviewed', 'interview', 'offer'], true);
    }
}
