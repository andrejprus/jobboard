<?php

namespace App\Services\AtsPipeline;

use App\Enums\Applications\ApplicationStatus;
use App\Models\Applications\Application;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class RecruitmentStage
{
    public const WITHDRAWN_COLUMN = 'status:withdrawn';

    private const DEFAULTS = [
        'new' => ApplicationStatus::Pending,
        'review' => ApplicationStatus::Reviewed,
        'shortlist' => null,
        'interview' => ApplicationStatus::Interview,
        'offer' => ApplicationStatus::Offer,
        'offer-accepted' => ApplicationStatus::OfferAccepted,
        'hired' => ApplicationStatus::Hired,
        'rejected' => ApplicationStatus::Rejected,
    ];

    /** @return Collection<int, array{key: string, name: string, public_status: ?ApplicationStatus}> */
    public static function forCompany(int $companyId): Collection
    {
        $stages = DB::table('recruitment_stages')->where('company_id', $companyId)
            ->orderBy('position')->get(['key', 'name', 'public_status'])
            ->map(fn (object $stage) => [
                'key' => $stage->key,
                'name' => $stage->name,
                'public_status' => $stage->public_status === null ? null : ApplicationStatus::from($stage->public_status),
            ]);

        return $stages->isEmpty() ? collect(self::DEFAULTS)->map(fn (?ApplicationStatus $status, string $key) => [
            'key' => $key,
            'name' => __('runtime.pipeline.'.$key),
            'public_status' => $status,
        ])->values() : $stages;
    }

    public static function currentKey(Application $application, Collection $stages): string
    {
        $first = $stages->first()['key'];

        return $application->stage_key
            ?? ($stages->firstWhere('public_status', $application->status)['key'] ?? $first);
    }

    public static function boardKey(Application $application, Collection $stages): string
    {
        return $application->getAttribute('is_withdrawn') || $application->withdrawn_at !== null || $application->recruitmentStatus() === ApplicationStatus::Withdrawn
            ? self::WITHDRAWN_COLUMN
            : self::currentKey($application, $stages);
    }

    public static function allowsManualMove(Application $application): bool
    {
        return $application->withdrawn_at === null && ! $application->recruitmentStatus()->isTerminal();
    }

    public static function allowsManualStatus(Application $application, ApplicationStatus $target): bool
    {
        $current = $application->recruitmentStatus();

        return match ($target) {
            ApplicationStatus::OfferAccepted => in_array($current, [ApplicationStatus::Offer, ApplicationStatus::OfferAccepted], true),
            ApplicationStatus::Hired => $current === ApplicationStatus::OfferAccepted,
            ApplicationStatus::Withdrawn => false,
            default => true,
        };
    }

    public static function statusKey(string $key, ?ApplicationStatus $status): string
    {
        return match ($status) {
            ApplicationStatus::Pending, ApplicationStatus::Sent => 'submitted',
            ApplicationStatus::Reviewed, ApplicationStatus::Viewed => 'reviewing',
            null => $key === 'shortlist' ? 'shortlisted' : 'custom',
            default => $status->value,
        };
    }
}
