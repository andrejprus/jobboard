import { expect, test } from '@playwright/test';

test('mobile app page explains live updates and footer links include icons at common viewport sizes', async ({ page }) => {
    for (const width of [320, 360, 390, 768, 1024, 1440]) {
        await page.setViewportSize({ width, height: 900 });
        await page.goto('/mobile-app');

        const main = page.getByRole('main');
        await expect(main.getByRole('heading', { level: 1, name: 'Portal Fixture on Android' })).toBeVisible();
        await expect(main.getByText(/changes to the website appear in the app/u)).toBeVisible();
        await expect(main.getByRole('heading', { name: 'Find work that fits your life' })).toBeVisible();
        await expect(main.getByRole('button', { name: 'APK is being prepared' })).toBeVisible();
        await expect(page.locator('body')).toHaveJSProperty('scrollWidth', width);

        const links = page.locator('.site-footer nav a');
        expect(await links.count()).toBeGreaterThan(0);
        for (const link of await links.all()) {
            await expect(link.locator('.ui-icon')).toHaveCount(1);
        }
    }
});

test('mobile app footer entry navigates to the app page without removing existing links', async ({ page }) => {
    await page.goto('/');
    const footer = page.locator('.site-footer');
    const oldLink = footer.getByRole('link', { name: 'Find jobs' });
    await expect(oldLink).toBeVisible();
    await footer.getByRole('link', { name: 'Get the mobile app' }).click();
    await expect(page).toHaveURL('/mobile-app');
    await expect(page.getByRole('main').getByRole('heading', { level: 1, name: 'Portal Fixture on Android' })).toBeVisible();
});
