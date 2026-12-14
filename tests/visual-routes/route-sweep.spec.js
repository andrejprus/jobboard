import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { writeFile } from 'node:fs/promises';
import manifest from '../../tools/execution/inventories/VISUAL_ROUTES.json' with { type: 'json' };
import { auditWidths, captureSizes } from '../../tools/execution/visual-pages.mjs';
import { currentAccount, horizontalOverflow, sessionHeaders, signIn, waitForContentArrival } from '../e2e/helpers';

const wcag = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22a', 'wcag22aa'];
const accounts = ['guest', 'seeker', 'employer', 'admin'];
const locale = process.env.JOBBOARD_E2E_VISUAL_LOCALE ?? 'en';
const widths = process.env.JOBBOARD_E2E_VISUAL_ALL_WIDTHS === '1' ? auditWidths : [...captureSizes.keys()];

function renderedForms(main) {
    return main.evaluate((root) => {
        const visible = (element) => element.getClientRects().length > 0 && !element.closest('[hidden], [aria-hidden=true]');
        const controls = [...root.querySelectorAll('input:not([type=hidden]), select, textarea, [role=combobox], [contenteditable=true]')]
            .filter(visible)
            .map((field) => ({
                id: field.id || undefined,
                name: field.getAttribute('name') ?? undefined,
                type: field.getAttribute('type') || field.getAttribute('role') || field.localName,
                named: Boolean(field.labels?.length || field.getAttribute('aria-label')?.trim() || field.hasAttribute('aria-labelledby')),
                disabled: field.matches(':disabled, [aria-disabled=true]'),
                readonly: field.matches('[readonly], [aria-readonly=true]'),
                invalid: field.getAttribute('aria-invalid') === 'true',
                populated: ['checkbox', 'radio'].includes(field.type) ? field.checked
                    : Boolean('value' in field ? field.value : field.textContent?.trim()),
            }));
        const actions = [...root.querySelectorAll('[data-input-action]')].filter(visible).map((button) => ({
            code: button.dataset.inputAction,
            named: Boolean(button.getAttribute('aria-label')?.trim()),
            native: button.matches('button[type=button], a[href]'),
            nested: Boolean(button.parentElement?.closest('a, button')),
            width: Math.round(button.getBoundingClientRect().width),
            height: Math.round(button.getBoundingClientRect().height),
        }));
        return { controls, actions };
    });
}

async function responseData(page, path, headers) {
    const response = await page.request.get(path, { headers });
    expect(response.ok(), path).toBe(true);
    return (await response.json()).data;
}

async function prepareAccount(browser, baseURL, account) {
    const context = await browser.newContext({ baseURL });
    try {
        const page = await context.newPage();
        if (account !== 'guest') await signIn(page, account);
        const session = account !== 'guest' ? await context.storageState() : undefined;
        const destinations = {};
        if (account === 'guest') {
            const jobs = await responseData(page, '/api/v1/public/jobs?q=Platform%20Engineer%20E2E');
            const job = jobs.find(({ title }) => title === 'Platform Engineer E2E');
            expect(job?.slug).toBeTruthy();
            const detail = await responseData(page, '/api/jobs/' + job.slug);
            expect(job.category_id).toBeGreaterThan(0);
            expect(detail.form?.location?.city_id).toBeGreaterThan(0);
            await signIn(page, 'seeker');
            const candidate = await currentAccount(page);
            Object.assign(destinations, {
                'job-details': '/jobs/' + job.slug,
                'job-categories-detail': '/job-categories/categories/' + job.category_id,
                'job-locations-detail': '/job-locations/cities/' + detail.form.location.city_id,
                'company-details': '/companies/tech-corp',
                'candidate-public': '/candidates/' + candidate.id,
                'reset-password': '/reset-password/' + 'a'.repeat(64) + '?email=password-recovery%40example.test',
                'not-found': '/visual-audit-missing-route',
            });
        }
        if (account === 'employer') {
            const jobs = await responseData(page, '/api/v1/public/jobs?q=Platform%20Engineer%20E2E');
            const job = jobs.find(({ title }) => title === 'Platform Engineer E2E');
            expect(job?.company?.id, 'The fixture vacancy belongs to the employer company').toBeGreaterThan(0);
            const query = new URLSearchParams({ company_id: job.company.id, job_id: job.id });
            const [record] = await responseData(page, '/api/v1/employer/applications?' + query, sessionHeaders(page));
            const jobPath = '/employer/jobs/' + job.id;
            const companyQuery = '?company_id=' + job.company.id;
            Object.assign(destinations, {
                'employer.jobs.show': jobPath + companyQuery,
                'employer.jobs.edit': jobPath + '/edit' + companyQuery,
                'employer.jobs.matches': jobPath + '/matches' + companyQuery,
                'employer.candidate-detail': record && '/employer/candidates/' + record.candidate.id + companyQuery,
                'employer.applications.show': record && '/employer/applications/' + record.id + companyQuery,
            });
        }
        return { session, destinations };
    } finally {
        await context.close();
    }
}

