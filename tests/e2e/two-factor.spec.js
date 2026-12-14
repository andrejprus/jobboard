import { createHmac } from 'node:crypto';
import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { sessionHeaders, signIn, horizontalOverflow } from './helpers';

function authenticatorCode(secret) {
    const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    const bits = [...secret].map((letter) => alphabet.indexOf(letter).toString(2).padStart(5, '0')).join('');
    const key = Buffer.from(bits.match(/.{8}/g).map((part) => parseInt(part, 2)));
    const counter = Buffer.alloc(8);
    counter.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30000)));
    const digest = createHmac('sha1', key).update(counter).digest();
    const offset = digest[digest.length - 1] & 15;
    return String((digest.readUInt32BE(offset) & 0x7fffffff) % 1000000).padStart(6, '0');
}

test('a candidate can enable a second factor, sign in with a recovery code and turn it off', { tag: '@two-factor' }, async ({ browser, page }) => {
    const other = await browser.newContext();
    const otherPage = await other.newPage();
    try {
        await signIn(otherPage, 'seeker', '/account/sessions');
        await page.setViewportSize({ width: 390, height: 844 });
        await signIn(page, 'seeker', '/account/sessions');
        await page.getByRole('link', { name: 'Account security' }).click();
        await expect(page.getByRole('heading', { name: 'Account security' })).toBeVisible();
        await page.locator('#password').fill('password');
        await page.getByRole('button', { name: 'Set up two-factor authentication' }).click();
        const key = page.getByLabel('Setup key');
        await expect(key).toBeVisible();
        await page.locator('#password').fill('password');
        await page.getByLabel('Verification code').fill(authenticatorCode(await key.inputValue()));
        await page.getByRole('button', { name: 'Enable two-factor authentication' }).click();
        await expect(page.getByTestId('factor-recovery-code')).toHaveCount(8);
        const recovery = await page.getByTestId('factor-recovery-code').allTextContents();
        const staleSession = await otherPage.request.get('/api/v1/auth/me', { headers: sessionHeaders(otherPage) });
        expect(staleSession.status()).toBe(401);

        const csrf = (await page.context().cookies()).find(({ name }) => name === 'XSRF-TOKEN');
        const logout = await page.request.post('/api/v1/auth/logout', {
            headers: { ...sessionHeaders(page), 'X-XSRF-TOKEN': decodeURIComponent(csrf.value) },
        });
        expect(logout.ok()).toBe(true);
        await page.goto('/login?redirect=/account/security');
        await page.getByLabel('Email address').fill('seeker@example.com');
        await page.locator('#password').fill('password');
        await page.getByRole('button', { name: 'Sign in', exact: true }).click();
        const code = page.getByLabel('Verification code');
        await expect(code).toBeFocused();
        await expect(code).toHaveAttribute('autocomplete', 'one-time-code');
        const accessibility = await new AxeBuilder({ page }).include('main')
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
        expect(accessibility.violations).toEqual([]);
        await code.fill(recovery[0]);
        await page.getByRole('button', { name: 'Sign in', exact: true }).click();
        await expect(page).toHaveURL('/account/security');
        await expect(page.getByTestId('factor-recovery-code')).toHaveCount(0);
        await page.locator('#password').fill('password');
        await page.getByLabel('Verification code').fill(recovery[1]);
        await page.getByRole('button', { name: 'Turn off two-factor authentication' }).click();
        await page.getByRole('alertdialog').getByRole('button', { name: 'Turn off two-factor authentication', exact: true }).click();
        // Both submit buttons have a status spinner while the request is pending.
        await expect(page.getByRole('button', { name: 'Turn off two-factor authentication' })).toHaveCount(0);
        await expect(page.getByRole('status')).toHaveText('Two-factor authentication was turned off.');
        expect(await horizontalOverflow(page)).toBe(0);
    } finally {
        await other.close();
    }
});
