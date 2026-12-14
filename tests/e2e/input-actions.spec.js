import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import { pageAddress } from './page-address';

test('input actions clear vacancy search and update results and the URL', async ({ page }, testInfo) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/jobs?q=Platform%20Engineer%20E2E');
    const search = page.getByRole('search').locator('input[name="q"]');
    await expect(search).toHaveValue('Platform Engineer E2E');
    await expect(page.getByTestId('job-card').first()).toBeVisible();
    const action = page.getByRole('search').getByRole('button', { name: 'Clear field' });
    await action.focus();
    const tooltip = page.getByRole('tooltip').filter({ hasText: 'Clear field' });
    await expect(tooltip).toBeVisible();
    const bounds = await tooltip.boundingBox();
    expect(bounds.x).toBeGreaterThanOrEqual(0);
    expect(bounds.x + bounds.width).toBeLessThanOrEqual(390);
    await page.screenshot({ path: testInfo.outputPath('search-390.png') });
    await action.press('Space');
    await expect(search).toHaveValue('');
    await expect(search).toBeFocused();
    await expect.poll(() => pageAddress(page.url()).searchParams.has('q')).toBe(false);
    await expect(page.getByTestId('job-card').first()).toBeVisible();
});

test('form controls reveal a password from the keyboard without submitting or modifying it', async ({ page }, testInfo) => {
    await page.setViewportSize({ width: 320, height: 720 });
    const posts = [];
    page.on('request', (request) => { if (request.method() === 'POST') posts.push(request.url()); });
    await page.goto('/login');
    const password = page.locator('#password');
    await expect(password).toHaveAccessibleName('Password');
    await password.fill('a synthetic value only');
    const reveal = page.getByRole('button', { name: 'Show password' });
    await reveal.press('Enter');
    await expect(password).toHaveAttribute('type', 'text');
    await expect(password).toHaveValue('a synthetic value only');
    const conceal = page.getByRole('button', { name: 'Hide password' });
    await expect(conceal).toBeFocused();
    await conceal.press('Space');
    await expect(password).toHaveAttribute('type', 'password');
    await expect(password).toHaveValue('a synthetic value only');
    await expect(reveal).toHaveAttribute('type', 'button');
    expect(posts).toEqual([]);
    await page.screenshot({ path: testInfo.outputPath('password-320.png') });
});

const readJson = (relativePath) => JSON.parse(readFileSync(new URL(relativePath, import.meta.url), 'utf8'));
const { locales } = readJson('../../database/data/system/locales.json');

for (const locale of Object.keys(locales)) {
    test(`input actions and tooltips use the active ${locale} catalog`, { tag: '@public-locale-sweep' }, async ({ page }) => {
        const messages = readJson(`../../resources/js/localization/locales/${locale}.json`);
        const clearLabel = messages['components.clearField'];
        await page.setViewportSize({ width: 320, height: 720 });
        await page.addInitScript((code) => localStorage.setItem('jobboard-locale', code), locale);
        await page.goto('/jobs?q=Laravel');
        await expect(page.locator('html')).toHaveAttribute('lang', locale);
        const searchForm = page.getByRole('search');
        const search = searchForm.locator('input[name="q"]');
        const clear = searchForm.getByRole('button', { name: clearLabel, exact: true });
        await clear.focus();
        const tooltip = page.getByRole('tooltip').filter({ hasText: clearLabel });
        await expect(tooltip).toBeVisible();
        const bounds = await tooltip.boundingBox();
        expect(bounds.x).toBeGreaterThanOrEqual(0);
        expect(bounds.x + bounds.width).toBeLessThanOrEqual(320);
        await clear.press('Enter');
        await expect(search).toHaveValue('');
        await expect(search).toBeFocused();
    });
}
