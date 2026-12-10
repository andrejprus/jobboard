import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';

const browserBundle = readFileSync(new URL('./web-vitals.iife.js', import.meta.resolve('web-vitals')), 'utf8');
const metricNames = ['CLS', 'INP', 'LCP'];

for (const path of ['/', '/jobs']) {
    test(`measures public browser vitals at ${path}`, { tag: '@browser-vitals' }, async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await page.addInitScript({
            content: `${browserBundle}
                const recordedVitals = Object.create(null);
                const recordVital = ({ name, value }) => { recordedVitals[name] = value; };
                globalThis.jobBoardLabVitals = recordedVitals;
                webVitals.onCLS(recordVital, { reportAllChanges: true });
                webVitals.onINP(recordVital, { reportAllChanges: true });
                webVitals.onLCP(recordVital, { reportAllChanges: true });`,
        });

        await page.goto(path);
        await expect(page.locator('main h1')).toBeVisible();
        const open = page.getByRole('button', { name: 'Open main menu' });
        await open.click();
        await expect(page.getByRole('dialog', { name: 'Main menu' })).toBeVisible();
        await page.keyboard.press('Escape');
        await expect(open).toBeFocused();

        const readMetrics = () => page.evaluate(() => globalThis.jobBoardLabVitals);
        await expect.poll(async () => Object.keys(await readMetrics()).sort()).toEqual(metricNames);
        const metrics = await readMetrics();
        for (const name of metricNames) {
            expect(Number.isFinite(metrics[name])).toBe(true);
            expect(metrics[name]).toBeGreaterThanOrEqual(0);
        }

        console.log(JSON.stringify({ kind: 'lab', path, viewport: page.viewportSize(), metrics }));
        console.log('BROWSER VITALS VERIFIED');
    });
}
