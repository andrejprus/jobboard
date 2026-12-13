import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { horizontalOverflow, selectInterfaceLanguage, sessionHeaders, signIn } from './helpers';
import { jsonFrom, responseFor } from './employer-helpers';
import { applyJobPicker, openJobPicker } from './job-picker';

test.use({ serviceWorkers: 'block' });

const employerPath = '/api/v1/employer/profession-suggestions';
const adminPath = '/api/v1/admin/profession-suggestions';
const catalog = '/api/v1/public/references/professions';

async function language(page, code) {
    await selectInterfaceLanguage(page.getByTestId('interface-language'), code);
    await expect(page.locator('html')).toHaveAttribute('lang', code);
}

function collectErrors(page, errors) {
    page.on('pageerror', (error) => errors.push(error.message));
    page.on('console', (message) => {
        if (message.type() === 'error' || message.text().includes('[Vue warn]')) errors.push(message.text());
    });
    page.on('response', (response) => {
        if (response.status() >= 400) errors.push(response.status() + ' ' + new URL(response.url()).pathname);
    });
}

async function audit(page, selector) {
    await expect(page.locator(selector).locator('iframe')).toHaveCount(0);
    await page.evaluate(() => document.fonts.ready.then(() => undefined));
    const { violations } = await new AxeBuilder({ page }).include(selector)
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(violations).toEqual([]);
    expect(await horizontalOverflow(page)).toBe(0);
    await expect(page.locator('form form')).toHaveCount(0);
}

async function openQueue(page, errors) {
    const categories = responseFor(page, 'GET', '/api/v1/admin/references/categories');
    await signIn(page, 'admin', '/admin/references');
    collectErrors(page, errors);
    await jsonFrom(await categories);
    await page.getByRole('combobox', { name: 'Reference list', exact: true }).selectOption('professions');
    const queue = page.getByTestId('profession-suggestions');
    const loaded = responseFor(page, 'GET', adminPath);
    await queue.getByRole('button', { name: 'Profession suggestions', exact: true }).press('Enter');
    await jsonFrom(await loaded);
    return queue;
}

async function review(page, queue, title, action) {
    const row = queue.getByRole('article').filter({ hasText: title });
    await row.getByRole('button', { name: 'Review decision', exact: true }).click();
    await row.locator(`input[name="status"][value="${action}"]`).check();
    return row;
}

async function saveDecision(page, row, id) {
    const request = responseFor(page, 'PATCH', adminPath + '/' + id);
    await row.getByRole('button', { name: 'Save decision', exact: true }).click();
    return (await jsonFrom(await request)).data;
}

