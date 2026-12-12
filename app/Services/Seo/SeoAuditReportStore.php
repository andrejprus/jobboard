<?php

namespace App\Services\Seo;

use App\Models\Seo\SeoAuditResult;
use App\Models\Seo\SeoAuditRun;
use Carbon\CarbonInterface;

final class SeoAuditReportStore
{
    public const METRICS = [
        'sitemaps', 'sitemap_urls', 'http_documents', 'indexable_documents', 'job_postings',
        'active_jobs', 'jobs_without_publication_date', 'landing_urls', 'templates', 'active_languages',
        'uninspected_sitemap_urls', 'checked_internal_links',
    ];

    public function latest(): ?SeoAuditRun
    {
        return SeoAuditRun::query()->first();
    }

    public function store(CarbonInterface $started, array $metrics, array $findings): void
    {
        $runs = new SeoAuditRun;
        $runs->getConnection()->transaction(function () use ($started, $metrics, $findings): void {
            $current = SeoAuditRun::query()->lockForUpdate()->first() ?? new SeoAuditRun;
            if ($current->exists && $current->started_at->greaterThan($started)) {
                return;
            }

            $finished = now();
            $current->fill([
                'started_at' => $started,
                'finished_at' => $finished,
                'metrics' => array_intersect_key($metrics, array_flip(self::METRICS)),
                'issue_counts' => array_count_values(array_column($findings, 'check')),
            ])->save();
            SeoAuditResult::query()->delete();
            foreach ($findings as $issue) {
                SeoAuditResult::query()->create([...$issue, 'status' => 'error', 'checked_at' => $finished]);
            }
        }, attempts: 3);
    }
}