for (const account of accounts) {
    test.describe(account, () => {
        let session;
        let destinations;
        test.beforeAll(async ({ browser, baseURL }) => {
            ({ session, destinations } = await prepareAccount(browser, baseURL, account));
        });

        for (const route of manifest.routes.filter((entry) => entry.account === account)) {
            test(`${account} · ${route.name}`, async ({ browser, baseURL }, testInfo) => {
                const destination = route.fixture === 'static' ? route.path : destinations[route.fixture];
                expect(destination, `Missing representative fixture for ${route.name}`).toBeTruthy();
                const context = await browser.newContext({ baseURL, locale: 'en-US', storageState: session, serviceWorkers: 'block' });
                try {
                    const page = await context.newPage();
                    if (account === 'guest' && locale !== 'en') {
                        await page.addInitScript((code) => localStorage.setItem('jobboard-locale', code), locale);
                    }
                    const diagnostics = new Set();
                    page.on('pageerror', (error) => diagnostics.add(error.message));
                    page.on('console', (message) => {
                        if (message.text().includes('[Vue warn]')) diagnostics.add(message.text());
                    });
                    page.on('response', (response) => {
                        const path = new URL(response.url()).pathname;
                        if (response.status() >= 400 && (path.startsWith('/build/') || path.startsWith('/api/v1/'))) {
                            diagnostics.add(`${response.status()} ${path}`);
                        }
                    });

                    await page.setViewportSize({ width: 320, height: captureSizes.get(320) });
                    const document = await page.goto(destination);
                    expect(document?.status()).toBe(route.name === 'not-found' ? 404 : 200);
                    const path = new URL(destination, baseURL).pathname;
                    expect(new URL(page.url()).pathname).toBe(path);

                    const main = page.getByRole('main');
                    await expect(main).toHaveCount(1);
                    await expect(main.getByRole('heading', { level: 1 })).toHaveCount(1);
                    await expect(main.getByRole('heading', { level: 1 })).toBeVisible();
                    await expect(page.locator('html')).toHaveAttribute('lang', locale);
                    const keys = new RegExp(`\\b(?:${route.translationGroups.map(RegExp.escape).join('|')})\\.(?:[\\w-]+\\.)+[\\w-]+\\b`, 'u');
                    await expect.soft(main).not.toContainText(keys);
                    await expect.soft(main.locator('a[href=""], a[href^="javascript:"]')).toHaveCount(0);
                    await page.evaluate(() => document.fonts.ready);

                    await page.locator('[data-v-app]').first().waitFor({ state: 'attached' });
                    await page.waitForLoadState('networkidle');
                    await waitForContentArrival(page);
                    const result = await new AxeBuilder({ page }).include('main').withTags(wcag).analyze();
                    expect.soft(result.violations.map(({ id, nodes }) => ({ id, targets: nodes.map(({ target }) => target) }))).toEqual([]);
                    const formAudit = [];
                    for (const width of widths) {
                        const height = captureSizes.get(width) ?? (width < 640 ? 844 : 900);
                        await page.setViewportSize({ width, height });
                        await expect.soft.poll(() => horizontalOverflow(page), { timeout: 1_500, message: `${path} at ${width}px` }).toBe(0);
                        if (captureSizes.has(width)) {
                            const forms = await renderedForms(main);
                            expect.soft(forms.controls.filter((field) => !field.named),
                                `Visible form controls without a label at ${width}px`).toEqual([]);
                            expect.soft(forms.actions.filter((action) => !action.named || !action.native || action.nested),
                                `Invalid input actions at ${width}px`).toEqual([]);
                            formAudit.push({ width, ...forms });
                            await page.screenshot({ path: testInfo.outputPath(width + '.png'), animations: 'disabled' });
                        }
                    }
                    await writeFile(testInfo.outputPath('form-controls.json'), JSON.stringify({ route: route.name, locale, checks: formAudit }, null, 2));
                    const brokenImages = await main.locator('img').evaluateAll((images) => images
                        .filter((image) => image.complete && image.currentSrc && image.naturalWidth === 0 && image.getClientRects().length)
                        .map((image) => new URL(image.currentSrc).pathname));
                    expect.soft(brokenImages).toEqual([]);
                    expect([...diagnostics]).toEqual([]);
                } finally {
                    await context.close();
                }
            });
        }
    });
}
