import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { signIn } from './helpers';

const wcag = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];

async function check(page) {
    await page.evaluate(() => document.fonts.ready);
    const result = await new AxeBuilder({ page }).withTags(wcag).analyze();
    expect(result.violations.map(({ id, nodes }) => ({ id, targets: nodes.map(({ target }) => target) }))).toEqual([]);
}

for (const path of ['/', '/login', '/register/candidate']) {
    test(`axe checks ${path}`, async ({ page }) => {
        await page.goto(path);
        await expect(page.locator('main h1')).toBeVisible();
        await check(page);
    });
}

for (const [account, path] of [['admin', '/admin'], ['seeker', '/candidate'], ['employer', '/employer']]) {
    test(`axe checks the ${account} workspace`, async ({ page }) => {
        await signIn(page, account, path);
        await expect(page).toHaveURL(path);
        await expect(page.locator('main h1')).toBeVisible();
        await check(page);
    });
}

test('the mobile navigation has no overlap, supports keyboard opening and restores focus', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/');
    const button = page.getByRole('button', { name: 'Open main menu' });
    await button.focus();
    await page.keyboard.press('Enter');
    const dialog = page.getByRole('dialog', { name: 'Main menu' });
    await expect(dialog).toBeVisible();
    await expect(dialog.getByRole('button', { name: 'Close menu' })).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(dialog).toHaveCount(0);
    await expect(button).toBeFocused();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(390);
});
