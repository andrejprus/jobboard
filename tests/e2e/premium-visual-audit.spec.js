import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { horizontalOverflow, signIn } from './helpers';
import { auditWidths, captureSizes, visualPages } from '../../tools/execution/visual-pages.mjs';

for (const surface of visualPages) {
    test(`visual audit · ${surface.key}`, async ({ page }, testInfo) => {
        const failures = [];
        page.on('pageerror', (issue) => failures.push(issue.message));
        page.on('console', (message) => {
            if (message.text().includes('[Vue warn]')) failures.push(message.text());
        });
        page.on('response', (response) => {
            const path = new URL(response.url()).pathname;
            if (response.status() >= 400 && (path.startsWith('/build/') || path.startsWith('/api/v1/'))) {
                failures.push(`${response.status()} ${path}`);
            }
        });
        await page.setViewportSize({ width: 1440, height: 900 });
        let destination = surface.path;
        if (destination.includes(':slug')) {
            const fixture = await page.request.get('/api/v1/public/jobs?q=Platform%20Engineer%20E2E');
            expect(fixture.ok()).toBe(true);
            const { data: [job] } = await fixture.json();
            expect(job?.slug).toBeTruthy();
            destination = destination.replace(':slug', job.slug);
        }
        if (surface.account) await signIn(page, surface.account, destination);
        else expect((await page.goto(destination)).ok()).toBe(true);

        const main = page.getByRole('main');
        await expect(main.getByRole('heading', { level: 1 })).toHaveCount(1);
        await expect(main.getByRole('heading', { level: 1 })).toBeVisible();
        if (surface.ready) await expect(main.locator(surface.ready).first()).toBeVisible();
        await expect(main).not.toContainText(/\b(?:components|jobs|navigation|platform_theme)\.(?:[\w-]+\.)+[\w-]+\b/u);
        await page.evaluate(() => document.fonts.ready);
        for (const width of auditWidths) {
            await page.setViewportSize({ width, height: captureSizes.get(width) ?? 900 });
            await expect.poll(() => horizontalOverflow(page), { message: `${surface.path} at ${width}px` }).toBe(0);
            if (captureSizes.has(width)) {
                await page.screenshot({ path: testInfo.outputPath(`${surface.key}-${width}.png`), animations: 'disabled' });
            }
        }

        await page.setViewportSize({ width: 320, height: 800 });
        const { violations } = await new AxeBuilder({ page }).include('main')
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22a', 'wcag22aa']).analyze();
        expect(violations).toEqual([]);
        const brokenImages = await main.locator('img').evaluateAll((images) => images
            .filter((image) => image.complete && image.currentSrc && image.naturalWidth === 0 && image.getClientRects().length)
            .map((image) => new URL(image.currentSrc).pathname));
        expect(brokenImages).toEqual([]);
        expect(failures).toEqual([]);
    });
}
