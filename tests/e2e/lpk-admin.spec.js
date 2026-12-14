import AxeBuilder from '@axe-core/playwright';
import { readFile } from 'node:fs/promises';
import { expect, test } from '@playwright/test';
import { expectPageReadyForContrast, horizontalOverflow, selectInterfaceLanguage, sessionHeaders, signIn } from './helpers';

const api = '/api/v1/admin/references';
const editor = (page) => page.locator('form[aria-labelledby="reference-title"]');
const title = (page, locale) => editor(page).locator(`textarea[name="labels.${locale}"]`);
const search = (page) => page.getByRole('combobox', { name: 'Search', exact: true });
const selectKind = (page, kind) => page.getByRole('combobox', { name: 'Reference list', exact: true }).selectOption(kind);
const save = (page) => editor(page).getByRole('button', { name: 'Save entry', exact: true });

async function headers(page) {
    const csrf = (await page.context().cookies()).find(({ name }) => name === 'XSRF-TOKEN');
    return { ...sessionHeaders(page), 'X-XSRF-TOKEN': decodeURIComponent(csrf.value) };
}

function responseFor(page, method, path, query) {
    return page.waitForResponse((response) => {
        const url = new URL(response.url());
        return response.request().method() === method && url.pathname === path
            && (query === undefined || url.searchParams.get('q') === query);
    });
}

async function find(page, kind, query, code = query) {
    const response = responseFor(page, 'GET', `${api}/${kind}`, query);
    await search(page).fill(query);
    const result = await response;
    expect(result.status()).toBe(200);
    const rows = (await result.json()).data;
    expect(rows.length).toBeLessThanOrEqual(20);
    const row = rows.find((entry) => entry.code === code);
    expect(row, `Missing ${code} in ${kind}`).toBeDefined();
    await expect(page.locator(`#reference-edit-${row.id}`)).toBeAttached();
    return row;
}

async function edit(page, entry) {
    const button = page.locator(`#reference-edit-${entry.id}`);
    await expect(button).toBeAttached();
    const collapsed = page.locator('details.ui-table-card:not([open])').filter({ has: button });
    if (await collapsed.count()) await collapsed.locator('summary').press('Enter');
    await button.press('Enter');
    await expect(editor(page)).toBeFocused();
    await expect(editor(page).locator('[name="code"]')).toHaveCount(0);
}

async function submit(page, method, path, status = 200) {
    const saved = responseFor(page, method, path);
    await save(page).click();
    const response = await saved;
    expect(response.status(), await response.text()).toBe(status);
    await expect(editor(page)).toHaveCount(0);
    await expect(page.getByText('Change saved.', { exact: true })).toBeVisible();
    return response;
}

function watchErrors(page) {
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    page.on('console', (message) => { if (message.type() === 'error') errors.push(message.text()); });
    return errors;
}

