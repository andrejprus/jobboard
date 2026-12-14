import { expect, test } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { signIn } from './helpers';

test('an administrator reviews and explicitly executes a candidate account deletion', async ({ browser, page }) => {
    const candidate = await browser.newContext();
    try {
        const email = 'deletion-workflow@example.test';
        const registration = await candidate.request.post('/api/register', {
            data: {
                name: 'Deletion Fixture', email, password: 'A private test password', password_confirmation: 'A private test password',
                role: 'seeker', preferred_locale: 'en', country_code: 'LT', terms_accepted: true,
            },
        });
        expect(registration.status()).toBe(201);
        const { token } = await registration.json();
        const headers = { Authorization: 'Bearer ' + token, Accept: 'application/json' };
        const request = await candidate.request.post('/api/v1/candidate/privacy/requests', { headers, data: { kind: 'deletion' } });
        expect(request.status()).toBe(201);

        await signIn(page, 'admin', '/admin/users');
        await page.getByRole('row').filter({ hasText: email }).getByRole('button', { name: 'Open' }).click();
        await page.getByLabel('Review note').fill('Deletion requested by this candidate');
        await page.getByRole('button', { name: 'Approve', exact: true }).click();
        await page.getByRole('alertdialog').getByRole('button', { name: 'Approve', exact: true }).click();
        await page.getByRole('button', { name: 'Delete account', exact: true }).click();

        const dialog = page.getByRole('alertdialog', { name: 'Delete account' });
        await expect(dialog.getByRole('button', { name: 'Delete account' })).toBeDisabled();
        const audit = await new AxeBuilder({ page }).include('[role="alertdialog"]').analyze();
        expect(audit.violations).toEqual([]);
        await page.keyboard.press('Escape');
        await expect(dialog).toHaveCount(0);
        await expect(page.getByRole('button', { name: 'Delete account', exact: true })).toBeFocused();

        await page.getByRole('button', { name: 'Delete account', exact: true }).click();
        await dialog.getByLabel('Deletion justification').fill('Execute the approved candidate request');
        await dialog.getByRole('button', { name: 'Delete account' }).click();
        await expect(page.getByRole('status').filter({ hasText: 'Account deletion completed.' })).toBeVisible();
        expect((await candidate.request.get('/api/user', { headers })).status()).toBe(401);
    } finally {
        await candidate.close();
    }
});
