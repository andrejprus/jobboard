import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { readFile } from 'node:fs/promises';
import { expectPageReadyForContrast, horizontalOverflow, pdfDocument, registerCandidate, selectInterfaceLanguage, sessionHeaders, signIn } from './helpers';
import { jsonFrom, responseFor } from './employer-helpers';

async function create(page, path, data) {
    const csrf = (await page.context().cookies()).find(({ name }) => name === 'XSRF-TOKEN');
    const headers = { ...sessionHeaders(page), 'X-XSRF-TOKEN': decodeURIComponent(csrf.value) };
    return (await jsonFrom(await page.request.post(path, { headers, data }), 201)).data;
}

const activate = (button, touch) => touch ? button.tap() : button.press('Enter');

test('inline editor retains a failed save, retries once and preserves the job search link and filters', async ({ page, hasTouch }) => {
    if (hasTouch) await page.setViewportSize({ width: 320, height: 800 });
    await signIn(page, 'seeker', '/candidate');
    const url = '/api/v1/candidate/saved-searches';
    const original = 'Search ' + Date.now();
    const search = await create(page, url, { title: original, q: 'Engineer', work_mode: 'remote' });
    const path = url + '/' + search.id;
    await page.goto('/candidate/saved-searches');
    const trigger = page.getByRole('button', { name: 'Edit · ' + original, exact: true });
    const href = await page.getByRole('link', { name: original, exact: true }).getAttribute('href');
    const requests = [];
    page.on('request', request => {
        if (request.method() === 'PATCH' && new URL(request.url()).pathname === path) requests.push(request.postDataJSON());
    });
    await activate(trigger, hasTouch);
    const input = page.getByRole('textbox', { name: 'Name this search', exact: true });
    await expect(input).toBeFocused();
    await input.fill('Discard me');
    await input.press('Escape');
    await expect(trigger).toBeFocused();
    expect(requests).toEqual([]);
    await activate(trigger, hasTouch);
    const title = 'Inžinerija ' + search.id;
    await input.fill(title);
    await page.getByRole('heading', { level: 1 }).click();
    await expect(input).toHaveValue(title);
    await page.route('**' + path, route => route.abort('failed'), { times: 1 });
    const editor = page.locator('.form-editable').filter({ has: input });
    await activate(editor.getByRole('button', { name: 'Save', exact: true }), hasTouch);
    await expect(input).toHaveValue(title);
    await expect(input).toBeFocused();
    await expect(input).toHaveAttribute('aria-invalid', 'true');
    await expect(editor.getByRole('alert')).toBeVisible();
    await expect(editor.getByRole('button', { name: 'Retry' })).toBeVisible();
    expect(await horizontalOverflow(page)).toBe(0);
    await expectPageReadyForContrast(page);
    const audit = await new AxeBuilder({ page }).include('.form-editable')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(audit.violations).toEqual([]);
    const done = responseFor(page, 'PATCH', path);
    if (hasTouch) await editor.getByRole('button', { name: 'Retry' }).tap();
    else await input.press('Enter');
    const { data } = await jsonFrom(await done);
    expect(data.filters).toEqual(search.filters);
    expect(requests).toEqual([{ title }, { title }]);
    const link = page.getByRole('link', { name: title, exact: true });
    await expect(link).toHaveAttribute('href', href);
    await page.reload();
    await expect(link).toHaveAttribute('href', href);
});

test('employer can change a candidate search name while retaining its scope and filters', async ({ page, hasTouch }) => {
    await signIn(page, 'employer', '/employer');
    const url = '/api/v1/employer/saved-searches';
    const name = 'Designers ' + Date.now();
    const search = await create(page, url, { name, filters: { search: 'UX' } });
    await page.goto('/employer/saved-searches');
    await activate(page.getByRole('button', { name: 'Edit · ' + name }), hasTouch);
    const input = page.getByRole('textbox', { name: 'Search name' });
    const title = 'New ' + name;
    await input.fill(title);
    const response = responseFor(page, 'PATCH', url + '/' + search.id);
    await input.press('Enter');
    expect((await jsonFrom(await response)).data.filters).toEqual(search.filters);
    await expect(page.getByRole('link', { name: title })).toBeVisible();
    await page.reload();
    await expect(page.getByRole('link', { name: title })).toBeVisible();
    expect(await horizontalOverflow(page)).toBe(0);
});

