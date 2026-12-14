import { expect, test } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { chooseCountry, currentAccount, flagAssetPattern, sessionHeaders, signIn, horizontalOverflow, selectInterfaceLanguage } from './helpers';

test('built sign-in shows working flags and one accessible localized error with blank credentials', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    await page.goto('/login');
    await expect(page.locator('#email')).toHaveValue('');
    await expect(page.locator('#password')).toHaveValue('');

    const language = page.getByTestId('interface-language');
    const flag = language.locator('img');
    await expect(flag).toHaveAttribute('src', flagAssetPattern('gb'));
    await expect.poll(() => flag.evaluate((image) => image.naturalWidth)).toBeGreaterThan(0);
    await selectInterfaceLanguage(language, 'ru');
    await expect(flag).toHaveAttribute('src', flagAssetPattern('ru'));
    await expect.poll(() => flag.evaluate((image) => image.naturalWidth)).toBeGreaterThan(0);

    const email = page.locator('#email');
    await email.fill('incorrect@example.test');
    await page.locator('#password').fill('incorrect');
    await page.getByTestId('login-submit').click();
    const summary = page.getByTestId('field-errors');
    await expect(summary).toHaveAttribute('role', 'alert');
    await expect(summary.getByRole('heading')).toHaveText('Проверьте форму и попробуйте снова.');
    const error = summary.getByRole('button', { name: 'Введённые данные для входа не совпадают с нашими записями.' });
    await expect(error).toBeVisible();
    await expect(email).toBeFocused();
    await error.press('Enter');
    await expect(email).toBeFocused();
    await expect(email).toHaveAttribute('aria-invalid', 'true');
    await expect(page.locator('#email-error')).toHaveClass(/sr-only/u);
    expect(await horizontalOverflow(page)).toBe(0);
    const accessibility = await new AxeBuilder({ page }).include('main')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(accessibility.violations).toEqual([]);
});

async function fillRegistration(page, audience, testInfo) {
    await page.goto(`/register/${audience}`);
    await page.getByLabel('First name').fill('Marija');
    await page.getByLabel('Last name').fill('Petrauskaitė');
    await page.getByRole('textbox', { name: 'Email address', exact: true }).fill(`e2e-${audience}@example.test`);
    await chooseCountry(page, 'Your country', 'Lithuania');
    if (audience === 'candidate') {
        await page.getByRole('combobox', { name: 'Region', exact: true }).fill('Vilnius County');
        await page.getByRole('listbox', { name: 'Region', exact: true }).getByRole('option', { name: 'Vilnius County' }).click();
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
        const phone = page.getByRole('textbox', { name: 'Company phone' });
        await phone.fill('61234567');
        const code = page.getByRole('button', { name: 'Calling code' });
        await code.press('Enter');
        const countries = page.getByRole('dialog', { name: 'Calling code' });
        const search = countries.getByRole('searchbox');
        await expect(search).toBeFocused();
        await search.fill('+370');
        const lithuania = countries.getByRole('button', { name: 'Lithuania +370' });
        await expect(lithuania).toBeVisible();
        if (testInfo) await page.screenshot({ path: testInfo.outputPath('calling-code-320.png') });
        await lithuania.press('Enter');
        await expect(countries).toBeHidden();
        await expect(phone).toBeFocused();
        await expect(phone).toHaveValue('+370 61234567');
    }
    await page.getByText('Portal Fixture terms of use', { exact: true }).click();
    await expect(page.getByText(/Use Portal Fixture to look for jobs/)).toBeVisible();
    await page.getByRole('checkbox', { name: /accept the Portal Fixture terms/i }).check();
    await expect(page.getByRole('checkbox', { name: /updates and offers/i })).not.toBeChecked();
    await expect(page.getByRole('progressbar', { name: 'Passphrase strength' })).toBeVisible();
    expect(await horizontalOverflow(page)).toBe(0);
}

