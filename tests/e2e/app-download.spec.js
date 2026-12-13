import { expect, test } from '@playwright/test';

test('mobile app page explains live updates and footer links include icons at common viewport sizes', async ({ page }) => {
    for (const width of [320, 360, 390, 768, 1024, 1440]) {
        await page.setViewportSize({ width, height: 900 });
        await page.goto('/mobile-app');

        const main = page.getByRole('main');
        await expect(main.getByRole('heading', { level: 1, name: 'Portal Fixture on Android' })).toBeVisible();
        await expect(main.getByText(/changes to the website appear in the app/u)).toBeVisible();
        await expect(main.getByRole('heading', { name: 'Search for jobs' })).toBeVisible();
        const release = page.locator('meta[name="android-release"]');
        await expect(main).not.toContainText(/sha[- ]?256|[0-9a-f]{64}/iu);
        if (await release.count()) {
            await expect(release).not.toHaveAttribute('data-sha256');
            const link = main.getByRole('link', { name: 'Download APK', exact: true });
            await expect(link).toHaveAttribute('href', '/mobile-app/download');
            await expect(link).toHaveAttribute('download', /^JobBoard-[1-9]\d*\.\d\.apk$/u);
            if (width === 390) {
                const [file] = await Promise.all([page.waitForEvent('download'), link.click()]);
                expect(await file.failure()).toBeNull();
                const { createHash } = await import('node:crypto');
                const hash = createHash('sha256');
                for await (const chunk of await file.createReadStream()) hash.update(chunk);
                const { readFile } = await import('node:fs/promises');
                const manifest = JSON.parse(await readFile(new URL('../../resources/android/release.json', import.meta.url), 'utf8'));
                expect(hash.digest('hex')).toBe(manifest.sha256);
            }
        } else {
            await expect(main.getByRole('status')).toContainText('APK is being prepared');
            await expect(main.locator('a[download]')).toHaveCount(0);
        }
        await expect(page.locator('body')).toHaveJSProperty('scrollWidth', width);

        const links = page.locator('.site-footer nav a');
        await expect(links.first()).toBeAttached();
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
