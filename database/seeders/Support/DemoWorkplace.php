<?php

namespace Database\Seeders\Support;

use App\Models\Companies\Company;
use App\Models\Media\MediaAsset;
use App\Models\Media\MediaAttachment;
use RuntimeException;

final class DemoWorkplace
{
    /** A job's occupation takes precedence over its employer's sector. */
    private const array ROLES = [
        '251202' => 'occupations-technology', '251203' => 'software', '251208' => 'occupations-product',
        '251306' => 'design', '251207' => 'it-infrastructure', '251901' => 'team-software',
        '251111' => 'occupations-technology', '251902' => 'project-product-management',
        '243109' => 'occupations-product', '242306' => 'onboarding', '422201' => 'customer-service',
        '241302' => 'finance', '431301' => 'administration-office', '331301' => 'team-finance',
        '722309' => 'occupations-metal', '311520' => 'engineering', '432202' => 'occupations-industrial',
        '432309' => 'occupations-transport', '432104' => 'logistics', '332304' => 'logistics-supply-chain',
        '432101' => 'occupations-supply', '214201' => 'team-construction', '311202' => 'architecture-planning',
        '311201' => 'construction', '311208' => 'occupations-property', '334401' => 'team-healthcare',
        '325290' => 'healthcare', '325203' => 'administration-office', '522203' => 'team-retail',
        '524201' => 'retail', '243113' => 'ecommerce', '235103' => 'team-education', '333204' => 'occupations-hr',
        '235601' => 'education', '242401' => 'occupations-travel', '243102' => 'marketing',
        '216601' => 'design', '243106' => 'team-marketing', '265401' => 'media-content',
        '512001' => 'occupations-horeca', '515104' => 'team-restaurant', '513101' => 'restaurant',
        '343401' => 'team-restaurant', '422401' => 'team-hotel', '333201' => 'occupations-travel',
        '515106' => 'occupations-cleaning', '422103' => 'hospitality', '723101' => 'occupations-auto',
        '432108' => 'occupations-supply', '333914' => 'team-automotive', '723103' => 'automotive',
        '242101' => 'consulting', '242104' => 'team-consulting', '242202' => 'project-product-management',
        '314202' => 'team-agriculture', '213215' => 'agriculture', '213201' => 'occupations-environment',
        '215105' => 'occupations-power', '311605' => 'science', '216502' => 'team-environment',
    ];

    /** @var array<string, int>|null */
    private ?array $ids = null;

    public static function forRole(?string $code, string $sector): string
    {
        return self::ROLES[$code ?? ''] ?? $sector;
    }

    public function assignJobs(Company $company, string $fallback): void
    {
        $this->ids ??= MediaAsset::query()->whereLike('code', 'studio-%')->pluck('id', 'code')->all();
        $jobs = $company->jobs()->whereDoesntHave('coverImage')
            ->with('jobFormDetails:job_id,profession_id', 'jobFormDetails.profession:id,code');
        $jobs->chunkById(50, function ($jobs) use ($fallback): void {
            $batch = [];
            foreach ($jobs as $job) {
                $code = self::forRole($job->jobFormDetails?->profession?->code, $fallback);
                $batch[] = $job->coverImage()->make([
                    'slot' => MediaAttachment::COVER,
                    'media_asset_id' => $this->ids['studio-'.$code] ?? throw new RuntimeException("Unknown job scene: {$code}"),
                ])->getAttributes();
            }
            MediaAttachment::query()->fillAndInsertOrIgnore($batch);
        });
    }
}
