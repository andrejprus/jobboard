import * as apiRoutes from '@/generated/apiRoutes';
import client from '@/api/client';

import { SearchConsoleReport } from '@/generated/enums';

export const reportKinds = Object.values(SearchConsoleReport);
type ReportKind = typeof reportKinds[number];
type Provider = 'google_search_console' | 'bing_webmaster';
type Status = 'not_configured' | 'unavailable' | 'available' | 'no_data' | 'unsupported';

type MetricsRow = {
    value: string;
    clicks: number;
    impressions: number;
    ctr: number | null;
    position: number | null;
};
type SitemapRow = {
    path: string;
    last_submitted: string | null;
    last_downloaded: string | null;
    pending: boolean | null;
    provider_state: string | null;
    errors: number | null;
    warnings: number | null;
};
type Report = {
    report: ReportKind;
    providers: Record<Provider, {
        status: Status;
        start_date: string | null;
        end_date: string | null;
        rows: (MetricsRow | SitemapRow)[];
    }>;
};
type Inspection = {
    status: Status;
    url: string;
    verdict: string | null;
    coverage_state: string | null;
    indexing_state: string | null;
    robots_state: string | null;
    fetch_state: string | null;
    last_crawl: string | null;
    google_canonical: string | null;
    user_canonical: string | null;
};

export const fetchSearchReport = (report: ReportKind) =>
    client.post<{ data: Report }>(apiRoutes.audienceAdminSeoIndexingProvidersReport(), { report }, { timeout: 40_000 }).then(({ data }) => data.data);

export const inspectSearchUrl = (url: string) =>
    client.post<{ data: Inspection }>(apiRoutes.audienceAdminSeoIndexingProvidersInspect(), { url }, { timeout: 25_000 }).then(({ data }) => data.data);
