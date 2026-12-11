import { expect, test } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { chooseCountry, currentAccount, sessionHeaders, signIn, horizontalOverflow, selectInterfaceLanguage } from './helpers';

for (const audience of ['candidate', 'employer']) {
    test(`${audience} registration uses its actual account and company workflow`, async ({ page }) => {
        await page.setViewportSize({ width: 320, height: 900 });
        const geographyCookies = [];
        page.on('response', (response) => {
            if (/\/api\/v1\/(countries|regions|cities)(?:[/?]|$)/.test(response.url())) {
                geographyCookies.push(response.headerValues('set-cookie'));
            }
        });
        await page.goto(`/register/${audience}`);
        await page.getByLabel('First name').fill('Marija');
        await page.getByLabel('Last name').fill('Petrauskaitė');
        await page.getByRole('textbox', { name: 'Email address', exact: true }).fill(`e2e-${audience}@example.test`);
        await chooseCountry(page, 'Your country', 'Lithuania');
        if (audience === 'candidate') {
            await page.getByRole('combobox', { name: 'Region', exact: true }).fill('Vilnius County');
            await page.getByRole('listbox', { name: 'Region', exact: true }).getByRole('option', { name: 'Vilnius County LT-VL' }).click();
            await page.getByRole('combobox', { name: 'City', exact: true }).fill('Vilnius');
            await page.getByRole('listbox', { name: 'City', exact: true }).getByRole('option', { name: 'Vilnius City', exact: true }).click();
        }
        await page.getByLabel('Preferred language').selectOption('en');
        await page.locator('#password').fill('A private test password');
        await page.locator('#password_confirmation').fill('A private test password');
        if (audience === 'employer') {
            await page.getByLabel('Company name').fill('Workflow Test Company');
            await chooseCountry(page, 'Registration country', 'Lithuania');
            await expect(page.locator('#phone')).not.toHaveAttribute('required', '');
        }
        await page.getByText('JobBoard terms of use', { exact: true }).click();
        await expect(page.getByText(/Use JobBoard to look for jobs/)).toBeVisible();
        await page.getByRole('checkbox', { name: /accept the JobBoard terms/i }).check();
        await expect(page.getByRole('checkbox', { name: /updates and offers/i })).not.toBeChecked();
        await expect(page.getByRole('progressbar', { name: 'Passphrase strength' })).toBeVisible();
        expect(await horizontalOverflow(page)).toBe(0);
        const accessibility = await new AxeBuilder({ page }).include('main')
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
        expect(accessibility.violations).toEqual([]);
        const request = page.waitForRequest((request) => request.url().endsWith(`/api/v1/auth/register/${audience}`));
        await page.getByRole('button', { name: /create account/i }).click();
        const submitted = (await request).postDataJSON();
        expect(submitted.country_code).toBe('LT');
        expect(submitted.terms_version).toMatch(/^[a-f0-9]{64}$/);
        if (audience === 'candidate') {
            expect(submitted.region_id).toEqual(expect.any(Number));
            expect(submitted.city_id).toEqual(expect.any(Number));
        }
        await expect(page).toHaveURL(/\/email\/verify/);
        const account = await currentAccount(page);
        expect(geographyCookies.length).toBeGreaterThan(0);
        expect((await Promise.all(geographyCookies)).flat()).toEqual([]);
        expect(account.cabinet).toBe(audience);
        if (audience === 'employer') expect(account.company.name).toBe('Workflow Test Company');
        await page.getByRole('link', { name: 'Continue to your workspace', exact: true }).click();
        await expect(page).toHaveURL(new RegExp(`/${audience}/onboarding(?:\\?|$)`));
        await expect(page.getByRole('heading', { name: 'Getting started', level: 1 })).toBeVisible();
    });
}

