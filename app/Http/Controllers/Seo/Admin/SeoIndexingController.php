<?php

namespace App\Http\Controllers\Seo\Admin;

use App\Actions\Seo\Admin\FetchSearchProviderReport;
use App\Actions\Seo\Admin\FetchSeoProviderMetrics;
use App\Actions\Seo\Admin\InspectSearchProviderUrl;
use App\Actions\Seo\Admin\ProcessSeoIndexingBatch;
use App\Actions\Seo\Admin\RetrySeoIndexingRequest;
use App\Http\Requests\Seo\ProcessSeoIndexingRequest;
use App\Http\Requests\Seo\SeoIndexingListRequest;
use App\Http\Requests\Seo\SeoSearchReportRequest;
use App\Http\Requests\Seo\SeoUrlInspectionRequest;
use App\Http\Resources\Seo\SeoIndexingProcessResource;
use App\Http\Resources\Seo\SeoIndexingResource;
use App\Http\Resources\Seo\SeoIndexingRetryResource;
use App\Http\Resources\Seo\SeoProviderDiagnosticsResource;
use App\Http\Resources\Seo\SeoProviderInspectionResource;
use App\Http\Resources\Seo\SeoProviderReportResource;
use App\Services\Seo\Indexing\IndexingOutbox;
use App\Services\Seo\Indexing\SearchConsoleReport;
use App\Services\Seo\Indexing\SearchProviderDiagnostics;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class SeoIndexingController
{
    public function index(SeoIndexingListRequest $request, IndexingOutbox $outbox, SearchProviderDiagnostics $diagnostics): AnonymousResourceCollection
    {
        return SeoIndexingResource::collection($outbox->paginate(20, $request->pageNumber(), $request->statusFilter()))
            ->additional(['summary' => [
                ...$outbox->status(),
                'providers' => (new SeoProviderDiagnosticsResource($diagnostics->status()))->resolve($request),
            ]]);
    }

    public function retry(Request $request, int $id, RetrySeoIndexingRequest $retry): SeoIndexingRetryResource
    {
        return new SeoIndexingRetryResource($retry($request->user(), $id));
    }

    public function process(ProcessSeoIndexingRequest $request, ProcessSeoIndexingBatch $process): SeoIndexingProcessResource
    {
        return new SeoIndexingProcessResource($process($request->user(), $request->safe()->integer('limit', 1)));
    }

    public function diagnostics(Request $request, FetchSeoProviderMetrics $fetch): SeoProviderDiagnosticsResource
    {
        return new SeoProviderDiagnosticsResource($fetch($request->user()));
    }

    public function report(SeoSearchReportRequest $request, FetchSearchProviderReport $fetch): SeoProviderReportResource
    {
        return new SeoProviderReportResource($fetch($request->user(), SearchConsoleReport::from($request->safe()->input('report'))));
    }

    public function inspect(SeoUrlInspectionRequest $request, InspectSearchProviderUrl $inspect): SeoProviderInspectionResource
    {
        return new SeoProviderInspectionResource($inspect($request->user(), $request->safe()->input('url'), app()->getLocale()));
    }
}
