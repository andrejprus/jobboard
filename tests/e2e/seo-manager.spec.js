import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { horizontalOverflow, sessionHeaders, signIn } from './helpers';

const route = '/admin/seo';
const api = '/api/v1/admin/seo';
const viewports = [
    [320, 568], [360, 800], [390, 844], [430, 932], [768, 1024],
    [1024, 768], [1280, 800], [1440, 900], [1920, 1080], [2560, 1440],
];

async function add(page, tab) {
    await page.getByRole('tab', { name: tab, exact: true }).click();
    await page.getByRole('tabpanel', { name: tab }).getByRole('button', { name: 'Add entry' }).click();
    return page.getByRole('dialog', { name: tab });
}

async function save(editor) {
    await editor.getByRole('button', { name: 'Save settings', exact: true }).click();
    await expect(editor.getByRole('status')).toContainText('SEO changes saved.');
}

test('previews metadata, publishes an approved landing and records administrator changes', async ({ page }, testInfo) => {
    await page.setViewportSize({ width: 320, height: 900 });
    await signIn(page, 'admin', route);
    await expect(page.getByRole('heading', { level: 1, name: 'SEO management' })).toBeVisible();
    await expect(page.getByText('No technical audit has been saved yet.')).toBeVisible();
    await page.route(`**${api}/dashboard`, (request) => request.fulfill({ json: {
        data: { audit: { observed_at: '2026-12-10T12:00:00Z', metrics: { sitemap_urls: 3 }, issues: { canonical: 1 } }, queue: { pending: 0, failed: 0 } },
    } }));
    await page.getByRole('tab', { name: 'Audit log', exact: true }).click();
    await page.getByRole('tab', { name: 'Overview', exact: true }).click();
    const auditFilter = page.waitForRequest((request) => new URL(request.url()).searchParams.get('check') === 'canonical');
    await page.getByRole('button', { name: 'Canonical URL · 1' }).click();
    await auditFilter;
    await expect(page.getByRole('tabpanel', { name: 'Audit log' }).getByRole('heading', { name: 'Audit log' })).toBeFocused();
    const metadata = await add(page, 'Metadata');
    await metadata.getByRole('combobox', { name: 'Content language' }).selectOption('en');
    await metadata.getByRole('textbox', { name: 'Page path', exact: true }).fill('/jobs');
    await metadata.getByRole('textbox', { name: 'Page title', exact: true }).fill('Open engineering roles');
    await metadata.getByRole('textbox', { name: 'Search description', exact: true }).fill('Compare current engineering jobs and apply through Portal Fixture.');
    await metadata.getByRole('button', { name: 'Preview', exact: true }).click();
    await expect(metadata.getByRole('heading', { name: 'Preview' })).toBeVisible();
    await expect(metadata.getByText('Open engineering roles', { exact: true })).toBeVisible();
    const uncommitted = await page.request.get(`${api}/metadata?locale=en`, { headers: sessionHeaders(page) });
    expect((await uncommitted.json()).data.find(({ path }) => path === '/jobs')).toBeUndefined();
    expect((await new AxeBuilder({ page }).include('dialog').analyze()).violations).toEqual([]);
    expect(await horizontalOverflow(page)).toBe(0);
    await save(metadata);
    await metadata.getByRole('button', { name: 'Close', exact: true }).click();
    const response = await page.request.get('/jobs?lang=en');
    expect(response.status()).toBe(200);
    expect(await response.text()).toContain('<title>Open engineering roles</title>');

    const landing = await add(page, 'Landing pages');
    await landing.getByRole('combobox', { name: 'Content language' }).selectOption('en');
    await landing.getByRole('textbox', { name: 'URL slug' }).fill('editorial-engineering');
    await landing.getByRole('textbox', { name: 'Page title', exact: true }).fill('Editorial engineering jobs');
    await landing.getByRole('textbox', { name: 'Introductory summary' }).fill('Find engineering work in platform development and infrastructure.');
    await landing.getByRole('textbox', { name: 'Page content' }).fill(
        'Compare responsibilities, location and working arrangements for engineering roles. Follow the filtered search for current vacancies and the application instructions provided by each employer.',
    );
    await landing.getByRole('textbox', { name: 'Filtered jobs URL' }).fill('/jobs?q=engineer');
    await landing.getByRole('checkbox', { name: 'Allow landing indexing' }).check();
    await save(landing);
    expect((await page.request.get('/landing/editorial-engineering?lang=en')).status()).toBe(404);
    await landing.getByRole('button', { name: 'Publish', exact: true }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Publish', exact: true }).click();
    await expect(landing.getByRole('button', { name: 'Unpublish' })).toBeVisible();
    const published = await page.request.get('/landing/editorial-engineering?lang=en');
    expect(published.status(), await published.text()).toBe(200);
    expect(await published.text()).toContain('Editorial engineering jobs');
    await landing.getByRole('button', { name: 'Close', exact: true }).click();

    const redirect = await add(page, 'Redirects');
    await redirect.getByRole('textbox', { name: 'Old path' }).fill('/jobs/legacy-engineering');
    await redirect.getByRole('textbox', { name: 'Destination path' }).fill('/jobs');
    await redirect.getByRole('checkbox', { name: 'Enable redirect' }).check();
    await save(redirect);
    const forwarded = await page.request.get('/jobs/legacy-engineering', { maxRedirects: 0 });
    expect(forwarded.status()).toBe(301);
    expect(new URL(forwarded.headers().location, forwarded.url()).pathname).toBe('/jobs');
    await redirect.getByRole('button', { name: 'Close', exact: true }).click();

    await page.getByRole('tab', { name: 'Change history', exact: true }).click();
    const log = page.getByRole('tabpanel', { name: 'Change history', exact: true });
    await log.getByText('Published · Landing pages', { exact: true }).click();
    await expect(log.getByText('Published', { exact: true })).toBeVisible();
    await page.getByRole('tab', { name: 'Indexing queue', exact: true }).click();
    await expect(page.getByText('Daily submission quota')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Process next request' })).toBeDisabled();
    const refresh = page.waitForResponse((response) => new URL(response.url()).pathname === `${api}/indexing/providers/refresh`);
    await page.getByRole('button', { name: 'Refresh provider reports' }).click();
    const providers = await refresh;
    expect(providers.ok()).toBe(true);
    expect((await providers.json()).data.google_search_console.status).toBe('not_configured');
    await expect(page.getByText('Not configured', { exact: true })).toHaveCount(2);
    if (testInfo.project.name === 'chromium') {
        for (const [width, height] of viewports) {
            await page.setViewportSize({ width, height });
            expect(await horizontalOverflow(page), `SEO management at ${width} px`).toBe(0);
            if ([320, 768, 1440].includes(width)) {
                await page.evaluate(() => window.scrollTo(0, 0));
                await page.screenshot({ path: testInfo.outputPath(`seo-management-${width}.png`) });
            }
        }
    }
});