test('official occupations retain source fields, unsaved edits and leading zeros across languages', async ({ page, browserName }) => {
    const reads = [];
    page.on('request', (request) => {
        const url = new URL(request.url());
        if (request.method() === 'GET' && /\/references\/(categories|subcategories|professions)$/.test(url.pathname)) reads.push(url);
    });
    await signIn(page, 'admin', '/admin/references');
    const errors = watchErrors(page);
    await selectKind(page, 'professions');
    await expect(page.getByTestId('page-next')).toBeEnabled();
    await page.getByTestId('page-next').click();
    await expect(page.getByTestId('page-prev')).toBeEnabled();
    const leading = await find(page, 'professions', '011001');
    await edit(page, leading);
    await expect(editor(page).locator('#reference-parent')).toHaveValue('Commissioned officers in the armed forces');
    await expect(title(page, 'lt')).toHaveValue('Ginkluotųjų pajėgų karininkas');
    await editor(page).getByRole('button', { name: 'Cancel', exact: true }).press('Enter');
    await expect(page.locator(`#reference-edit-${leading.id}`)).toBeFocused();

    const record = await find(page, 'professions', '251203');
    expect(record.lpk).toBe(true);
    expect(record.missing_locales).toEqual([]);
    await edit(page, record);
    await expect(editor(page).locator('textarea[name^="labels."]')).toHaveCount(12);
    for (const selector of ['textarea[name="name"]', '#reference-parent', 'textarea[name="labels.lt"]']) {
        await expect(editor(page).locator(selector)).toHaveJSProperty('readOnly', true);
    }
    await expect(title(page, 'lt')).toHaveValue('Programinės įrangos kūrėjas');
    await expect(editor(page).locator('#reference-parent')).toHaveValue('Software developers');
    await expect(title(page, 'en')).toHaveValue('Software developer');
    await page.getByRole('button', { name: 'Occupation links', exact: true }).click();
    await expect(page.locator('#occupation-link-kind')).toHaveValue('essential_skill');
    await expect(page.locator('#occupation-link-kind option[value="category"]')).toHaveCount(0);
    await expect(page.locator('#occupation-link-targets')).toBeVisible();

    const manual = 'Software release developer';
    await title(page, 'en').fill(manual);
    await title(page, 'de').fill('');
    await title(page, 'de').press('Tab');
    await expect(title(page, 'de')).toHaveAttribute('aria-invalid', 'true');
    await expect(editor(page)).toContainText('Fill in this field to continue.');
    await selectInterfaceLanguage(page.getByTestId('interface-language'), 'lt');
    await expect(page.locator('html')).toHaveAttribute('lang', 'lt');
    await expect(editor(page)).toContainText('Užpildykite šį lauką, kad galėtumėte tęsti.');
    await expect(editor(page).locator('#reference-parent')).toHaveValue('Programinės įrangos kūrėjai');
    await expect(title(page, 'en')).toHaveValue(manual);
    await expect(page.locator('#reference-search')).toHaveValue('251203');
    await title(page, 'de').fill(record.labels.de);
    await expect(title(page, 'de')).not.toHaveAttribute('aria-invalid', 'true');
    await selectInterfaceLanguage(page.getByTestId('interface-language'), 'en');
    await expect(page.locator('html')).toHaveAttribute('lang', 'en');
    await expect(editor(page).locator('#reference-parent')).toHaveValue('Software developers');
    expect(await horizontalOverflow(page)).toBe(0);
    if (browserName !== 'firefox') {
        await expectPageReadyForContrast(page);
        const audit = await new AxeBuilder({ page }).include('main')
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
        expect(audit.violations.map(({ id, nodes }) => ({ id, targets: nodes.map(({ target }) => target) }))).toEqual([]);
    }

    const path = `${api}/professions/${record.id}`;
    try {
        const changed = await submit(page, 'PATCH', path);
        expect(changed.request().postDataJSON()).toEqual({ labels: { en: manual } });
        expect((await changed.json()).data.labels).toEqual({ ...record.labels, en: manual });
        await page.reload();
        await selectKind(page, 'professions');
        const found = await find(page, 'professions', manual, '251203');
        await edit(page, found);
        await expect(title(page, 'en')).toHaveValue(manual);
        await expect(title(page, 'ru')).toHaveValue(record.labels.ru);
        const live = await page.request.get('/api/v1/public/references/professions?q=251203&locale=en');
        expect((await live.json()).data[0]).toMatchObject({ name: manual, code: '251203', subcategory_code: '2512' });
        expect(reads.every((url) => Number(url.searchParams.get('per_page')) > 0 && Number(url.searchParams.get('per_page')) <= 20)).toBe(true);
        expect(errors).toEqual([]);
    } finally {
        const restored = await page.request.patch(path, { headers: await headers(page), data: { labels: { en: record.labels.en } } });
        expect(restored.status()).toBe(200);
    }
});

