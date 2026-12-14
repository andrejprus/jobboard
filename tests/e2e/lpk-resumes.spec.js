import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { horizontalOverflow, pdfDocument, registerCandidate, selectInterfaceLanguage } from './helpers';
import { jsonFrom, responseFor } from './employer-helpers';
import { applyJobPicker, openJobPicker } from './job-picker';

// Route interceptions must reach the browser in WebKit, including after a page reload.
test.use({ serviceWorkers: 'block' });

const api = '/api/v1/candidate/resumes';
const developer = { category_key: 'technology', subcategory_code: '2512', profession_code: '251203' };

async function choose(dialog, field, code, name) {
    const input = dialog.locator('#candidate-resume-' + field);
    if (field === 'subcategory_code') {
        const picker = await openJobPicker(input.page(), input);
        await expect(input.page().locator('dialog[open]')).toHaveCount(2);
        await picker.getByRole('searchbox').fill(code);
        const option = picker.getByRole('checkbox', { name, exact: true });
        await option.press('Space');
        await expect(option).toBeChecked();
        await applyJobPicker(picker);
        await expect(input).toBeFocused();
        await expect(input).toContainText(name);
        await expect(input).toHaveJSProperty('value', code);
        return;
    }
    await input.fill(code);
    const option = dialog.getByRole('listbox').getByRole('option').first();
    await expect(option).not.toContainText(code);
    await expect(option).toContainText(name);
    if (field === 'profession_code') {
        const group = dialog.getByRole('listbox').locator('.profession-category-title').first();
        await expect(group).toBeVisible();
        await expect(group).toHaveText(/^[^\p{L}]*\p{Lu}/u);
        await expect(option).toHaveAttribute('aria-description', /\S/u);
    }
    await expect(input).toHaveAttribute('aria-activedescendant', await option.getAttribute('id'));
    await input.press('Enter');
    await expect(input).toHaveValue(name);
}

async function expectCodes(dialog, selection) {
    for (const [field, value] of Object.entries(selection)) {
        if (field === 'profession_code') await expect(dialog.locator('input[type=hidden][name=profession_code]')).toHaveValue(value);
        else await expect(dialog.locator('#candidate-resume-' + field)).toHaveJSProperty('value', value);
    }
}

test('resume versions preserve occupation codes and authored text across language changes and PDF or file saves', async ({ page }, testInfo) => {
    await page.setViewportSize({ width: 320, height: 900 });
    await registerCandidate(page, 'occupation-resume-' + testInfo.project.name + '@example.test');
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    page.on('console', (message) => {
        if (message.type() === 'error' || message.text().includes('[Vue warn]')) errors.push(message.text() + ' ' + message.location().url);
    });
    await page.goto('/candidate/resumes');
    const title = 'Software portfolio';
    const main = page.getByRole('main');
    const dialog = page.getByRole('dialog');
    await main.getByRole('button', { name: 'Add resume', exact: true }).click();
    await dialog.locator('#candidate-resume-title').fill(title);
    await dialog.locator('#candidate-resume-language').selectOption('lt');
    await choose(dialog, 'profession_code', '251203', 'Software developer');
    await expect(dialog.getByRole('button', { name: /^Professional category /u })).toContainText('IT, programming and data');
    await expect(dialog.getByRole('button', { name: /^Subcategory /u })).toContainText('Software developers');
    await expectCodes(dialog, developer);
    await dialog.getByRole('button', { name: 'Build a resume', exact: true }).click();
    await dialog.locator('#candidate-resume-name').fill('Aistė Petrauskė');
    const headline = dialog.locator('#candidate-resume-headline');
    await headline.fill('My original title');
    await expectCodes(dialog, developer);
    expect(await horizontalOverflow(page)).toBe(0);
    const audit = await new AxeBuilder({ page }).include('dialog')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(audit.violations).toEqual([]);
    await dialog.getByRole('button', { name: 'Preview', exact: true }).click();
    const draft = responseFor(page, 'POST', api + '/preview');
    await dialog.getByRole('button', { name: 'Preview PDF', exact: true }).click();
    const preview = await draft;
    expect(preview.request().postDataJSON()).toMatchObject({ ...developer, language: 'lt' });
    expect(preview.status()).toBe(200);
    expect((await preview.body()).subarray(0, 5).toString()).toBe('%PDF-');
    const built = responseFor(page, 'POST', api);
    await dialog.getByRole('button', { name: 'Save resume', exact: true }).click();
    const { data: resume } = await jsonFrom(await built, 201);
    expect(resume.versions[0]).toMatchObject({ ...developer, occupation_label: 'Software developer' });
    await expect(dialog).toHaveCount(0);
    await page.reload();
    const card = main.getByRole('listitem').filter({ has: page.getByRole('heading', { name: title, exact: true }) });
    await expect(card).toContainText('Software developer');
    await page.setViewportSize({ width: 768, height: 1024 });

    // Let the real locale request finish while the modal is open and the candidate has unsaved edits.
    const release = Promise.withResolvers();
    await page.route('**/api/v1/auth/preferences/language', async (route) => {
        await release.promise;
        await route.continue();
    }, { times: 1 });
    try {
        await selectInterfaceLanguage(page.getByTestId('interface-language'), 'lt');
        await card.getByRole('button', { name: 'New version', exact: true }).click();
        await expectCodes(dialog, developer);
        await expect(dialog.getByRole('button', { name: /^Professional category /u })).toContainText('IT, programming and data');
        await expect(dialog.getByRole('button', { name: /^Subcategory /u })).toContainText('Software developers');
        await expect(dialog.getByRole('combobox', { name: 'Standard profession' })).toHaveValue('Software developer');
        await expect(headline).toHaveValue('My original title');
        await headline.fill('An unsaved title');
    } finally {
        release.resolve();
    }
    await expect(page.locator('html')).toHaveAttribute('lang', 'lt');
    await expect(headline).toHaveValue('An unsaved title');
    await expectCodes(dialog, developer);
    await expect(dialog.getByRole('combobox', { name: 'Standartinė profesija' })).toHaveValue('Programinės įrangos kūrėjas');
    await expect(dialog.getByRole('button', { name: /^Subkategorija /u })).toContainText('Programinės įrangos kūrėjai');
    await expect(dialog.getByRole('button', { name: /^Profesinė kategorija /u })).toContainText('IT, programavimas ir duomenys');
    expect(await horizontalOverflow(page)).toBe(0);
    await dialog.locator('[data-form-field=category_key] .form-clear-button').click();
    for (const field of Object.keys(developer)) await expect(dialog.locator('#candidate-resume-' + field)).toHaveJSProperty('value', '');
    await choose(dialog, 'subcategory_code', '2240', 'Paramedikai');
    const group = { category_key: 'medical', subcategory_code: '2240' };
    await expectCodes(dialog, group);
    await dialog.getByRole('button', { name: 'Įkelti failą', exact: true }).click();
    await dialog.locator('input[type=file]').setInputFiles({ name: 'new.pdf', mimeType: 'application/pdf', buffer: pdfDocument() });
    const uploaded = responseFor(page, 'POST', api + '/' + resume.id + '/versions');
    await dialog.getByRole('button', { name: 'Išsaugoti gyvenimo aprašymą', exact: true }).click();
    const { data: { versions } } = await jsonFrom(await uploaded, 201);
    expect(versions[0]).toMatchObject({ ...group, profession_code: null, content: null, occupation_label: 'Paramedikai' });
    expect(versions[1]).toMatchObject({ ...developer, content: { headline: 'My original title' } });
    await expect(dialog).toHaveCount(0);
    await expect(card).toContainText('Programinės įrangos kūrėjas');
    await expect(card).toContainText('Paramedikai');
    await page.setViewportSize({ width: 1440, height: 900 });
    await card.getByRole('button', { name: 'Nauja versija', exact: true }).click();
    await expectCodes(dialog, group);
    await expect(dialog.getByRole('button', { name: /^Subkategorija /u })).toContainText('Paramedikai');
    await expect(dialog.getByRole('button', { name: /^Profesinė kategorija /u })).toContainText('Medicina, odontologija ir farmacija');
    await expect(dialog.locator('#candidate-resume-profession_code')).toHaveValue('');
    await expect(dialog.locator('input[type=file]')).toBeAttached();
    expect(await horizontalOverflow(page)).toBe(0);
    expect(errors).toEqual([]);
});