test('company search editing works within the dialog without submitting its creation form', async ({ page, hasTouch }) => {
    await signIn(page, 'seeker', '/candidate');
    const url = '/api/v1/candidate/company-searches';
    const title = 'Studios ' + Date.now();
    const search = await create(page, url, { title, work_mode: 'remote' });
    await page.goto('/companies');
    const open = page.getByRole('button', { name: 'Saved company searches' });
    await open.click();
    const dialog = page.getByRole('dialog', { name: 'Saved company searches' });
    const button = dialog.getByRole('button', { name: 'Edit · ' + title });
    await activate(button, hasTouch);
    const field = dialog.getByTestId('editable-input');
    await field.fill('Temporary');
    await dialog.getByTestId('editable-save').press('Escape');
    await expect(dialog).toBeVisible();
    await activate(button, hasTouch);
    await field.fill('New ' + title);
    const response = responseFor(page, 'PATCH', url + '/' + search.id);
    await activate(dialog.getByTestId('editable-save'), hasTouch);
    expect((await jsonFrom(await response)).data.filters).toEqual(search.filters);
    await expect(dialog.getByRole('button', { name: 'New ' + title, exact: true })).toBeVisible();
    await page.reload();
    await open.click();
    await expect(dialog.getByRole('button', { name: 'New ' + title, exact: true })).toBeVisible();
    expect(await horizontalOverflow(page)).toBe(0);
});

test('a PDF resume keeps its file and visibility after a title edit and reload', async ({ page, hasTouch }) => {
    await signIn(page, 'seeker', '/candidate/resumes');
    const name = 'CV ' + Date.now();
    await page.getByRole('button', { name: 'Add resume', exact: true }).click();
    const dialog = page.getByRole('dialog', { name: 'Add resume' });
    await dialog.getByRole('textbox', { name: 'Resume title', exact: true }).fill(name);
    await dialog.locator('input[type="file"]').setInputFiles({ name: 'resume.pdf', mimeType: 'application/pdf', buffer: pdfDocument() });
    const uploaded = responseFor(page, 'POST', '/api/v1/candidate/resumes');
    await dialog.getByRole('button', { name: 'Save resume', exact: true }).click();
    const { data: original } = await jsonFrom(await uploaded, 201);
    expect(original.language).toBe('en');
    await activate(page.getByRole('button', { name: 'Edit · ' + name }), hasTouch);
    await page.getByRole('textbox', { name: 'Resume title' }).fill('Updated ' + name);
    const renamed = responseFor(page, 'PATCH', '/api/v1/candidate/resumes/' + original.id);
    await activate(page.getByTestId('editable-save'), hasTouch);
    const response = await renamed;
    expect(response.request().postDataJSON()).toEqual({ title: 'Updated ' + name });
    const { data } = await jsonFrom(response);
    expect(data.visibility).toBe(original.visibility);
    expect(data.versions.map(row => row.id)).toEqual(original.versions.map(row => row.id));
    await page.reload();
    await expect(page.getByRole('heading', { name: 'Updated ' + name })).toBeVisible();
    expect(await horizontalOverflow(page)).toBe(0);
});

test('changing interface language updates every inline action and keeps the draft at 320px', async ({ page }) => {
    test.slow();
    await registerCandidate(page, 'editable-' + Date.now() + '@example.test');
    await create(page, '/api/v1/candidate/saved-searches', { title: 'My search', q: 'Engineer' });
    await page.goto('/candidate/saved-searches');
    await page.setViewportSize({ width: 320, height: 840 });
    await page.getByRole('button', { name: 'Edit · My search' }).click();
    const field = page.getByTestId('editable-input');
    await field.fill('A new title');
    const { data: languages } = await jsonFrom(await page.request.get('/api/v1/public/languages'));
    expect(languages.length).toBeGreaterThanOrEqual(12);
    for (const { code } of languages) {
        const catalog = JSON.parse(await readFile(new URL('../../resources/js/localization/locales/' + code + '.json', import.meta.url), 'utf8'));
        await selectInterfaceLanguage(page.getByTestId('interface-language'), code);
        await expect(page.locator('html')).toHaveAttribute('lang', code);
        await expect(field).toHaveValue('A new title');
        await expect(field).toHaveAccessibleName(catalog['candidate.ui.name-this-search']);
        await expect(page.getByTestId('editable-save')).toHaveAccessibleName(catalog['components.editable.save']);
        await expect(page.getByTestId('editable-cancel')).toHaveAccessibleName(catalog['components.editable.cancel']);
        expect(await horizontalOverflow(page)).toBe(0);
    }
    await page.getByTestId('editable-cancel').click();
    await expect(page.getByRole('link', { name: 'My search', exact: true })).toBeVisible();
    await expect(page.getByTestId('editable-edit')).toBeFocused();
});