test('only roots can parent new branches and missing languages remain visible after hiding and restoring an entry', async ({ page }, testInfo) => {
    await signIn(page, 'admin', '/admin/references');
    const errors = watchErrors(page);
    const root = await find(page, 'categories', 'technology');
    expect(root.lpk).toBe(true);
    await edit(page, root);
    await expect(editor(page).locator('[name="name"]')).toHaveJSProperty('readOnly', true);
    await expect(title(page, 'lt')).toHaveJSProperty('readOnly', true);
    await expect(editor(page).locator('#reference-parent')).toHaveCount(0);
    await selectKind(page, 'subcategories');
    const empty = await find(page, 'subcategories', '2240');
    await edit(page, empty);
    await expect(editor(page).locator('#reference-parent')).toHaveJSProperty('readOnly', true);
    await expect(title(page, 'lt')).toHaveValue('Paramedikai');

    const parentRequests = [];
    page.on('request', (request) => {
        const url = new URL(request.url());
        if (url.pathname.startsWith('/api/v1/public/references/')) parentRequests.push(url);
    });
    await page.getByRole('button', { name: 'Add entry', exact: true }).click();
    const code = `editor-fixture-${testInfo.project.name}`;
    await editor(page).getByRole('textbox', { name: 'Name', exact: true }).fill('Accessibility testing');
    await editor(page).getByRole('textbox', { name: 'Stable code', exact: true }).fill(code);
    await title(page, 'lt').fill('Prieinamumo testavimas');
    const parent = editor(page).locator('#reference-parent');
    await save(page).click();
    await expect(parent).toHaveAttribute('aria-invalid', 'true');
    await parent.press('Enter');
    const dialog = page.getByRole('dialog').filter({ has: page.getByTestId('occupation-filter-dialog') });
    await expect(dialog.getByRole('searchbox')).toBeFocused();
    await dialog.getByRole('searchbox').fill('technology');
    const choice = dialog.getByRole('checkbox', { name: root.labels.en, exact: true });
    await choice.press('Space');
    await expect(choice).toBeChecked();
    await expect(dialog.locator('button[aria-expanded]')).toHaveCount(0);
    await dialog.getByTestId('occupation-filter-apply').press('Enter');
    await expect(parent).toBeFocused();
    await expect(parent).toContainText(root.labels.en);
    await expect(parent).not.toHaveAttribute('aria-invalid', 'true');
    expect(parentRequests.length).toBeGreaterThan(0);
    expect(parentRequests.every((url) => url.pathname.endsWith('/categories') && url.searchParams.get('page') === '1')).toBe(true);
    const created = await submit(page, 'POST', api + '/subcategories', 201);
    expect(created.request().postDataJSON()).toMatchObject({ parent_id: root.registry_id, labels: { lt: 'Prieinamumo testavimas' } });
    const row = (await created.json()).data;
    await expect(search(page)).toHaveValue(row.name);
    await edit(page, row);
    await expect(page.getByText(/Missing in: .*English/).first()).toBeVisible();
    await expect(title(page, 'en')).toHaveValue('');
    await expect(title(page, 'lt')).toHaveValue('Prieinamumo testavimas');
    await title(page, 'en').fill('Accessibility test engineering');
    await editor(page).getByRole('checkbox', { name: 'Active', exact: true }).uncheck();
    const path = `${api}/subcategories/${row.id}`;
    const hidden = await submit(page, 'PATCH', path);
    expect(hidden.request().postDataJSON()).toEqual({ active: false, labels: { en: 'Accessibility test engineering' } });
    const visible = () => page.request.get(`/api/v1/public/references/subcategories?locale=en&q=${code}`).then((result) => result.json());
    expect((await visible()).data).toEqual([]);
    await edit(page, row);
    await expect(title(page, 'en')).toHaveValue('Accessibility test engineering');
    await expect(title(page, 'lt')).toHaveValue('Prieinamumo testavimas');
    await expect(parent).toContainText(root.labels.en);
    await editor(page).getByRole('checkbox', { name: 'Active', exact: true }).check();
    await submit(page, 'PATCH', path);
    expect((await visible()).data[0]).toMatchObject({ parent_id: root.registry_id, code, name: 'Accessibility test engineering' });
    expect(await horizontalOverflow(page)).toBe(0);
    expect(errors).toEqual([]);
});

