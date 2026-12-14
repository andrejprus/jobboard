import { expect, test } from '@playwright/test';
import { checkPublicLocales, registerCandidate, signIn } from './helpers';
import { jsonFrom, responseFor } from './employer-helpers';

test('the login form explains email errors in every active language before submission', async ({ page }) => {
    const attempts = [];
    page.on('request', (request) => {
        if (request.method() === 'POST' && new URL(request.url()).pathname === '/api/v1/auth/login') attempts.push(request);
    });
    let previousLocale = false;
    await checkPublicLocales(page, '/login', 'auth.signInTitle', async (page, catalog) => {
        const input = page.locator('#email');
        const hint = page.locator('#email-error');
        if (previousLocale) {
            await expect(input).toHaveValue('incomplete');
            await expect(hint).toHaveText(catalog['components.validation.email']);
        }
        await input.fill('candidate@example.test');
        await input.focus();
        await expect(page.locator('#email-hint')).toHaveText(catalog['components.validation.email']);
        await input.fill('incomplete');
        await expect(hint).toHaveText(catalog['components.validation.email']);
        await expect(hint).not.toHaveClass(/sr-only/u);
        await expect(input).toHaveAttribute('aria-describedby', /\bemail-error\b/u);
        await input.fill('candidate@example.test');
        await expect(hint).toHaveCount(0);
        await expect(input).not.toHaveAttribute('aria-invalid', 'true');
        await input.fill('incomplete');
        previousLocale = true;
    });
    expect(attempts).toHaveLength(0);
});

test('registration explains a short password and a mismatch, then accepts the completed form', async ({ page }) => {
    await page.goto('/register/candidate');
    const password = page.locator('#password');
    const confirmation = page.locator('#password_confirmation');
    await password.fill('short');
    await expect(password).toHaveAttribute('aria-invalid', 'true');
    await expect(page.locator('#password-error')).toContainText('12');
    await password.fill('Candidate browser verification fixture');
    await expect(page.locator('#password-error')).toHaveCount(0);
    await confirmation.fill('Different browser verification fixture');
    await expect(confirmation).toHaveAttribute('aria-invalid', 'true');
    await confirmation.fill('Candidate browser verification fixture');
    await expect(page.locator('#password_confirmation-error')).toHaveCount(0);
    await registerCandidate(page, `live-registration-${Date.now()}@example.test`);
});

test('the contact form explains the minimum length and clears the advice while the visitor types', async ({ page }) => {
    await page.goto('/contact');
    const message = page.locator('#contact-message');
    await message.fill('Short');
    await expect(page.locator('#contact-message-error')).toContainText('10');
    await expect(message).toHaveAttribute('aria-invalid', 'true');
    await message.fill('Please help me update my account.');
    await expect(page.locator('#contact-message-error')).toHaveCount(0);
    await expect(message).toBeFocused();
});

test('the candidate work editor explains an end date before the start and saves the corrected entry', async ({ page }) => {
    await signIn(page, 'seeker', '/candidate/profile?section=professional');
    await page.getByRole('link', { name: 'Work history', exact: true }).click();
    await page.getByRole('button', { name: 'Add position', exact: true }).click();
    await page.getByRole('textbox', { name: 'Company name', exact: true }).fill('Browser validation fixture');
    await page.getByRole('combobox', { name: 'Job title', exact: true }).fill('Design engineer');
    const start = page.locator('#candidate-entry-start_date');
    const end = page.locator('#candidate-entry-end_date');
    await start.fill('2024-06-01');
    await end.fill('2024-05-01');
    await expect(end).toHaveAttribute('aria-invalid', 'true');
    await expect(page.locator('#candidate-entry-end_date-error')).toContainText('2024');
    await end.fill('2024-07-01');
    await expect(page.locator('#candidate-entry-end_date-error')).toHaveCount(0);
    const api = '/api/v1/candidate/profile/entries';
    const save = page.getByRole('button', { name: 'Save position', exact: true });
    const creation = responseFor(page, 'POST', api);
    await save.click();
    const { data: entry } = await jsonFrom(await creation, 201);
    const card = page.locator('#candidate-work-' + entry.id);
    await page.reload();
    await expect(card).toContainText('Design engineer');

    await card.getByRole('button', { name: 'Edit', exact: true }).click();
    await expect(end).toHaveValue('2024-07-01');
    await end.fill('2024-08-01');
    const update = responseFor(page, 'PATCH', api + '/' + entry.id);
    await save.click();
    expect((await jsonFrom(await update)).data.details.end_date).toBe('2024-08-01');
    await card.getByRole('button', { name: 'Remove', exact: true }).click();
    const deletion = responseFor(page, 'DELETE', api + '/' + entry.id);
    await page.getByRole('alertdialog').getByRole('button', { name: 'Confirm removal', exact: true }).click();
    expect((await deletion).status()).toBe(204);
    await expect(card).toHaveCount(0);
});