test('the editor keeps a vacancy draft while an employer suggests a profession and an administrator approves it', async ({ browser, baseURL, page }, testInfo) => {
    const errors = [];
    const name = 'Optical simulation designer ' + testInfo.project.name;
    const alias = 'Photonic model designer ' + testInfo.project.name;
    const description = 'Develops optical simulations for sensor design.';
    const reason = 'Our product team needs optical design expertise.';
    await page.setViewportSize({ width: 320, height: 900 });
    await signIn(page, 'employer', '/employer/jobs/new');
    collectErrors(page, errors);
    const title = page.locator('#job-form-title');
    await title.fill('Open vacancy draft');
    const { data: choices } = await jsonFrom(await page.request.get(catalog + '?q=251203&locale=en'));
    const { category_id, subcategory_id } = choices[0];
    const picker = await openJobPicker(page);
    await picker.getByRole('searchbox').fill('Software developers');
    await picker.locator(`[data-occupation-kind="subcategories"] [data-occupation-id="${subcategory_id}"]`).check();
    await applyJobPicker(picker);
    await expect(page.locator('#job-form-category_id')).toHaveAttribute('value', String(category_id));
    const open = page.getByRole('button', { name: 'Suggest a new profession', exact: true });
    await expect(open.locator('svg')).toHaveCount(1);
    await open.press('Enter');
    const form = page.getByTestId('profession-suggestion');
    const field = form.locator('#suggestion-name');
    await expect(field).toBeFocused();
    await expect(form.locator('#suggestion-description')).toHaveAccessibleName(/Description/);
    await expect(form.locator('#suggestion-locale')).toHaveAccessibleName(/Language of the suggestion/);
    await expect(form.locator('#suggestion-category')).toHaveAttribute('value', String(category_id));
    await expect(form.locator('#suggestion-subcategory')).toHaveAttribute('value', String(subcategory_id));
    const send = form.getByRole('button', { name: 'Send for review', exact: true });
    await expect(send).toBeEnabled();
    await expect(page.locator('form form')).toHaveCount(0);
    await send.click();
    await expect(field).toHaveAttribute('aria-invalid', 'true');
    await field.fill('Software developer');
    await expect(field).not.toHaveAttribute('aria-invalid', 'true');
    const matches = form.getByRole('status').filter({ hasText: 'Possible matches' });
    await expect(matches).toContainText('Software developer');
    await expect(matches).not.toContainText('251203');
    await field.fill(name);
    await form.locator('#suggestion-description').fill(description);
    const aliases = form.locator('#suggestion-aliases');
    const skills = form.locator('#suggestion-skills');
    await aliases.fill(alias + '\n' + alias.toUpperCase());
    await expect(aliases).toHaveAttribute('aria-invalid', 'true');
    await expect(form.locator('#suggestion-aliases-error')).toContainText('Enter each item only once.');
    await aliases.fill(alias);
    await expect(aliases).not.toHaveAttribute('aria-invalid', 'true');
    await skills.fill('Optics\n' + 'x'.repeat(151));
    await expect(skills).toHaveAttribute('aria-invalid', 'true');
    await expect(form.locator('#suggestion-skills-error')).toContainText('Keep the character count at or below 150.');
    await form.locator('#suggestion-justification').fill(reason);
    await language(page, 'lt');
    await expect(form.locator('#suggestion-locale')).toHaveValue('en');
    await expect(form.locator('#suggestion-subcategory')).toHaveAttribute('value', String(subcategory_id));
    await expect(form.locator('#suggestion-category')).toContainText('IT, programavimas ir duomenys');
    await expect(form.locator('#suggestion-description')).toHaveAccessibleName(/Aprašymas/);
    await expect(form.locator('#suggestion-skills-error')).toContainText('Didžiausias ženklų skaičius – 150.');
    await skills.fill('Optics\nRay tracing');
    await expect(skills).not.toHaveAttribute('aria-invalid', 'true');
    await expect(field).toHaveValue(name);
    await expect(title).toHaveValue('Open vacancy draft');
    expect(await horizontalOverflow(page)).toBe(0);
    await form.locator('#suggestion-name').scrollIntoViewIfNeeded();
    await page.screenshot({ path: testInfo.outputPath('profession-employer-320.png'), animations: 'disabled' });
    await language(page, 'en');
    const saved = responseFor(page, 'POST', employerPath);
    await send.click();
    const { data: suggestion } = await jsonFrom(await saved, 201);
    expect(suggestion).toMatchObject({
        profession_name: name, category_id, subcategory_id, description, locale: 'en', justification: reason,
        alternative_names: [alias], suggested_skills: ['Optics', 'Ray tracing'], status: 'pending', profession_id: null,
    });
    await expect(page.getByText('Your suggestion was sent for review.', { exact: true })).toBeVisible();
    await expect(open).toBeFocused();
    await expect(title).toHaveValue('Open vacancy draft');
    await expect(page.locator('#job-form-subcategory_id')).toHaveAttribute('value', String(subcategory_id));
    await expect(page.locator('#job-form-profession_id')).toHaveValue('');
    expect((await jsonFrom(await page.request.get(catalog, { params: { q: alias } }))).data).toEqual([]);

    const adminContext = await browser.newContext({ baseURL, viewport: { width: 1440, height: 900 } });
    try {
        const admin = await adminContext.newPage();
        const queue = await openQueue(admin, errors);
        const row = await review(admin, queue, name, 'create');
        for (const label of ['Description', 'Why is this profession needed?', 'Suggested skills', 'Alternative names']) {
            await expect(row.getByText(label, { exact: true })).toBeVisible();
        }
        await expect(row).toContainText(reason);
        await expect(row).toContainText('Optics, Ray tracing');
        await row.locator('#suggestion-note').fill('Reviewed the occupation and its alternatives.');
        await language(admin, 'lt');
        await expect(row.locator('#suggestion-decision')).toBeChecked();
        for (const label of ['Aprašymas', 'Kodėl reikia šios profesijos?', 'Siūlomi įgūdžiai', 'Kiti pavadinimai']) {
            await expect(row.getByText(label, { exact: true })).toBeVisible();
        }
        await expect(row.locator('#suggestion-note')).toHaveValue('Reviewed the occupation and its alternatives.');
        await expect(row).toContainText(name);
        await language(admin, 'en');
        await audit(admin, '[data-test="profession-suggestions"]');
        const approved = await saveDecision(admin, row, suggestion.id);
        expect(approved.status).toBe('approved');
        expect(approved.profession_id).toBeGreaterThan(0);
        await expect(row).toHaveCount(0);
        await queue.locator('#suggestion-status').selectOption('approved');
        await expect(row).toContainText('Reviewed the occupation and its alternatives.');
        await expect(row.getByRole('button', { name: 'Review decision' })).toHaveCount(0);
        const accepted = await jsonFrom(await admin.request.get(catalog, { params: { q: alias } }));
        expect(accepted.data[0]).toMatchObject({ name, id: approved.profession_id, subcategory_id, category_id });
    } finally {
        await adminContext.close();
    }
    const lookup = page.locator('#job-form-profession_id');
    await lookup.fill(alias);
    await expect(page.getByRole('listbox').getByRole('option').first()).toContainText(name);
    await lookup.press('Enter');
    await expect(lookup).toHaveValue(name);
    await expect(title).toHaveValue('Open vacancy draft');
    await open.press('Enter');
    await field.fill(name);
    await form.locator('#suggestion-description').fill(description);
    await aliases.fill(alias);
    await skills.fill('Optics\nRay tracing');
    await form.locator('#suggestion-justification').fill(reason);
    const repeated = responseFor(page, 'POST', employerPath);
    await send.click();
    expect((await jsonFrom(await repeated)).data).toMatchObject({ id: suggestion.id, status: 'approved' });
    await expect(page.getByRole('status').filter({ hasText: /^Approved$/u })).toBeVisible();
    await expect(lookup).toHaveValue(name);
    expect(errors).toEqual([]);
});

