<?php

namespace App\Http\Resources\Seo;

use App\Models\Seo\SeoAuditResult;
use App\Services\Seo\SeoAuditReportStore;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

final class SeoDashboardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $audit = $this->resource['audit'];

        return [
            'audit' => $audit === null ? null : [
                'observed_at' => $audit->finished_at->toAtomString(),
                'metrics' => Arr::only($audit->metrics, SeoAuditReportStore::METRICS),
                'issues' => array_replace(
                    array_fill_keys(SeoAuditResult::CHECKS, 0),
                    Arr::only($audit->issue_counts, SeoAuditResult::CHECKS),
                ),
            ],
            'queue' => Arr::only($this->resource['queue'], ['pending', 'failed']),
        ];
    }
}
