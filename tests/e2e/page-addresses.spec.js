import { expect, test } from '@playwright/test';
import { signIn } from './helpers';

test('a verification continuation works after canonicalization, reload and keyboard navigation', async ({ page }) => {
    await signIn(page, 'seeker', '/email/verify?next=/candidate/onboarding');
    await expect(page).toHaveURL('/email/verify/next/candidate/onboarding');
    await page.reload();
    await expect(page.locator('main a[href="/candidate/onboarding"]')).toBeVisible();
    await page.locator('main a[href="/candidate/onboarding"]').press('Enter');
    await expect(page).toHaveURL(/\/candidate\/onboarding/);
    await page.goBack();
    await expect(page).toHaveURL('/email/verify/next/candidate/onboarding');
    await page.goForward();
    await expect(page).toHaveURL(/\/candidate\/onboarding/);
});

test('language, report category and search use navigable paths in the browser and first HTML', async ({ page, browser }) => {
    await page.goto('/contact?category=accessibility&lang=en');
    await expect(page).toHaveURL('/contact/_/category/accessibility/lang/en');
    await expect(page.getByRole('combobox', { name: 'Category' })).toContainText('Accessibility');
    await page.reload();
    await expect(page.getByRole('combobox', { name: 'Category' })).toContainText('Accessibility');
    await page.getByRole('main').getByRole('link', { name: 'Help center' }).click();
    await expect(page).toHaveURL(/\/help(?:\/_\/lang\/en)?$/);
    await page.goBack();
    await expect(page.getByRole('combobox', { name: 'Category' })).toContainText('Accessibility');
    const staticPage = await browser.newPage({ javaScriptEnabled: false });
    try {
        for (const path of ['/_/lang/lt', '/jobs/_/country_code/SE/category_id/1', '/companies/_/lang/en', '/about/_/lang/lt', '/contact/_/lang/lt', '/changelog/_/tab/mobile']) {
            const response = await staticPage.goto(path);
            expect(response.ok(), path).toBe(true);
            const anchors = staticPage.locator('a[href^="/"]');
            expect(await anchors.count()).toBeGreaterThan(0);
            expect(await anchors.evaluateAll(links => links.map(a => a.pathname + a.search).filter(path => !path.startsWith('/api/') && path.includes('?')))).toEqual([]);
        }
    } finally { await staticPage.close(); }
});
