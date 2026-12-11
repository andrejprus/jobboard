import { expect, test } from '@playwright/test';
import { flagAssetPattern, horizontalOverflow, signIn } from './helpers';

async function expectFlag(image, code) {
    await expect(image).toHaveAttribute('src', flagAssetPattern(code));
    await expect.poll(() => image.evaluate((img) => img.naturalWidth)).toBeGreaterThan(0);
    await expect(image).toHaveAttribute('alt', '');
}

test('admin language rows and the fallback picker use the same local flags', async ({ page }) => {
    await signIn(page, 'admin', '/admin/languages');
    const table = page.getByRole('main').getByRole('table').first();
    const lithuanian = table.getByRole('row').filter({ has: page.locator('img[src$="/lt.svg"]') });
    await expect(lithuanian).toContainText('Lietuvių');
    await expectFlag(lithuanian.locator('img.ui-country-flag'), 'lt');
    await lithuanian.getByRole('button', { name: 'Manage' }).click();
    const picker = page.locator('select[data-flag-kind="language"]').first();
    await expect(picker).toBeEnabled();

    if (await page.evaluate(() => CSS.supports('appearance', 'base-select'))) {
        await picker.press('Space');
        const english = picker.locator('option[value="en"] img');
        await expect(english).toBeVisible();
        await expectFlag(english, 'gb');
        await picker.press('Escape');
    }
    await picker.selectOption('en');
    await expect(picker).toHaveValue('en');
    await expectFlag(picker.locator('..').locator(':scope > img.form-select-flag'), 'gb');

    await page.goto('/admin/translations');
    const translationPicker = page.locator('#translation-language');
    await translationPicker.selectOption('lt');
    await expectFlag(translationPicker.locator('..').locator(':scope > img.form-select-flag'), 'lt');
    expect(await horizontalOverflow(page)).toBe(0);
});

test('public countries, registration and the phone picker fetch flags from the app origin', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 900 });
    const requests = [];
    page.on('request', (request) => {
        if (request.url().includes('/flags/')) requests.push(request.url());
    });
    await page.goto('/job-locations');
    const link = page.getByRole('main').getByRole('link').filter({ has: page.locator('img[src$="/lt.svg"]') }).first();
    await expect(link).toContainText('Lithuania');
    await expectFlag(link.locator('img.ui-country-flag'), 'lt');
    await link.click();
    await expectFlag(page.getByRole('heading', { level: 1 }).locator('img.ui-country-flag'), 'lt');

    await page.goto('/register/employer');
    const language = page.getByLabel('Preferred language');
    await language.selectOption('lt');
    await expectFlag(language.locator('..').locator(':scope > img.form-select-flag'), 'lt');
    await page.getByRole('button', { name: 'Calling code' }).click();
    const phone = page.getByRole('dialog', { name: 'Calling code' });
    await phone.getByRole('searchbox').fill('+370');
    const country = phone.getByRole('button', { name: 'Lithuania +370' });
    await expectFlag(country.locator('img.ui-country-flag'), 'lt');
    await country.click();
    await expect(phone).toBeHidden();
    expect(await horizontalOverflow(page)).toBe(0);
    expect(requests.length).toBeGreaterThan(0);
    expect([...new Set(requests.map((url) => new URL(url).origin))]).toEqual([new URL(page.url()).origin]);
});
