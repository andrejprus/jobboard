import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';

const browserBundle = readFileSync(new URL('./web-vitals.iife.js', import.meta.resolve('web-vitals')), 'utf8');
const metricNames = ['CLS', 'INP', 'LCP'];

async function observeVitals(page) {
    await page.addInitScript({
        content: `${browserBundle}
            const recordedVitals = Object.create(null);
            const recordVital = ({ name, value }) => { recordedVitals[name] = value; };
            globalThis.jobBoardLabVitals = recordedVitals;
            webVitals.onCLS(recordVital, { reportAllChanges: true });
            webVitals.onINP(recordVital, { reportAllChanges: true });
            webVitals.onLCP(recordVital, { reportAllChanges: true });`,
    });
}

async function measureAfterMenuInteraction(page) {
    const open = page.getByRole('button', { name: 'Open main menu' });
    await open.click();
    await expect(page.getByRole('dialog', { name: 'Main menu' })).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(open).toBeFocused();
    const readMetrics = () => page.evaluate(() => globalThis.jobBoardLabVitals);
    await expect.poll(async () => Object.keys(await readMetrics()).sort()).toEqual(metricNames);
    return readMetrics();
}

for (const route of ['/', '/jobs', '/jobs/:slug']) {
    test(`measures public browser vitals at ${route}`, { tag: '@browser-vitals' }, async ({ page, request }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await observeVitals(page);

        let path = route;
        if (route === '/jobs/:slug') {
            const response = await request.get('/api/v1/public/jobs?per_page=1');
            expect(response.ok()).toBe(true);
            path = '/jobs/' + encodeURIComponent((await response.json()).data[0].slug);
        }
        await page.goto(path);
        await expect(page.getByRole('main')).toBeVisible();
        await expect(page.locator('main h1')).toBeVisible();
        if (route !== '/jobs/:slug') await expect(page.getByTestId('job-card').first()).toBeVisible();

        const metrics = await measureAfterMenuInteraction(page);
        for (const name of metricNames) {
            expect(Number.isFinite(metrics[name])).toBe(true);
            expect(metrics[name]).toBeGreaterThanOrEqual(0);
        }

        const resources = await page.evaluate(() => {
            const entries = performance.getEntriesByType('resource').map((entry) => ({
                path: new URL(entry.name).pathname,
                transferred: entry.transferSize,
                decoded: entry.decodedBodySize,
            }));
            const javascript = entries.filter(({ path }) => path.endsWith('.js'));
            const css = entries.filter(({ path }) => path.endsWith('.css'));
            const api = entries.filter(({ path }) => path.startsWith('/api/'));
            const decoded = (files) => files.reduce((total, entry) => total + entry.decoded, 0);
            const navigation = performance.getEntriesByType('navigation')[0];
            return {
                requests: entries.length + 1,
                apiRequests: api.length,
                javascript: { bytes: decoded(javascript), files: javascript.map(({ path }) => path.split('/').pop()) },
                css: { bytes: decoded(css), requests: css.length },
                transfer: entries.reduce((total, entry) => total + entry.transferred, navigation.transferSize),
                domElements: document.querySelectorAll('*').length,
            };
        });
        console.log(JSON.stringify({ kind: 'lab', path: route, viewport: page.viewportSize(), metrics, resources }));
        expect(resources.domElements).toBeGreaterThan(0);
        expect(resources.javascript.files).toContainEqual(expect.stringMatching(/\.js$/u));
        for (const value of [resources.transfer, resources.apiRequests, resources.requests, resources.css.bytes, resources.javascript.bytes]) {
            expect(Number.isFinite(value)).toBe(true);
            expect(value).toBeGreaterThanOrEqual(0);
        }
        expect(
            resources.javascript.files.filter((name) =>
                /(?:chatApi|employer-|candidateWorkspace|EmployerLayout|AdminLayout|ResumeBuilder|ResumePreview|UiChart|ChatView|FormRichTextEditor)/u.test(
                    name,
                ),
            ),
        ).toEqual([]);
        console.log('BROWSER VITALS VERIFIED');
    });
}

for (const [path, endpoint] of [
    ['/', /\/api\/v1\/public\/home(?:\?|$)/u],
    ['/jobs', /\/api\/jobs\?/u],
]) {
    test(
        `measures layout changes while waiting for vacancy results at ${path}`,
        { tag: '@browser-vitals' },
        async ({ page }) => {
            const responseDelay = 200;
            await page.setViewportSize({ width: 390, height: 844 });
            await observeVitals(page);
            await page.route(endpoint, async (route) => {
                await new Promise((resolve) => setTimeout(resolve, responseDelay));
                await route.continue();
            });
            await page.goto(path);
            await expect(page.getByText('Loading jobs...', { exact: true })).toBeVisible();
            await expect(page.getByTestId('job-card').first()).toBeVisible();
            const metrics = await measureAfterMenuInteraction(page);
            expect(Number.isFinite(metrics.CLS)).toBe(true);
            console.log(JSON.stringify({ kind: 'lab', path, viewport: page.viewportSize(), responseDelay, metrics }));
        },
    );
}

test(
    'a vacancy waits for its published sections before rendering the detail',
    { tag: '@browser-vitals' },
    async ({ page, request }) => {
        const listing = await request.get('/api/v1/public/jobs?per_page=1');
        expect(listing.ok()).toBe(true);
        const [job] = (await listing.json()).data;
        const slug = encodeURIComponent(job.slug);
        const releaseSections = Promise.withResolvers();
        await page.setViewportSize({ width: 390, height: 844 });
        await observeVitals(page);
        await page.route('**/api/v1/config/pages/job-details', async (route) => {
            await releaseSections.promise;
            await route.continue();
        });

        const detail = page.waitForResponse((response) => new URL(response.url()).pathname === `/api/jobs/${slug}`);
        await page.goto(`/jobs/${slug}`);
        try {
            await (await detail).finished();
            await page.evaluate(
                () => new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve))),
            );
            await expect(page.getByTestId('loading')).toBeVisible();
        } finally {
            releaseSections.resolve();
        }

        await expect(page.getByRole('main').getByRole('heading', { name: job.title, exact: true })).toBeVisible();
        const metrics = await measureAfterMenuInteraction(page);
        expect(Number.isFinite(metrics.CLS)).toBe(true);
        console.log(JSON.stringify({ kind: 'lab', path: '/jobs/:slug', metrics }));
    },
);