test('the admin API rejects attempts to change an LPK source, add a third navigation level or bypass permissions', async ({ page, browser, baseURL }) => {
    await signIn(page, 'admin', '/admin/references');
    await selectKind(page, 'subcategories');
    const unrelated = await find(page, 'subcategories', '2519');
    await selectKind(page, 'professions');
    const row = await find(page, 'professions', '251203');
    const path = `${api}/professions/${row.id}`;
    const adminHeaders = await headers(page);
    for (const data of [{ parent_id: unrelated.registry_id }, { labels: { lt: 'Other' } }, { name: 'Other' }, { code: '111111' }]) {
        const rejected = await page.request.patch(path, { headers: adminHeaders, data });
        expect(rejected.status(), JSON.stringify(data)).toBe(422);
    }
    const nested = await page.request.post(api + '/subcategories', {
        headers: adminHeaders, data: { name: 'Third level', parent_id: unrelated.registry_id },
    });
    expect(nested.status()).toBe(422);
    const linksPath = `${path}/links/category`;
    const links = await page.request.get(linksPath, { headers: adminHeaders });
    expect(links.status()).toBe(200);
    const { data: { entries, revision } } = await links.json();
    const attached = await page.request.patch(linksPath, {
        headers: adminHeaders, data: { revision, reference_ids: [...entries.map(({ id }) => id), unrelated.registry_id] },
    });
    expect(attached.status()).toBe(422);
    const byName = await find(page, 'professions', 'Programinės įrangos kūrėjas', row.code);
    expect(byName).toMatchObject({ name: row.name, parent_id: row.parent_id, labels: row.labels });
    const outsider = await browser.newContext({ baseURL });
    try {
        const seeker = await outsider.newPage();
        await signIn(seeker, 'seeker', '/candidate/profile');
        const denied = await seeker.request.patch(path, { headers: await headers(seeker), data: { active: false } });
        expect(denied.status()).toBe(403);
    } finally {
        await outsider.close();
    }
});

test('all supported languages and long source labels fit the narrow editor', { tag: '@public-locale-sweep' }, async ({ page }, testInfo) => {
    await page.setViewportSize({ width: 320, height: 800 });
    await signIn(page, 'admin', '/admin/references');
    const errors = watchErrors(page);
    await selectKind(page, 'professions');
    const row = await find(page, 'professions', '121301');
    await edit(page, row);
    const languages = await page.request.get('/api/v1/public/languages');
    const { data: locales } = await languages.json();
    expect(locales.length).toBeGreaterThanOrEqual(12);
    const trigger = page.getByTestId('interface-language');
    const draft = 'Draft text with spaces';
    await title(page, 'en').fill(draft);
    for (const { code } of locales) {
        const catalog = JSON.parse(await readFile(new URL(`../../resources/js/localization/locales/${code}.json`, import.meta.url), 'utf8'));
        if (await page.locator('html').getAttribute('lang') !== code) await selectInterfaceLanguage(trigger, code);
        await expect(page.locator('html')).toHaveAttribute('lang', code);
        await expect(page.locator('#reference-search-description')).toHaveText(catalog['admin.references.searchByCodeOrTranslation']);
        await expect(editor(page)).toContainText(catalog['admin.references.lpkImmutable']);
        await expect(editor(page).locator('#reference-translations')).toHaveText(catalog['admin.references.localizedNames']);
        await expect(page.locator('details.ui-table-card summary').first()).toContainText(row.labels[code]);
        await expect(title(page, 'en')).toHaveValue(draft);
        await expect(title(page, code)).toHaveValue(code === 'en' ? draft : row.labels[code]);
        expect(await horizontalOverflow(page), code).toBe(0);
    }
    await selectInterfaceLanguage(trigger, 'en');
    await expect(page.locator('html')).toHaveAttribute('lang', 'en');
    const clear = editor(page).locator('[data-form-field="labels.de"] [data-input-action="clear"]');
    if (testInfo.project.use.hasTouch) await clear.tap();
    else await clear.click();
    await expect(title(page, 'de')).toBeFocused();
    await expect(title(page, 'de')).toHaveValue('');
    await title(page, 'de').fill(row.labels.de);
    await page.mouse.move(0, 0);
    await title(page, 'de').scrollIntoViewIfNeeded();
    await page.screenshot({ path: testInfo.outputPath('lpk-admin-320.png') });
    const clipped = await editor(page).locator('textarea[name^="labels."], textarea[name="name"], #reference-parent').evaluateAll((fields) =>
        fields.filter((field) => field.scrollHeight > field.clientHeight + 1).map((field) => field.name));
    expect(clipped).toEqual([]);
    expect(errors).toEqual([]);
});
