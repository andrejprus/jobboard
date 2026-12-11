import { expect, test } from '@playwright/test';
import { horizontalOverflow, signIn } from './helpers';

test('loads the catalog on demand and applies a configured Tabler icon to the public navigation', async ({ page }) => {
    const fails = [];
    const catalogLoads = [];
    page.on('pageerror', (error) => fails.push(error.message));
    page.on('request', (request) => {
        if (/catalog\.generated|tabler-icon-(?:bucket|loader|catalog)/.test(request.url())) catalogLoads.push(request.url());
    });
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/');
    const home = page.getByRole('banner').getByRole('link', { name: 'Home', exact: true });
    await expect(home.locator('svg.tabler-icon-home')).toBeVisible();
    expect(catalogLoads).toEqual([]);
    await signIn(page, 'admin', '/admin/settings');
    const choose = page.getByRole('button', { name: 'Choose icon · Home', exact: true });
    await expect(choose).toBeVisible();
    await choose.click();
    const dialog = page.getByRole('dialog');
    await dialog.getByLabel('Search icons').fill('acorn');
    await dialog.getByRole('radio', { name: 'Acorn', exact: true }).check();
    await dialog.getByRole('button', { name: 'Use icon' }).click();
    expect(catalogLoads.some((url) => /tabler-icon-bucket/.test(url))).toBe(true);
    await page.getByRole('button', { name: 'Save settings', exact: true }).click();
    await expect(page.getByRole('status')).toContainText('Settings saved');
    await page.goto('/');
    await expect(home.locator('svg.tabler-icon-acorn')).toHaveAttribute('aria-hidden', 'true');
    await page.setViewportSize({ width: 390, height: 844 });
    await expect.poll(() => horizontalOverflow(page)).toBe(0);
    await page.getByRole('button', { name: 'Open main menu' }).click();
    await expect(page.getByRole('dialog', { name: 'Main menu' }).getByRole('link', { name: 'Home', exact: true })
        .locator('svg.tabler-icon-acorn')).toBeVisible();
    await page.goto('/admin/settings');
    await choose.click();
    await dialog.getByRole('button', { name: 'Use default', exact: true }).click();
    await page.getByRole('button', { name: 'Save settings', exact: true }).click();
    await expect(page.getByRole('status')).toContainText('Settings saved');
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/');
    await expect(home.locator('svg.tabler-icon-home')).toBeVisible();
    expect(fails).toEqual([]);
});
