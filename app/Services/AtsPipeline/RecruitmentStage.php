<?php

namespace App\Services\AtsPipeline;

use App\Enums\Applications\ApplicationStatus;
use App\Models\Applications\Application;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class RecruitmentStage
{
    private const DEFAULTS = [
        ['key' => 'new', 'name' => 'New', 'public_status' => ApplicationStatus::Pending],
        ['key' => 'review', 'name' => 'Review', 'public_status' => ApplicationStatus::Reviewed],
        ['key' => 'shortlist', 'name' => 'Shortlist', 'public_status' => null],
        ['key' => 'interview', 'name' => 'Interview', 'public_status' => ApplicationStatus::Interview],
        ['key' => 'offer', 'name' => 'Offer', 'public_status' => ApplicationStatus::Offer],
        ['key' => 'offer-accepted', 'name' => 'Offer accepted', 'public_status' => ApplicationStatus::OfferAccepted],
        ['key' => 'hired', 'name' => 'Hired', 'public_status' => ApplicationStatus::Hired],
        ['key' => 'rejected', 'name' => 'Rejected', 'public_status' => ApplicationStatus::Rejected],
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

        return $stages->isEmpty() ? collect(self::DEFAULTS) : $stages;
    }

    public static function currentKey(Application $application, Collection $stages): string
    {
        $first = $stages->first()['key'];

        return $application->stage_key
            ?? ($stages->firstWhere('public_status', $application->status)['key'] ?? $first);
    }
}
