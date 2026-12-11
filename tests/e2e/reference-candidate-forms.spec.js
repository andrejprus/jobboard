import { expect, test } from '@playwright/test';
import { pdfDocument, sessionHeaders, signIn, selectInterfaceLanguage } from './helpers';

async function createProfession(browser, baseURL) {
    const context = await browser.newContext({ baseURL });
    try {
        const admin = await context.newPage();
        await signIn(admin, 'admin', '/admin/references');
        const { value: csrf } = (await context.cookies()).find(({ name }) => name === 'XSRF-TOKEN');
        const category = await admin.request.post('/api/v1/admin/references/categories', {
            headers: { ...sessionHeaders(admin), 'X-XSRF-TOKEN': decodeURIComponent(csrf) },
            data: { name: 'Browser systems taxonomy' },
        });
        expect(category.status(), await category.text()).toBe(201);
        const parent = (await category.json()).data;
        await admin.getByRole('combobox', { name: 'Reference list' }).selectOption('professions');
        await admin.getByRole('button', { name: 'Add entry', exact: true }).click();
        await admin.getByRole('textbox', { name: 'Name', exact: true }).fill('Browser systems analyst');
        await admin.getByRole('textbox', { name: 'Stable code', exact: true }).fill('browser-systems-analyst');
        await admin.getByRole('textbox', { name: 'Localized names (JSON)', exact: true }).fill('{"lt":"Naršyklės sistemų analitikas"}');
        await admin.locator('#reference-description-labels').fill('{"lt":"Naršyklių sistemų analizė"}');
        const parentField = admin.locator('#reference-parent');
        await parentField.fill('Browser systems taxonomy');
        const options = admin.getByRole('listbox', { name: 'Parent category or profession' }).getByRole('option');
        await expect(options).toHaveText(['Browser systems taxonomy']);
        await expect(parentField).toHaveAttribute('aria-activedescendant', await options.first().getAttribute('id'));
        await parentField.press('Enter');
        const saved = admin.waitForResponse((response) => response.request().method() === 'POST'
            && new URL(response.url()).pathname === '/api/v1/admin/references/professions');
        await admin.getByRole('button', { name: 'Save entry', exact: true }).click();
        const response = await saved;
        expect(response.status(), await response.text()).toBe(201);
        const { data } = await response.json();
        expect(data.parent_id).toBe(parent.registry_id);
        expect(data.description_labels.lt).toBe('Naršyklių sistemų analizė');
        return data;
    } finally {
        await context.close();
    }
}

test('a candidate keeps the authored profession and the stable catalog value across a language switch', async ({ browser, baseURL, page }) => {
    const profession = await createProfession(browser, baseURL);
    await signIn(page, 'seeker', '/candidate/profile?section=professional');
    const title = page.locator('#candidate-profile-profession');
    const category = page.locator('#candidate-profile-profession_code');
    await title.fill('Systems analyst for distributed teams');
    await category.selectOption(profession.code);
    await expect(category.locator('option:checked')).toHaveText('Browser systems analyst');

    await selectInterfaceLanguage(page.getByTestId('interface-language'), 'lt');
    await expect(category.locator('option:checked')).toHaveText('Naršyklės sistemų analitikas');
    await expect(category).toHaveValue(profession.code);
    await expect(title).toHaveValue('Systems analyst for distributed teams');

    const saved = page.waitForResponse((response) =>
        response.request().method() === 'PATCH' && new URL(response.url()).pathname === '/api/v1/candidate/profile');
    await page.locator('form').filter({ has: title }).locator('button[type="submit"]').click();
    const response = await saved;
    expect(response.ok(), await response.text()).toBe(true);
    const { data } = await response.json();
    expect(data.profile.profession_code).toBe(profession.code);
    expect(data.profile.profession).toBe('Systems analyst for distributed teams');

    await selectInterfaceLanguage(page.getByTestId('interface-language'), 'en');
    await expect(page.locator('html')).toHaveAttribute('lang', 'en');
});

test('resume upload records the chosen language code from the public catalog', async ({ page }) => {
    await signIn(page, 'seeker', '/candidate/resumes');
    await page.getByRole('button', { name: 'Add resume', exact: true }).click();
    await page.getByLabel('Resume title').fill('Language catalog browser fixture');
    await page.locator('#candidate-resume-language').selectOption('lt');
    await page.locator('form input[type=file]').setInputFiles({
        name: 'catalog-resume.pdf', mimeType: 'application/pdf', buffer: pdfDocument(),
    });
    const upload = Promise.withResolvers();
    await page.route((url) => url.pathname === '/api/v1/candidate/resumes', async (route) => {
        if (route.request().method() === 'POST') await upload.promise;
        await route.continue();
    });
    const saved = page.waitForResponse((response) =>
        response.request().method() === 'POST' && new URL(response.url()).pathname === '/api/v1/candidate/resumes');
    await page.getByRole('button', { name: 'Save resume', exact: true }).click();
    try {
        await expect(page.getByRole('progressbar', { name: 'Uploading resume' })).toBeVisible();
    } finally {
        upload.resolve();
    }
    const response = await saved;
    expect(response.status(), await response.text()).toBe(201);
    expect((await response.json()).data.language).toBe('lt');
});
