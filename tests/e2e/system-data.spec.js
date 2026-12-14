import { expect, test } from '@playwright/test';
import { signIn } from './helpers';

test('administrator can check installed system data from platform settings', async ({ page }) => {
    await signIn(page, 'admin', '/admin/settings');
    const section = page.getByRole('region', { name: 'System data' });
    const check = section.getByRole('button', { name: 'Check installed records' });
    const response = page.waitForResponse('**/api/v1/admin/system-data');
    await check.focus();
    await page.keyboard.press('Enter');
    expect((await response).status()).toBe(200);
    await expect(section.getByText('All checked records are present.')).toBeVisible();
    await expect(section.getByText('Countries', { exact: true })).toBeVisible();
    await expect(section.getByText('Icons', { exact: true })).toBeVisible();
    await expect(check).toBeEnabled();
});

test('the published professional headline limit applies in the candidate editor', async ({ browser, page, baseURL }) => {
    await signIn(page, 'admin', '/admin/settings');
    await page.getByLabel('Maximum length of the professional headline').fill('100');
    await page.getByRole('button', { name: 'Save settings', exact: true }).click();
    await expect(page.getByRole('status').filter({ hasText: 'Settings saved' })).toBeVisible();

    const candidate = await browser.newPage({ baseURL });
    try {
        await signIn(candidate, 'seeker', '/candidate/profile?section=professional');
        const headline = candidate.getByRole('combobox', { name: 'Professional headline' });
        await expect(headline).toHaveAccessibleDescription('Use 100 characters or fewer.');
        await headline.fill('a'.repeat(101));
        const submit = candidate.getByRole('button', { name: 'Save changes', exact: true });
        await submit.click();
        await expect(headline).toHaveAttribute('aria-invalid', 'true');
        await headline.fill('🚲'.repeat(100));
        const request = candidate.waitForResponse((response) =>
            response.url().endsWith('/api/v1/candidate/profile') && response.request().method() === 'PATCH');
        await submit.click();
        expect((await request).status()).toBe(200);
        await candidate.reload();
        await expect(headline).toHaveValue('🚲'.repeat(100));
    } finally {
        await candidate.close();
    }
});

test('public header uses the saved order on desktop and mobile', async ({ browser, page, baseURL }) => {
    await signIn(page, 'admin', '/admin/settings');
    const adminNav = page.getByRole('region', { name: 'Public header navigation' });
    const move = adminNav.getByRole('button', { name: 'Move Find Jobs up' });
    await move.focus();
    await page.keyboard.press('Enter');
    await expect(move).toBeFocused();
    const save = page.getByRole('button', { name: 'Save settings', exact: true });
    await save.click();
    await expect(page.getByRole('status').filter({ hasText: 'Settings saved' })).toBeVisible();
    const guest = await browser.newPage({ baseURL, viewport: { width: 1440, height: 900 } });
    try {
        await guest.goto('/');
        const desktop = guest.getByRole('navigation', { name: 'Global' }).locator('.public-navigation-link');
        await expect(desktop.first()).toHaveAttribute('href', '/jobs');
        await guest.setViewportSize({ width: 390, height: 844 });
        await guest.getByRole('button', { name: 'Open main menu' }).click();
        await expect(guest.getByRole('navigation', { name: 'Mobile' }).getByRole('link').first()).toHaveAttribute('href', '/jobs');
        await guest.keyboard.press('Escape');

        await adminNav.getByRole('button', { name: 'Restore default order' }).click();
        const response = page.waitForResponse((response) =>
            response.url().endsWith('/api/v1/admin/settings') && response.request().method() === 'PATCH');
        await save.click();
        expect((await response).ok()).toBe(true);
        await guest.reload();
        await guest.getByRole('button', { name: 'Open main menu' }).click();
        await expect(guest.getByRole('navigation', { name: 'Mobile' }).getByRole('link').first()).toHaveAttribute('href', '/');
    } finally {
        await guest.close();
    }
});

test('administrator hides an optional header link on desktop and mobile while its destination remains available', async ({ browser, page, baseURL }) => {
    await signIn(page, 'admin', '/admin/settings');
    const navigation = page.getByRole('region', { name: 'Public header navigation' });
    const toggle = navigation.getByRole('checkbox', { name: 'Show About Us in the header' });
    await toggle.focus();
    await page.keyboard.press('Space');
    await expect(toggle).not.toBeChecked();
    await page.getByRole('button', { name: 'Save settings', exact: true }).click();
    await expect(page.getByRole('status').filter({ hasText: 'Settings saved' })).toBeVisible();

    const guest = await browser.newPage({ baseURL, viewport: { width: 1440, height: 900 } });
    try {
        const settings = await guest.request.get('/api/v1/public/settings');
        expect((await settings.json()).data.public_header_hidden).toEqual(['about']);
        const repeated = [];
        guest.on('request', request => {
            if (new URL(request.url()).pathname === '/api/v1/public/settings') repeated.push(request.url());
        });
        await guest.goto('/');
        await expect(guest.getByTestId('site-header')).toBeVisible();
        expect(repeated).toEqual([]);
        const header = guest.getByRole('navigation', { name: 'Global' });
        await expect(header.getByRole('link', { name: 'About Us', exact: true })).toHaveCount(0);
        await expect(header.getByRole('link', { name: 'Find Jobs', exact: true })).toBeVisible();
        await guest.setViewportSize({ width: 390, height: 844 });
        await guest.getByRole('button', { name: 'Open main menu' }).click();
        const mobile = guest.getByRole('navigation', { name: 'Mobile' });
        await expect(mobile).toBeVisible();
        await expect(mobile.getByRole('link', { name: 'About Us', exact: true })).toHaveCount(0);
        await mobile.getByRole('link', { name: 'Find Jobs', exact: true }).press('Escape');
        await expect(mobile).toBeHidden();
        const group = guest.locator('footer .footer-group:has(a[href="/about"])');
        await group.getByTestId('footer-group').press('Enter');
        await group.getByRole('link', { name: 'About Us', exact: true }).click();
        await expect(guest).toHaveURL(/\/about$/);
    } finally {
        await guest.close();
        await toggle.check();
        await page.getByRole('button', { name: 'Save settings', exact: true }).click();
        await expect(page.getByRole('status').filter({ hasText: 'Settings saved' })).toBeVisible();
    }
});

test('a stale settings tab preserves input and reloads the published values', async ({ browser, page, baseURL }) => {
    const other = await browser.newPage({ baseURL });
    const field = (editor) => editor.getByLabel('Maximum length of the professional headline');
    const save = (editor) => editor.getByRole('button', { name: 'Save settings', exact: true });
    try {
        await signIn(page, 'admin', '/admin/settings');
        await signIn(other, 'admin', '/admin/settings');
        await field(other).fill('120');
        await field(page).fill('110');
        await save(page).click();
        await expect(page.getByRole('status').filter({ hasText: 'Settings saved' })).toBeVisible();
        const request = other.waitForResponse((response) =>
            response.url().endsWith('/api/v1/admin/settings') && response.request().method() === 'PATCH');
        await save(other).click();
        expect((await request).status()).toBe(409);
        await expect(field(other)).toHaveValue('120');
        await expect(other.getByRole('alert').filter({ hasText: 'Settings changed in another session.' })).toBeVisible();
        await other.getByRole('button', { name: 'Reload settings', exact: true }).click();
        await expect(field(other)).toHaveValue('110');
    } finally {
        await other.close();
    }
});
