import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { horizontalOverflow, signIn } from './helpers';

const api = '/api/v1/admin/seo/indexing/providers';
const url = 'https://jobs.example.test/jobs/search-fixture-engineer?lang=en';
const sitemap = 'https://jobs.example.test/sitemap.xml';

test('loads reports on request and shows the stored Google inspection result on mobile', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    const requested = [];
    await page.route(api + '/report', async route => {
        const { report } = route.request().postDataJSON();
        requested.push(report);
        await route.fulfill({ json: { data: { report, providers: {
            google_search_console: {
                status: 'available',
                start_date: report === 'query' ? '2026-11-10' : null,
                end_date: report === 'query' ? '2026-12-07' : null,
                rows: report === 'query'
                    ? [{ value: 'engineering jobs', clicks: 0, impressions: 20, ctr: 0, position: 2.5 }]
                    : [{ path: sitemap, last_submitted: '2026-12-10T09:30:00Z', last_downloaded: null,
                        pending: false, provider_state: null, errors: 0, warnings: 0 }],
            },
            bing_webmaster: { status: 'not_configured', rows: [], start_date: null, end_date: null },
        } } } });
    });
    let inspected = null;
    await page.route(api + '/inspect', async route => {
        inspected = route.request().postDataJSON().url;
        if (inspected !== url) {
            await route.fulfill({ status: 422, json: {
                message: 'Enter a public HTTPS URL for this site.',
                errors: { url: ['Enter a public HTTPS URL for this site.'] },
            } });
            return;
        }
        await route.fulfill({ json: { data: {
            status: 'available', url, verdict: 'PASS', coverage_state: 'Submitted and indexed', indexing_state: 'INDEXING_ALLOWED',
            robots_state: 'ALLOWED', fetch_state: 'SUCCESSFUL', last_crawl: '2026-12-10T10:00:00Z',
            google_canonical: url, user_canonical: url,
        } } });
    });

    await signIn(page, 'admin', '/admin/seo');
    await page.getByRole('tab', { name: 'Indexing queue', exact: true }).click();
    const panel = page.getByRole('tabpanel', { name: 'Indexing queue' });
    await expect(panel.getByRole('heading', { name: 'Search performance reports' })).toBeVisible();
    expect(requested).toEqual([]);
    expect(inspected).toBeNull();

    await panel.getByRole('button', { name: 'Load report' }).click();
    await expect(panel.getByText('engineering jobs', { exact: true }).filter({ visible: true })).toBeVisible();
    expect(requested).toEqual(['query']);
    await panel.getByRole('combobox', { name: 'Report type' }).selectOption('sitemaps');
    await panel.getByRole('button', { name: 'Load report' }).click();
    await panel.getByText(sitemap, { exact: true }).filter({ visible: true }).click();
    await expect(panel.getByText('Processed', { exact: true })).toBeVisible();
    expect(requested).toEqual(['query', 'sitemaps']);

    const input = panel.getByRole('textbox', { name: 'Public page URL' });
    await input.fill('https://other.example/jobs');
    await panel.getByRole('button', { name: 'Inspect URL' }).click();
    await expect(input).toHaveAttribute('aria-invalid', 'true');
    await expect(panel.getByText('Enter a public HTTPS URL for this site.', { exact: true })).toBeVisible();
    await input.fill(url);
    await panel.getByRole('button', { name: 'Inspect URL' }).click();
    await expect(panel.getByText('Submitted and indexed', { exact: true })).toBeVisible();
    expect(inspected).toBe(url);
    expect(await horizontalOverflow(page)).toBe(0);
    expect((await new AxeBuilder({ page }).include('[role="tabpanel"]:not([hidden])').analyze()).violations).toEqual([]);
    await page.setViewportSize({ width: 1440, height: 900 });
    await expect(panel.getByRole('table', { name: 'Google Search Console · Sitemaps' })).toBeVisible();
    expect(await horizontalOverflow(page)).toBe(0);
});