test('a rejected branch focuses the profession field and a longer translated selection can be saved on mobile', async ({ page }, testInfo) => {
    await page.setViewportSize({ width: 320, height: 900 });
    await registerCandidate(page, 'occupation-validation-' + testInfo.project.name + '@example.test');
    await page.goto('/candidate/resumes');
    const title = 'Teaching portfolio';
    const dialog = page.getByRole('dialog');
    const profession = dialog.locator('#candidate-resume-profession_code');
    await page.getByRole('button', { name: 'Add resume', exact: true }).click();
    await dialog.locator('#candidate-resume-title').fill(title);
    await choose(dialog, 'subcategory_code', '2512', 'Software developers');
    await choose(dialog, 'profession_code', '251203', 'Software developer');
    await dialog.getByRole('button', { name: 'Build a resume', exact: true }).click();
    await dialog.locator('#candidate-resume-name').fill('Aistė Petrauskė');
    await dialog.getByRole('button', { name: 'Preview', exact: true }).click();
    await page.route('**' + api, (route) => route.continue({
        postData: JSON.stringify({ ...route.request().postDataJSON(), profession_code: '251901' }),
    }), { times: 1 });
    const rejected = responseFor(page, 'POST', api);
    const save = dialog.getByRole('button', { name: 'Save resume', exact: true });
    await save.click();
    expect((await rejected).status()).toBe(422);
    await expect(profession).toBeFocused();
    await expect(profession).toHaveAttribute('aria-invalid', 'true');
    await expect(dialog.locator('#candidate-resume-profession_code-error')).toContainText('Choose an option from the selected occupational branch.');
    await profession.press('Escape');
    await dialog.locator('[data-form-field=category_key] .form-clear-button').click();
    await expect(profession).not.toHaveAttribute('aria-invalid', 'true');
    await expect(dialog.getByRole('alert')).toHaveCount(0);
    const longName = 'Head of a small educational institution (excluding preschool education, pre-primary education and day care for children)';
    await choose(dialog, 'profession_code', '134505', longName);
    await dialog.getByRole('button', { name: 'Upload a file', exact: true }).click();
    await dialog.locator('input[type=file]').setInputFiles({ name: 'education.pdf', mimeType: 'application/pdf', buffer: pdfDocument() });
    await expect(profession).not.toHaveAttribute('aria-invalid', 'true');
    const uploaded = responseFor(page, 'POST', api);
    await save.click();
    const { data: { versions } } = await jsonFrom(await uploaded, 201);
    expect(versions[0]).toMatchObject({ subcategory_code: '1345', profession_code: '134505', occupation_label: longName });
    await expect(page.getByText(longName, { exact: true })).toBeVisible();
    expect(await horizontalOverflow(page)).toBe(0);
});
