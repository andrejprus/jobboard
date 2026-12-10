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

for (const path of ['/', '/jobs']) {
    test(`measures public browser vitals at ${path}`, { tag: '@browser-vitals' }, async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await observeVitals(page);

        await page.goto(path);
        await expect(page.locator('main h1')).toBeVisible();

        const metrics = await measureAfterMenuInteraction(page);
        for (const name of metricNames) {
            expect(Number.isFinite(metrics[name])).toBe(true);
            expect(metrics[name]).toBeGreaterThanOrEqual(0);
        }

        console.log(JSON.stringify({ kind: 'lab', path, viewport: page.viewportSize(), metrics }));
        console.log('BROWSER VITALS VERIFIED');
    });
}

for (const [path, endpoint] of [
    ['/', /\/api\/v1\/public\/home(?:\?|$)/u],
    ['/jobs', /\/api\/jobs\?/u],
]) {
    test(
        `slow first vacancy results keep the layout stable at ${path}`,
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
            expect(metrics.CLS).toBeLessThanOrEqual(0.1);
            console.log(JSON.stringify({ kind: 'lab', path, viewport: page.viewportSize(), responseDelay, metrics }));
        },
    );
}
