<?php

namespace App\Services\AtsPipeline;

use App\Models\Applications\Application;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class RecruitmentStage
{
    public const PUBLIC_STATUSES = [
        'pending', 'viewed', 'reviewed', 'interview', 'offer', 'offer_accepted', 'hired', 'rejected', 'closed',
    ];

    private const DEFAULTS = [
        ['key' => 'new', 'name' => 'New', 'public_status' => 'pending'],
        ['key' => 'review', 'name' => 'Review', 'public_status' => 'reviewed'],
        ['key' => 'shortlist', 'name' => 'Shortlist', 'public_status' => null],
        ['key' => 'interview', 'name' => 'Interview', 'public_status' => 'interview'],
        ['key' => 'offer', 'name' => 'Offer', 'public_status' => 'offer'],
        ['key' => 'offer-accepted', 'name' => 'Offer accepted', 'public_status' => 'offer_accepted'],
        ['key' => 'hired', 'name' => 'Hired', 'public_status' => 'hired'],
        ['key' => 'rejected', 'name' => 'Rejected', 'public_status' => 'rejected'],
    ];

    public static function forCompany(int $companyId): Collection
    {
        $stages = DB::table('recruitment_stages')->where('company_id', $companyId)
            ->orderBy('position')->get(['key', 'name', 'public_status'])
            ->map(fn (object $stage) => (array) $stage);

        return $stages->isEmpty() ? collect(self::DEFAULTS) : $stages;
    }

    public static function currentKey(Application $application, Collection $stages): string
    {
        $first = $stages->first()['key'];

        return $application->stage_key
            ?? ($stages->firstWhere('public_status', $application->status)['key'] ?? $first);
    }
}
