import { expect, test } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { horizontalOverflow } from './helpers';

const accessibilityRules = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];

async function checkAccessibility(page) {
    const result = await new AxeBuilder({ page }).include('main').withTags(accessibilityRules).analyze();
    expect(result.violations).toEqual([]);
    expect(await horizontalOverflow(page)).toBe(0);
}

test('a missing page offers keyboard navigation to help and a guest can file a content complaint', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    const missing = await page.goto('/missing-page-for-browser-help');
    expect(missing.status()).toBe(404);
    expect(missing.headers()['x-robots-tag']).toBe('noindex, nofollow');
    await expect(page.getByRole('heading', { name: 'Page not found' })).toBeVisible();
    await checkAccessibility(page);

    const help = page.getByRole('main').getByRole('link', { name: 'Help center' });
    await help.focus();
    await page.keyboard.press('Enter');
    await expect(page.getByRole('heading', { name: 'Help center', level: 1 })).toBeVisible();
    await page.getByRole('main').getByRole('link', { name: 'Report content' }).click();
    const main = page.getByRole('main');
    await expect(main.getByRole('heading', { name: 'Report content', level: 1 })).toBeVisible();
    const topic = main.getByRole('combobox', { name: 'Category' });
    await expect(topic).toContainText('Report content');
    await main.getByRole('textbox', { name: 'Name', exact: true }).fill('Help fixture');
    await main.getByRole('textbox', { name: 'Email address', exact: true }).fill('help-browser@example.test');
    const subject = main.getByRole('textbox', { name: 'Subject', exact: true });
    const message = main.getByRole('textbox', { name: 'Message', exact: true });
    const send = main.getByRole('button', { name: 'Send Message', exact: true });
    const isContactResponse = (response) => response.request().method() === 'POST'
        && new URL(response.url()).pathname === '/api/v1/public/contact';
    await subject.fill('Misleading vacancy');
    await message.fill('Test            ');
    await main.getByRole('checkbox', { name: /I agree that Portal Fixture may use my contact details/ }).check();
    const invalid = page.waitForResponse(isContactResponse);
    await send.click();
    expect((await invalid).status()).toBe(422);
    await expect(message).toBeFocused();
    await expect(message).toHaveAttribute('aria-invalid', 'true');
    await expect(subject).toHaveValue('Misleading vacancy');
    await expect(message).toHaveValue('Test            ');
    await message.fill('Please review the details in the advertised vacancy.');
    const sent = page.waitForResponse(isContactResponse);
    await send.click();
    expect((await sent).status()).toBe(201);
    await expect(main.getByRole('button', { name: 'Send another message' })).toBeFocused();
});

test('cookie preferences persist, document drafts are identified and accessibility feedback opens contact', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    await page.goto('/cookies');
    const memory = page.getByRole('checkbox', { name: 'Remember my language on this device' });
    const save = page.getByRole('button', { name: 'Save preferences' });
    await expect(memory).toBeChecked();
    await memory.uncheck();
    await save.click();
    await expect(page.getByText('Preferences saved.', { exact: true })).toBeVisible();
    expect(await page.evaluate(() => localStorage.getItem('jobboard-locale'))).toBeNull();
    expect(await page.evaluate(() => sessionStorage.getItem('jobboard-locale'))).toBeTruthy();
    await page.reload();
    await expect(memory).not.toBeChecked();
    await checkAccessibility(page);

    await page.route('**/api/v1/public/content/privacy?*', (route) => route.fulfill({ status: 404, json: { message: 'Unavailable' } }));
    await page.locator('main#main .policy-directory a[href="/privacy"]').click();
    await expect(page.getByText('The published document is unavailable. This informational summary is a draft and has not been legally reviewed.')).toBeVisible();
    await page.goto('/terms');
    await expect(page.getByRole('heading', { name: 'Portal Fixture terms of use' })).toBeVisible();

    await page.goto('/accessibility');
    await expect(page.getByRole('heading', { name: 'Accessibility statement' })).toBeVisible();
    await checkAccessibility(page);
    await page.getByRole('main').getByRole('link', { name: 'Contact us' }).click();
    await expect(page.getByRole('combobox', { name: 'Category' })).toContainText('Accessibility');
});
