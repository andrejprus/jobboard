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
        for (const value of [
            resources.transfer,
            resources.apiRequests,
            resources.requests,
            resources.css.bytes,
            resources.javascript.bytes,
        ]) {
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

async function largeRegion(browser, baseURL) {
    const page = await browser.newPage({ baseURL, javaScriptEnabled: false });
    try {
        await page.goto('/job-locations?lang=en');
        await page.getByRole('link', { name: 'Lithuania', exact: true }).click();
        const href = await page
            .locator('main a[href^="/job-locations/regions/"]')
            .filter({ hasText: 'Vilnius County' })
            .first()
            .getAttribute('href');
        expect(href).toMatch(/^\/job-locations\/regions\/\d+/u);
        return href;
    } finally {
        await page.close();
    }
}

for (const path of ['/job-locations', '/job-locations/regions/:id', '/faq', '/privacy']) {
    test(
        `compares initial and repeated navigation at ${path}`,
        { tag: '@browser-vitals' },
        async ({ page, browser, baseURL }) => {
            const url = path.includes(':id') ? await largeRegion(browser, baseURL) : path;
            await page.setViewportSize({ width: 390, height: 844 });
            await observeVitals(page);
            for (const visit of ['first', 'repeat']) {
                const response = await page.goto(url);
                expect(response.status()).toBe(200);
                await expect(page.getByTestId('site-header')).toBeVisible();
                const main = page.locator('main#main');
                await expect(main.locator('h1')).toBeVisible();
                if (path === '/faq') {
                    const initial = await page.evaluate(
                        (html) => {
                            const doc = new DOMParser().parseFromString(html, 'text/html');
                            return {
                                title: doc.querySelector('main h1').textContent.trim(),
                                questions: [...doc.querySelectorAll('main h3')].map((node) => node.textContent.trim()),
                            };
                        },
                        await response.text(),
                    );
                    await expect(main.locator('h1')).toHaveText(initial.title);
                    if (initial.questions.length) {
                        await expect(main.locator('.faq-accordion .ui-accordion-label')).toHaveText(initial.questions);
                    } else {
                        await expect(main.locator('.rich-text')).toHaveText(
                            'Find answers about finding and applying for jobs.',
                        );
                    }
                } else if (path === '/privacy') await expect(main.locator('.policy-contents')).toBeVisible();
                else {
                    const links = main.locator('.discovery-branch[href^="/job-locations/"]');
                    await expect(links.first()).toBeVisible();
                    const html = await response.text();
                    const branch = path.includes(':id') ? 'cities' : 'countries';
                    const expected = await page.evaluate(
                        ({ html, branch }) => {
                            const content = new DOMParser().parseFromString(html, 'text/html');
                            return [...content.querySelectorAll(`main a[href^="/job-locations/${branch}/"]`)].map((a) =>
                                a.getAttribute('href'),
                            );
                        },
                        { html, branch },
                    );
                    if (branch === 'cities' && process.env.JOBBOARD_E2E_LARGE_REGION)
                        expect(expected).toHaveLength(1025);
                    expect(await links.evaluateAll((items) => items.map((item) => item.getAttribute('href')))).toEqual(
                        expected,
                    );
                    await expect(links.locator('.ui-country-flag')).toHaveCount(expected.length);
                    await expect(main.locator('.ui-pagination')).toHaveCount(0);
                }
                const metrics = await measureAfterMenuInteraction(page);
                for (const name of metricNames) expect(Number.isFinite(metrics[name])).toBe(true);
                const resources = await page.evaluate(() => {
                    const navigation = performance.getEntriesByType('navigation')[0];
                    const requests = performance.getEntriesByType('resource');
                    return {
                        ttfb: navigation.responseStart,
                        requests: requests.length + 1,
                        transfer: requests.reduce(
                            (sum, resource) => sum + resource.transferSize,
                            navigation.transferSize,
                        ),
                        api: requests.filter((resource) => new URL(resource.name).pathname.startsWith('/api/')).length,
                    };
                });
                console.log(JSON.stringify({ kind: 'comparison', path, visit, metrics, resources }));
            }
        },
    );
}

test(
    'measures a search, application of a filter and return from a vacancy',
    { tag: '@browser-vitals' },
    async ({ page }) => {
        await page.setViewportSize({ width: 1440, height: 900 });
        await page.goto('/jobs');
        await expect(page.getByTestId('job-card').first()).toBeVisible();
        const keyword = 'Platform Engineer E2E';
        const result = page.getByRole('link', { name: keyword, exact: true }).first();
        const filters = page.getByRole('complementary', { name: 'Search filters', exact: true });
        const timings = {};
        let start = performance.now();
        const waitForSearch = (mode) =>
            page.waitForResponse((response) => {
                const url = new URL(response.url());
                return (
                    url.pathname === '/api/jobs' &&
                    url.searchParams.get('q') === keyword &&
                    url.searchParams.get('work_mode') === mode
                );
            });
        const search = waitForSearch(null);
        await page.locator('input[name=q][role=combobox]').first().fill(keyword);
        expect((await search).ok()).toBe(true);
        await expect(result).toBeVisible();
        timings.search = performance.now() - start;
        await filters.getByRole('button', { name: 'Vacancy details', exact: true }).click();
        await filters.getByLabel('Work format', { exact: true }).selectOption('hybrid');
        start = performance.now();
        const apply = waitForSearch('hybrid');
        await filters.getByRole('button', { name: 'Apply filters' }).click();
        expect((await apply).ok()).toBe(true);
        await expect(result).toBeVisible();
        timings.apply = performance.now() - start;
        const url = page.url();
        await result.click();
        await expect(page.locator('main h1')).toContainText(keyword);
        start = performance.now();
        await page.goBack();
        await expect(page).toHaveURL(url);
        await expect(result).toBeVisible();
        await expect(page.locator('input[name=q][role=combobox]').first()).toHaveValue(keyword);
        timings.back = performance.now() - start;
        console.log(JSON.stringify({ kind: 'search', timings }));
    },
);
