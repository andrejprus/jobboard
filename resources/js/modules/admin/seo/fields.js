import { SeoTemplateType, SeoRedirectStatus } from '@/generated/enums';

const meta = [
    { key: 'title', max: 180 }, { key: 'description', max: 400, kind: 'textarea' },
    { key: 'robots', options: ['noindex,follow', 'noindex,nofollow'] },
    { key: 'og_title', max: 180 }, { key: 'og_description', max: 400, kind: 'textarea' },
    { key: 'og_image_path', max: 500 },
];
const locale = { key: 'locale', required: true };
const flag = (key, initial = true) => ({ key, kind: 'flag', initial });

export const fields = {
    settings: [locale, { key: 'site_name', max: 100 }, { key: 'title_suffix', max: 100 },
        { key: 'description', max: 400, kind: 'textarea' }, { key: 'og_image_path', max: 500 },
        flag('indexing_enabled'), flag('sitemap_enabled'), flag('structured_data_enabled')],
    templates: [locale, { key: 'type', required: true, options: Object.values(SeoTemplateType) }, ...meta],
    metadata: [locale, { key: 'path', max: 500, required: true }, { key: 'canonical_path', max: 500 }, ...meta,
        { key: 'twitter_title', max: 180 }, { key: 'twitter_description', max: 400, kind: 'textarea' },
        { key: 'twitter_image', max: 500 }, flag('sitemap_enabled')],
    landings: [locale, { key: 'slug', max: 120, required: true }, { key: 'title', max: 120, required: true },
        { key: 'summary', max: 300, kind: 'textarea', required: true }, { key: 'body', max: 12000, kind: 'textarea', required: true },
        { key: 'search_path', max: 500, required: true }, flag('indexable', false)],
    redirects: [{ key: 'source_path', max: 500, required: true }, { key: 'target_path', max: 500, required: true },
        { key: 'status', required: true, options: Object.values(SeoRedirectStatus), initial: SeoRedirectStatus.MovedPermanently }, flag('enabled', false)],
};

export const tableFields = {
    settings: ['locale', 'site_name', 'indexing_enabled', 'sitemap_enabled'],
    templates: ['locale', 'type', 'title'],
    metadata: ['locale', 'path', 'title', 'robots'],
    landings: ['locale', 'title', 'slug', 'published_at', 'indexable'],
    redirects: ['source_path', 'target_path', 'status', 'enabled'],
    revisions: ['created_at', 'section', 'record_id', 'actor_id', 'operation'],
    audit: ['checked_at', 'check', 'path', 'status'],
    indexing: ['url', 'type', 'status', 'attempts', 'available_at', 'error_code'],
};

export const translatedSections = ['settings', 'templates', 'metadata', 'landings'];
export const metadataText = [
    'title', 'description', 'og_title', 'og_description', 'robots', 'canonical_path', 'og_image_path',
    'twitter_title', 'twitter_description', 'twitter_image',
];

export const sectionIcons = {
    dashboard: 'dashboard', settings: 'settings', templates: 'layout', metadata: 'document',
    landings: 'website', redirects: 'forward', revisions: 'history', audit: 'verification', indexing: 'search',
};

// Keep the filter aligned with SeoAuditResult::CHECKS, including checks with no recent findings.
export const auditChecks = [
    'http', 'missing_title', 'missing_description', 'duplicate_metadata', 'html', 'canonical', 'open_graph',
    'alt', 'structured_data', 'job_posting', 'hreflang', 'broken_link', 'expired_job', 'redirect', 'sitemap', 'empty_landing',
];
