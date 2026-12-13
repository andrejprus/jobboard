import * as apiRoutes from '@/generated/apiRoutes';
import client from '@/api/client';
import type { RequestOptions } from '@/api/client';

import type { SeoSection as EditableSeoSection } from '@/generated/enums';

export type { EditableSeoSection };
export type SeoSection = EditableSeoSection | 'revisions' | 'audit' | 'indexing';
type Value = string | number | boolean | null;
type Payload = Record<string, Value | Record<string, Value>>;

type Providers = Record<'google_search_console' | 'bing_webmaster', {
    status: 'not_configured' | 'configured' | 'available' | 'no_data' | 'unavailable';
    metrics: {
        start_date: string; end_date: string; clicks: number; impressions: number; ctr: number | null; position: number | null;
    } | null;
}>;

interface Page {
    data: Record<string, unknown>[];
    meta: { current_page: number; last_page: number; total: number };
    summary?: {
        enabled: boolean; configured: boolean; counts: Record<string, number>;
        daily_used: number; daily_limit: number; minute_used: number; minute_limit: number;
        providers: Providers;
    };
}

export const fetchSeoDashboard = (options?: RequestOptions) =>
    client.get<{ data: {
        audit: { observed_at: string; metrics: Record<string, number>; issues: Record<string, number> } | null;
        queue: Record<'pending' | 'failed', number>;
    } }>(apiRoutes.audienceAdminSeoDashboard(), { ...options, cache: false }).then(({ data }) => data);

export const listSeo = (section: SeoSection, options?: RequestOptions) =>
    client.get<Page>(section === 'indexing' ? apiRoutes.audienceAdminSeoIndexingIndex() : apiRoutes.audienceAdminSeoIndex(section), { ...options, cache: false }).then(({ data }) => data);

export const saveSeo = (section: EditableSeoSection, payload: Payload, id?: number) =>
    (id ? client.patch<{ data: Record<string, unknown> }>(apiRoutes.audienceAdminSeoUpdate(section, id), payload)
        : client.post<{ data: Record<string, unknown> }>(apiRoutes.audienceAdminSeoStore(section), payload)).then(({ data }) => data.data);

export const deleteSeo = (section: EditableSeoSection, id: number, version: number) =>
    client.delete(apiRoutes.audienceAdminSeoDestroy(section, id), { data: { version } });

export const previewSeo = (section: EditableSeoSection, payload: Payload) =>
    client.post<{ data: Record<string, Value> }>(apiRoutes.audienceAdminSeoPreview(section), payload).then(({ data }) => data.data);

export const publishLanding = (id: number, version: number, publish: boolean) =>
    client.post<{ data: Record<string, unknown> }>(apiRoutes.audienceAdminSeoPublication(id, publish ? 'publish' : 'unpublish'),
        publish ? { version, approved: true } : { version }).then(({ data }) => data.data);

export const retryIndexing = (id: number) =>
    client.post<{ data: { queued: number } }>(apiRoutes.audienceAdminSeoIndexingRetry(id)).then(({ data }) => data.data);

export const processIndexing = () =>
    client.post<{ data: { sent: number; scheduled: number; failed: number } }>(
        apiRoutes.audienceAdminSeoIndexingProcess(), { limit: 1 }, { timeout: 60_000 },
    ).then(({ data }) => data.data);

export const refreshProviders = () =>
    client.post<{ data: Providers }>(apiRoutes.audienceAdminSeoIndexingDiagnostics(), undefined, { timeout: 60_000 }).then(({ data }) => data.data);