test.describe('registration forms on a phone', () => {
    test.use({ viewport: { width: 320, height: 900 } });

    for (const audience of ['candidate', 'employer']) {
        test(`${audience} registration uses its actual account and company workflow`, async ({ page }, testInfo) => {
            const geographyCookies = [];
            page.on('response', (response) => {
                if (/\/api\/v1\/(countries|regions|cities)(?:[/?]|$)/.test(response.url())) {
                    geographyCookies.push(response.headerValues('set-cookie'));
                }
            });
            await fillRegistration(page, audience, testInfo);
            const request = page.waitForRequest((request) => request.url().endsWith(`/api/v1/auth/register/${audience}`));
            await page.getByRole('button', { name: /create account/i }).click();
            const submitted = (await request).postDataJSON();
            expect(submitted.country_code).toBe('LT');
            expect(submitted.terms_version).toMatch(/^[a-f0-9]{64}$/);
            if (audience === 'candidate') {
                expect(submitted.region_id).toEqual(expect.any(Number));
                expect(submitted.city_id).toEqual(expect.any(Number));
            }
            if (audience === 'employer') expect(submitted.phone).toBe('+370 61234567');
            await expect(page).toHaveURL(/\/email\/verify/);
            const account = await currentAccount(page);
            expect(geographyCookies.length).toBeGreaterThan(0);
            expect((await Promise.all(geographyCookies)).flat()).toEqual([]);
            expect(account.cabinet).toBe(audience);
            if (audience === 'employer') expect(account.company.name).toBe('Workflow Test Company');
            await page.getByRole('link', { name: 'Continue to your workspace', exact: true }).click();
            await expect(page).toHaveURL(new RegExp(`/${audience}/onboarding(?:/_/|$)`));
            await expect(page.getByRole('heading', { name: 'Getting started', level: 1 })).toBeVisible();
        });

        test(`${audience} registration with populated fields meets the accessibility checks`, async ({ page }) => {
            await fillRegistration(page, audience);
            const accessibility = await new AxeBuilder({ page }).include('main')
                .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
            expect(accessibility.violations).toEqual([]);
        });
    }
});

test('a verified account opens its workspace without re-entering the email address', async ({ page }) => {
    await signIn(page, 'seeker', '/email/verify');
    const account = await currentAccount(page);
    expect(account.email_verified_at).toBeTruthy();
    const main = page.getByRole('main');
    await expect(main.getByRole('heading', { name: 'Email verified' })).toBeVisible();
    await expect(main.locator('input, form')).toHaveCount(0);
    await expect(main).not.toContainText(account.email);
    await expect(main.getByRole('link', { name: 'Continue to your workspace' })).toHaveAttribute('href', '/candidate');
    await expect(main.getByRole('button', { name: 'Copy', exact: true })).toHaveCount(0);
    await expect(main.getByRole('button', { name: 'Clear field', exact: true })).toHaveCount(0);
});

test('sign-in restores a permitted destination and sign-out closes the protected account', async ({ page }) => {
    await page.goto('/candidate/resumes');
    await expect(page).toHaveURL('/login/redirect/candidate/resumes');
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
    await expect(page).toHaveURL('/login/redirect/candidate/resumes');
});

test('a guest can reset a password and sign in with the new passphrase', async ({ page, browserName }) => {
    const email = 'password-recovery@example.test';
    const passphrase = 'time to choose a memorable phrase';
    await page.goto(`/reset-password/${'a'.repeat(64)}?email=${encodeURIComponent(email)}`);
    await expect(page.getByLabel('Email address')).toHaveValue(email);
    const password = page.locator('#password');
    if (browserName === 'chromium') {
        await page.context().grantPermissions(['clipboard-read', 'clipboard-write']);
        await page.evaluate((value) => navigator.clipboard.writeText(value), passphrase);
        await password.press('ControlOrMeta+v');
    } else {
        await password.fill(passphrase);
    }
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
        const confirmation = page.getByRole('alertdialog');
        await expect(confirmation.getByRole('button', { name: 'Cancel' })).toBeFocused();
        await confirmation.getByRole('button', { name: 'End other sessions' }).click();
        await expect(page.getByRole('button', { name: 'End other sessions' })).toHaveCount(0);
        await remote.reload();
        await expect(remote).toHaveURL('/login/redirect/candidate');
    } finally {
        await other.close();
    }
});

test('password recovery accepts the request and a candidate is denied platform administration', async ({ page }) => {
    await page.goto('/login?redirect=/admin');
    await page.locator('.sign-in-recovery').click();
    await expect(page).toHaveURL('/forgot-password/redirect/admin');
    await page.locator('.auth-panel footer a').click();
    await expect(page).toHaveURL('/login/redirect/admin');
    await page.locator('.sign-in-recovery').click();
    // Both pages have #email. Wait for the recovery form before filling its field.
    await expect(page).toHaveURL('/forgot-password/redirect/admin');
    const recoveryPanel = page.getByRole('region', { name: 'Reset your password' });
    const email = recoveryPanel.getByRole('textbox', { name: 'Email address', exact: true });
    await email.fill('invalid');
    await email.press('Enter');
    await expect(email).toHaveAttribute('aria-invalid', 'true');
    await email.fill('seeker@example.com');
    await expect(email).not.toHaveAttribute('aria-invalid', 'true');
    const recovery = page.waitForResponse((response) => response.request().method() === 'POST'
        && response.url().endsWith('/api/v1/auth/forgot-password'));
    await recoveryPanel.getByRole('button', { name: 'Send reset link' }).click();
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
