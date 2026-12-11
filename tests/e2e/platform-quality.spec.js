import { expect, test } from '@playwright/test';
import { horizontalOverflow, selectInterfaceLanguage, sessionHeaders, signIn } from './helpers';

test('administrator opens the missing dataset keys and follows the settings link', async ({ page }, testInfo) => {
    await page.setViewportSize({ width: 320, height: 900 });
    await signIn(page, 'admin', '/admin/platform-quality');
    await expect(page.getByRole('heading', { level: 1, name: 'Platform quality' })).toBeVisible();
    await expect(page.getByText('No saved quality report is available.')).toBeVisible();

    const refresh = page.waitForResponse('**/api/v1/admin/platform-quality');
    await page.getByRole('button', { name: 'Refresh data' }).click();
    expect((await refresh).status()).toBe(200);
    const settings = page.getByRole('listitem').filter({ has: page.getByRole('heading', { name: 'Platform settings', exact: true }) });
    await settings.getByText('Missing records (1)', { exact: true }).click();
    await expect(settings.getByText('ui_home_companies', { exact: true })).toBeVisible();
    expect(await horizontalOverflow(page)).toBe(0);
    await page.screenshot({ path: testInfo.outputPath('platform-quality-mobile.png'), fullPage: true });

    await settings.getByRole('link').click();
    await expect(page).toHaveURL(/\/admin\/settings$/u);
});

test('the candidate session cannot read the quality dashboard API', async ({ page }) => {
    await signIn(page, 'seeker');
    const response = await page.request.get('/api/v1/admin/platform-quality', { headers: sessionHeaders(page) });
    expect(response.status()).toBe(403);
});

test('the quality dashboard renders every active interface language on a phone', async ({ page }) => {
    test.setTimeout(90_000);
    await page.setViewportSize({ width: 320, height: 900 });
    await signIn(page, 'admin', '/admin/platform-quality');
    const catalog = await page.request.get('/api/v1/public/languages');
    expect(catalog.ok()).toBe(true);
    const { data: languages } = await catalog.json();
    expect(languages.length).toBeGreaterThanOrEqual(12);
    const switcher = page.getByRole('banner').getByTestId('interface-language');

    for (const { code } of languages) {
        const messages = await page.request.get(`/api/v1/public/translations/${code}?groups%5B%5D=platform_quality`);
        expect(messages.ok(), code).toBe(true);
        const { data: { entries } } = await messages.json();
        await selectInterfaceLanguage(switcher, code);
        await expect(page.locator('html')).toHaveAttribute('lang', code);
        await expect(page.getByRole('heading', { level: 1 })).toHaveText(entries['platform_quality.title']);
        await expect(page.getByRole('region', { name: entries['platform_quality.datasets'] })).toBeVisible();
        expect(await horizontalOverflow(page), code).toBe(0);
    }

    await selectInterfaceLanguage(switcher, 'en');
    await expect(page.getByRole('heading', { level: 1, name: 'Platform quality' })).toBeVisible();
});
