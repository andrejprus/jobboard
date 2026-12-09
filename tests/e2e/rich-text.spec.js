import { expect, test } from '@playwright/test';
import { currentAccount, signIn } from './helpers';
import { jsonFrom, responseFor } from './employer-helpers';

async function bold(page, editor, text) {
    await editor.fill(text);
    await editor.press('ControlOrMeta+a');
    await page.locator('.form-field').filter({ has: editor }).getByRole('button', { name: 'Bold', exact: true }).click();
    await expect(editor.locator('strong')).toHaveText(text);
}

test('company narrative formatting is restored and shown on the public profile', async ({ page }) => {
    const text = 'We build tools that make the hiring process more accessible.';
    await signIn(page, 'employer', '/employer/company');
    await expect(page.getByRole('textbox', { name: 'About the company', exact: true })).toBeInViewport();
    const descriptions = page.getByRole('link', { name: 'Formatted descriptions', exact: true });
    await expect(descriptions).toBeInViewport();
    await descriptions.focus();
    await page.keyboard.press('Enter');
    const editors = page.getByRole('group', { name: 'Formatted descriptions', exact: true });
    await expect(editors).toBeFocused();
    await expect(editors.locator('[contenteditable="true"]')).toHaveCount(8);
    const history = page.getByRole('textbox', { name: 'Company history' });
    await bold(page, history, text);
    const saved = responseFor(page, 'PATCH', '/api/v1/employer/company');
    await page.getByRole('button', { name: 'Save company profile' }).click();
    const { data } = await jsonFrom(await saved);
    expect(data.profile.history).toBe(text);
    await page.reload();
    await expect(history.locator('strong')).toHaveText(text);

    const account = await currentAccount(page);
    expect(account.company.slug).toBeTruthy();
    await page.goto(`/companies/${account.company.slug}`);
    await expect(page.locator('.rich-text strong')).toHaveText(text);
});

test('the resume builder keeps formatting in saved content and its private preview', async ({ page }) => {
    const text = 'Built accessible hiring products.';
    await signIn(page, 'seeker', '/candidate/resumes');
    await page.getByRole('button', { name: 'Add resume' }).click();
    await page.getByRole('button', { name: 'Build a resume' }).click();
    await page.getByRole('textbox', { name: 'Resume title', exact: true }).fill('Rich text resume');
    await page.getByLabel('Full name', { exact: true }).fill('Sam Seeker');
    const summary = page.getByRole('textbox', { name: 'Professional summary' });
    await bold(page, summary, text);
    const saved = responseFor(page, 'POST', '/api/v1/candidate/resumes');
    await page.getByRole('button', { name: 'Save resume' }).click();
    const { data } = await jsonFrom(await saved, 201);
    expect(data.versions[0].content.summary).toBe(text);
    const previewLink = page.getByRole('link', { name: 'Preview', exact: true })
        .and(page.locator(`[href="${data.versions[0].preview_url}"]`));
    const [preview] = await Promise.all([page.waitForEvent('popup'), previewLink.click()]);
    await expect(preview.locator('strong')).toHaveText(text);
    await preview.close();
});

test('an administrator can publish formatted terms that appear in registration', async ({ page, browser, baseURL }) => {
    const text = 'Read the terms before you continue.';
    await signIn(page, 'admin', '/admin/content');
    await page.getByRole('button', { name: 'New content' }).click();
    await page.getByLabel('Slug').fill('terms');
    await page.getByLabel('Locale').fill('en');
    await page.getByLabel('Title').fill('Terms for browser verification');
    await bold(page, page.getByRole('textbox', { name: 'Content', exact: true }), text);
    await page.getByRole('checkbox', { name: 'Published' }).check();
    const saved = responseFor(page, 'PUT', '/api/v1/admin/content/terms/en');
    await page.getByRole('button', { name: 'Save content' }).click();
    expect((await jsonFrom(await saved)).data.body).toBe(text);

    const guest = await browser.newContext({ baseURL });
    try {
        const registration = await guest.newPage();
        await registration.goto('/register/candidate');
        await registration.getByText('Terms for browser verification').click();
        await expect(registration.locator('.rich-text strong')).toHaveText(text);
    } finally {
        await guest.close();
    }
});
