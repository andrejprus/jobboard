import { expect, test } from '@playwright/test';
import { currentAccount, horizontalOverflow, signIn } from './helpers';

async function checkPublicHtml(response) {
    expect(response.ok()).toBe(true);
    expect(await response.text()).not.toMatch(/(?:preview|development)-sign-in|@preview\.invalid|(?:admin|seeker|employer)@example\.com/);
}

test('the menu opens a single sign-in form without embedded credentials at every width', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await checkPublicHtml(await page.goto('/about?lang=lt'));
    await page.getByTestId('site-header').locator('a[href="/login"]').click();
    await expect(page).toHaveURL(/\/login(?:\/_\/|$)/);
    const form = page.locator('[aria-labelledby="auth-title"]');
    await expect(form).toBeVisible();
    await page.evaluate(() => document.fonts.ready);

    for (const width of [1440, 1024, 390, 320]) {
        await page.setViewportSize({ width, height: 844 });
        if (width === 390) {
            await checkPublicHtml(await page.reload());
            await expect(form).toBeVisible();
            await page.evaluate(() => document.fonts.ready);
        }
        await expect(form.locator('#email')).toHaveValue('');
        await expect(form.locator('#password')).toHaveValue('');
        await expect(form.getByTestId('login-submit').locator('svg')).toBeVisible();
        await expect(page.locator('[data-account-role], #preview-sign-in, #development-sign-in')).toHaveCount(0);
        const icon = await form.locator('.auth-panel-icon svg').boundingBox();
        const label = await form.locator('h1').boundingBox();
        expect(Math.abs(icon.y + icon.height / 2 - label.y - label.height / 2)).toBeLessThan(1);
        const card = await form.boundingBox();
        expect(Math.abs(card.x + card.width / 2 - width / 2)).toBeLessThanOrEqual(1);
        expect(await horizontalOverflow(page)).toBeLessThanOrEqual(1);
    }
});

for (const [account, cabinet] of [['admin', 'admin'], ['seeker', 'candidate'], ['employer', 'employer']]) {
    test(`regular ${cabinet} login persists across a reload with an obsolete cookie`, async ({ page, baseURL }) => {
        await page.context().addCookies([{ name: 'jobboard_demo', value: '1', url: baseURL }]);
        await signIn(page, account);
        await expect(page).toHaveURL(new RegExp(`/${cabinet}(?:/|$)`));
        expect((await currentAccount(page)).cabinet).toBe(cabinet);
        await page.reload();
        await expect(page.locator('main h1')).toBeVisible();
        expect((await currentAccount(page)).cabinet).toBe(cabinet);
    });
}