test('the review queue links a catalog synonym and requires a reason before rejection', async ({ page, browser, baseURL }, testInfo) => {
    const errors = [];
    const context = await browser.newContext({ baseURL });
    const suggestionName = 'Programuotojas';
    const rejected = 'Temporary proposal ' + testInfo.project.name;
    let first, second, existingId;
    try {
        const employer = await context.newPage();
        await signIn(employer, 'employer', '/employer/jobs/new');
        await expect(employer.locator('#job-form-title')).toBeVisible();
        const { data } = await jsonFrom(await employer.request.get(catalog + '?q=251203&locale=en'));
        const { id, category_id, subcategory_id } = data[0];
        existingId = id;
        const csrf = (await context.cookies()).find(({ name }) => name === 'XSRF-TOKEN');
        const headers = { ...sessionHeaders(employer), 'X-XSRF-TOKEN': decodeURIComponent(csrf.value) };
        const add = async (profession_name) => (await jsonFrom(await employer.request.post(employerPath, { headers, data: {
            profession_name, category_id, subcategory_id, description: 'Role for a development team.',
            locale: 'lt', justification: 'New position for our platform ' + testInfo.project.name,
        } }), 201)).data;
        first = await add(suggestionName);
        second = await add(rejected);
    } finally {
        await context.close();
    }
    await page.setViewportSize({ width: 320, height: 900 });
    const queue = await openQueue(page, errors);
    const link = await review(page, queue, suggestionName, 'link');
    await expect(link).toContainText('Software developer');
    await expect(link).not.toContainText('251203');
    await expect(link.getByText('Possible matches in the catalog', { exact: true })).toBeVisible();
    const field = link.locator('#suggestion-existing');
    await expect(field).toHaveAccessibleName(/Profession/);
    await field.fill('251203');
    await expect(page.getByRole('listbox').getByRole('option').first()).toContainText('Software developer');
    await field.press('Enter');
    await expect(field).toHaveValue('Software developer');
    await audit(page, '[data-test="profession-suggestions"]');
    await field.scrollIntoViewIfNeeded();
    await page.screenshot({ path: testInfo.outputPath('profession-admin-320.png'), animations: 'disabled' });
    expect(await saveDecision(page, link, first.id)).toMatchObject({ status: 'approved', profession_id: existingId });
    await expect(link).toHaveCount(0);
    const reject = await review(page, queue, rejected, 'reject');
    const note = reject.locator('#suggestion-note');
    await reject.getByRole('button', { name: 'Save decision', exact: true }).click();
    await expect(note).toHaveAttribute('aria-invalid', 'true');
    await note.fill('This name is specific to one company.');
    await expect(note).not.toHaveAttribute('aria-invalid', 'true');
    expect(await saveDecision(page, reject, second.id)).toMatchObject({ status: 'rejected', profession_id: null });
    await expect(reject).toHaveCount(0);
    await queue.locator('#suggestion-status').selectOption('rejected');
    await expect(reject).toContainText('This name is specific to one company.');
    expect(errors).toEqual([]);
});