test('sign-in restores a permitted destination and sign-out closes the protected account', async ({ page }) => {
    await page.goto('/candidate/resumes');
    await expect(page).toHaveURL(/\/login\?redirect=/);
    await signIn(page, 'seeker', '/candidate/resumes');
    await expect(page).toHaveURL(/\/candidate\/resumes$/);
    const headers = sessionHeaders(page);
    const missingCsrf = await page.request.post('/api/v1/auth/logout', { headers });
    expect(missingCsrf.status()).toBe(419);
    const sessionOnDeviceEndpoint = await page.request.delete('/api/v1/auth/tokens/current', { headers });
    expect(sessionOnDeviceEndpoint.status()).toBe(401);
    await page.getByTestId('user-menu-toggle').click();
    await page.getByTestId('logout').click();
    await expect(page).toHaveURL('/');
    await page.goto('/candidate/resumes');
    await expect(page).toHaveURL(/\/login\?redirect=/);
});

test('a guest can reset a password and sign in with the new passphrase', async ({ page }) => {
    const email = 'password-recovery@example.test';
    const passphrase = 'time to choose a memorable phrase';
    await page.goto(`/reset-password/${'a'.repeat(64)}?email=${encodeURIComponent(email)}`);
    await expect(page.getByLabel('Email address')).toHaveValue(email);
    await page.context().grantPermissions(['clipboard-read', 'clipboard-write']);
    await page.evaluate((value) => navigator.clipboard.writeText(value), passphrase);
    await page.locator('#password').press('ControlOrMeta+v');
    await expect(page.locator('#password')).toHaveValue(passphrase);
    await page.getByRole('button', { name: 'Show password' }).first().press('Enter');
    await expect(page.locator('#password')).toHaveAttribute('type', 'text');
    await page.getByRole('button', { name: 'Hide password' }).press('Enter');
    await page.locator('#password_confirmation').fill(passphrase);
    await page.getByRole('button', { name: 'Save new password' }).click();
    await expect(page.getByRole('status').filter({ hasText: /reset/i })).toBeVisible();
    await page.getByRole('link', { name: 'Back to sign in' }).click();
    await page.getByLabel('Email address').fill(email);
    await page.locator('#password').fill(passphrase);
    await page.getByRole('button', { name: 'Sign in', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/);
});

test('own session controls invalidate another browser session', async ({ browser, page }) => {
    const other = await browser.newContext();
    try {
        const remote = await other.newPage();
        await signIn(remote, 'seeker', '/candidate');
        await signIn(page, 'seeker', '/account/sessions');
        await expect(page.getByRole('heading', { name: 'Browser sessions' })).toBeVisible();
        await page.getByRole('button', { name: 'End other sessions' }).click();
        await expect(page.getByRole('button', { name: 'End other sessions' })).toHaveCount(0);
        await remote.reload();
        await expect(remote).toHaveURL(/\/login\?redirect=/);
    } finally {
        await other.close();
    }
});

test('password recovery accepts the request and a candidate is denied platform administration', async ({ page }) => {
    await page.goto('/forgot-password');
    await page.getByLabel('Email address').fill('seeker@example.com');
    const recovery = page.waitForResponse((response) => response.url().endsWith('/api/v1/auth/forgot-password'));
    await page.locator('form button[type=submit]').click();
    expect((await recovery).ok()).toBe(true);
    await signIn(page, 'seeker', '/admin/users');
    await expect(page).toHaveURL('/candidate');
    const denied = await page.request.get('/api/v1/admin/users', { headers: sessionHeaders(page) });
    expect(denied.status()).toBe(403);
});

test('switches the locale and keeps it across a full reload', async ({ page }) => {
    await page.goto('/');
    const language = page.getByTestId('interface-language');
    await expect(language).toHaveAccessibleName('Interface language English');
    await selectInterfaceLanguage(language, 'ru');
    await expect(page.locator('html')).toHaveAttribute('lang', 'ru');
    await expect(page.getByRole('navigation', { name: 'Основная навигация' }).getByRole('link', { name: 'Компании', exact: true })).toBeVisible();
    await page.reload();
    await expect(page.locator('html')).toHaveAttribute('lang', 'ru');
    await expect(language).toHaveAttribute('data-locale', 'ru');
});
