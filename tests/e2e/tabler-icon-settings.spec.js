import { expect, test } from '@playwright/test';
import { horizontalOverflow, signIn } from './helpers';

test('loads Lucide on demand, finds a legacy alias, and saves and restores a public navigation icon', async ({ page }) => {
    const fails = [];
    const catalogLoads = [];
    page.on('pageerror', (error) => fails.push(error.message));
    page.on('request', (request) => {
        if (/catalog\.generated|lucide-icon-(?:bucket|loader|catalog|aliases)|icon_names/.test(request.url())) catalogLoads.push(request.url());
    });
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/');
    const home = page.getByRole('banner').getByRole('link', { name: 'Home', exact: true });
    await expect(home.locator('svg.lucide-house')).toBeVisible();
    expect(catalogLoads).toEqual([]);
    await signIn(page, 'admin', '/admin/settings');
    const choose = page.getByRole('button', { name: 'Choose icon · Home', exact: true });
    await expect(choose).toBeVisible();
    await choose.press('Enter');
    const dialog = page.getByRole('dialog');
    await dialog.getByLabel('Search icons').fill('tabler:acorn');
    const choice = dialog.getByRole('radio', { name: 'Nut', exact: true });
    await choice.press('Space');
    await expect(choice).toBeChecked();
    await expect(choice.locator('..')).toHaveCSS('outline-style', 'solid');
    await expect(choice.locator('..').locator('svg.lucide-nut')).toHaveAttribute('aria-hidden', 'true');
    await expect(choice.locator('..').locator('[title]')).toHaveAttribute('title', /Nut,.*Food.*Outline/);
    await dialog.getByRole('button', { name: 'Use icon' }).click();
    for (const part of ['lucide-icon-bucket', 'lucide-icon-catalog', 'icon_names']) {
        expect(catalogLoads.some((url) => url.includes(part))).toBe(true);
    }
    await page.getByRole('button', { name: 'Save settings', exact: true }).click();
    await expect(page.getByRole('status')).toContainText('Settings saved');
    await page.goto('/');
    await expect(home.locator('svg.lucide-nut')).toHaveAttribute('aria-hidden', 'true');
    await page.setViewportSize({ width: 320, height: 740 });
    await expect.poll(() => horizontalOverflow(page)).toBe(0);
    await page.getByRole('button', { name: 'Open main menu' }).click();
    await expect(page.getByRole('dialog', { name: 'Main menu' }).getByRole('link', { name: 'Home', exact: true })
        .locator('svg.lucide-nut')).toBeVisible();
    await page.goto('/admin/settings');
    await choose.click();
    await expect(dialog.locator('[data-test="recent-icons"]')).toContainText('Nut');
    await expect.poll(() => horizontalOverflow(page)).toBe(0);
    await dialog.getByRole('button', { name: 'Use default', exact: true }).click();
    await page.getByRole('button', { name: 'Save settings', exact: true }).click();
    await expect(page.getByRole('status')).toContainText('Settings saved');
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/');
    await expect(home.locator('svg.lucide-house')).toBeVisible();
    expect(fails).toEqual([]);
});