test('employer can select a branch independently of the vacancy and cancel the accessible form', async ({ page }) => {
    const errors = [];
    await page.setViewportSize({ width: 320, height: 900 });
    await signIn(page, 'employer', '/employer/jobs/new');
    collectErrors(page, errors);
    const open = page.getByRole('button', { name: 'Suggest a new profession', exact: true });
    const form = page.getByTestId('profession-suggestion');
    const category = page.locator('#job-form-category_id');
    const selected = await category.getAttribute('value');
    await open.press('Enter');
    await form.getByRole('button', { name: 'Send for review', exact: true }).click();
    await expect(form.locator('#suggestion-category')).toHaveAttribute('aria-invalid', 'true');
    await expect(form.locator('#suggestion-subcategory')).toHaveAttribute('aria-invalid', 'true');
    const { data: choices } = await jsonFrom(await page.request.get(catalog + '?q=251203&locale=en'));
    const picker = await openJobPicker(page, form.locator('#suggestion-subcategory'));
    await picker.getByRole('searchbox').fill('Software developers');
    await picker.locator(`[data-occupation-kind="subcategories"] [data-occupation-id="${choices[0].subcategory_id}"]`).check();
    await applyJobPicker(picker);
    await expect(form.locator('#suggestion-category')).toHaveAttribute('value', String(choices[0].category_id));
    await expect(form.locator('#suggestion-subcategory')).toHaveAttribute('value', String(choices[0].subcategory_id));
    await expect(form.locator('#suggestion-category')).not.toHaveAttribute('aria-invalid', 'true');
    await expect(form.locator('#suggestion-subcategory')).not.toHaveAttribute('aria-invalid', 'true');
    await expect(form.locator('#suggestion-justification')).toHaveAccessibleName(/Why is this profession needed/);
    await expect(form.locator('#suggestion-skills')).toHaveAccessibleName(/Suggested skills/);
    await expect(form.locator('#suggestion-aliases')).toHaveAccessibleName(/Alternative names/);
    await audit(page, '[data-test="profession-suggestion"]');
    await form.getByRole('button', { name: 'Cancel', exact: true }).press('Enter');
    await expect(open).toBeFocused();
    expect(await category.getAttribute('value')).toBe(selected);
    await expect(form).toHaveCount(0);
    expect(errors).toEqual([]);
});
