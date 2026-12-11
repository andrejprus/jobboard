<?php

namespace App\Http\Controllers\Seo\Admin;

use App\Http\Resources\Seo\SeoDashboardResource;
use App\Services\Seo\Indexing\IndexingOutbox;
use App\Services\Seo\SeoAuditReportStore;

final class SeoDashboardController
{
    public function __invoke(SeoAuditReportStore $reports, IndexingOutbox $outbox): SeoDashboardResource
    {
        return new SeoDashboardResource([
            'audit' => $reports->latest(),
            'queue' => $outbox->status()['counts'],
        ]);
    }
}
