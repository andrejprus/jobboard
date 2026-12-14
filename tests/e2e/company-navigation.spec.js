import { expect, test } from '@playwright/test';
import { signIn } from './helpers';

for (const start of ['/employer', '/jobs']) {
    test('employer can click Companies while company permissions arrive from ' + start, async ({ page }) => {
        await page.setViewportSize({ width: 1440, height: 900 });
        const held = Promise.withResolvers();
        const ready = Promise.withResolvers();
        await page.route('**/api/v1/employer/companies*', async route => {
            const response = await route.fetch();
            ready.resolve();
            await held.promise;
            await route.fulfill({ response });
        });
        const menu = page.locator('.public-navigation-tabs');
        const companies = menu.locator('a[href="/companies"]');
        const search = menu.locator('a[href^="/employer/candidate-search"]');
        try {
            await signIn(page, 'employer', start);
            await ready.promise;
            await expect(companies).toBeVisible();
            await expect(search).toHaveCount(0);
            await page.evaluate(() => document.fonts.ready);
            const before = await companies.boundingBox();
            await page.mouse.move(before.x + before.width - 10, before.y + before.height / 2);
            await page.mouse.down();
            held.resolve();
            await expect(search).toBeVisible();
            const after = await companies.boundingBox();
            expect(after.x).toBeCloseTo(before.x, 0);
            expect(after.width).toBeCloseTo(before.width, 0);
            await page.mouse.up();
            await expect(page).toHaveURL('/companies');
            await expect(page.getByTestId('company-directory-card').first()).toBeVisible();
            const repeats = [];
            page.on('request', request => {
                if (new URL(request.url()).pathname === '/api/v1/public/companies') repeats.push(request.url());
            });
            await page.reload();
            await expect(page.getByTestId('company-directory-card').first()).toBeVisible();
            expect(repeats).toEqual([]);
        } finally {
            held.resolve();
        }
    });
}
