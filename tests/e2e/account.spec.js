import { expect, test } from '@playwright/test';
import { chooseCountry, currentAccount, sessionHeaders, signIn } from './helpers';

for (const audience of ['candidate', 'employer']) {
    test(`${audience} registration uses its actual account and company workflow`, async ({ page }) => {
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
            await page.locator('#phone').fill('+37060012345');
        }
        await page.getByRole('checkbox', { name: /accept the JobBoard terms/i }).check();
        await expect(page.getByRole('checkbox', { name: /updates and offers/i })).not.toBeChecked();
        const request = page.waitForRequest((request) => request.url().endsWith(`/api/v1/auth/register/${audience}`));
        await page.getByRole('button', { name: /create account/i }).click();
        const submitted = (await request).postDataJSON();
        expect(submitted.country_code).toBe('LT');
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
    await page.getByLabel('Interface language').selectOption('ru');
    await expect(page.locator('html')).toHaveAttribute('lang', 'ru');
    await expect(page.getByRole('navigation', { name: 'Основная навигация' }).getByRole('link', { name: 'Компании', exact: true })).toBeVisible();
    await page.reload();
    await expect(page.locator('html')).toHaveAttribute('lang', 'ru');
    await expect(page.getByTestId('interface-language')).toHaveValue('ru');
});
