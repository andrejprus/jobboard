import { expect, test } from '@playwright/test';
import { audienceGet, jsonFrom, responseFor } from './employer-helpers';
import { horizontalOverflow, signIn } from './helpers';

const api = '/api/v1/admin/geography';

async function unusedCountry(page) {
    // Browser projects can share the fixture. Disabled countries still own their codes.
    const codes = new Set();
    let lastPage = 1;
    for (let number = 1; number <= lastPage; number += 1) {
        const { data, meta } = await jsonFrom(await audienceGet(page, `${api}/countries?page=${number}`));
        for (const country of data) codes.add(country.code);
        lastPage = meta.last_page;
    }

    const native = {
        IS: 'Ísland', FI: 'Suomi', DE: 'Deutschland', LV: 'Latvija', EE: 'Eesti', DK: 'Danmark',
        NO: 'Norge', IT: 'Italia', PL: 'Polska', ES: 'España', AT: 'Österreich', NL: 'Nederland',
    };
    const code = Object.keys(native).find((candidate) => !codes.has(candidate));
    expect(code, 'The fixture needs an unused country code').toBeDefined();
    return { code, name: new Intl.DisplayNames('en', { type: 'region' }).of(code), nativeName: native[code] };
}

async function searchAfter(page, filters, change) {
    const result = page.waitForResponse((response) => {
        const url = new URL(response.url());
        return response.request().method() === 'GET' && url.pathname === `${api}/locations/search`
            && ['q', 'kind', 'is_active'].every((key) => (url.searchParams.get(key) ?? '') === (filters[key] ?? ''));
    });
    const [response] = await Promise.all([result, change()]);
    return (await jsonFrom(response)).data;
}

test('geography filters distinguish cities from regions and reset the mobile directory', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, 'admin', '/admin/geography');
    const main = page.getByRole('main');
    const search = main.getByRole('combobox', { name: 'Search geography' });
    const kind = main.locator('select[name="kind"]');
    const active = main.locator('select[name="is_active"]');
    const city = main.getByRole('button', { name: 'Edit Vilnius', exact: true });
    const region = main.getByRole('button', { name: 'Edit Vilnius County', exact: true });
    const country = main.getByRole('button', { name: 'Lithuania', exact: true });
    await expect(country).toHaveAttribute('aria-expanded', 'false');

    const cities = await searchAfter(page, { kind: 'city' }, () => kind.selectOption('city'));
    expect(cities.length).toBeGreaterThan(0);
    expect(cities.every((row) => row.kind === 'city')).toBe(true);
    await expect(main.getByRole('button', { name: `Edit ${cities[0].name}`, exact: true })).toBeVisible();
    await expect(region).toHaveCount(0);
    await searchAfter(page, { kind: 'city', q: 'Viln' }, () => search.fill('Viln'));
    await search.press('Escape');
    await expect(city).toBeVisible();
    await expect(main.getByRole('button', { name: 'Edit Šiauliai', exact: true })).toHaveCount(0);

    const filters = { kind: 'region', q: 'Viln' };
    await searchAfter(page, filters, () => kind.selectOption('region'));
    await expect(region).toBeVisible();
    await expect(city).toHaveCount(0);
    const rows = await searchAfter(page, { ...filters, is_active: '1' }, () => active.selectOption('1'));
    expect(rows).toMatchObject([{ kind: 'region', code: 'LT-VL', is_active: true, country: { code: 'LT' } }]);
    await expect(region).toBeVisible();
    expect(await horizontalOverflow(page)).toBe(0);

    await main.getByTestId('geography-reset').click();
    await expect(search).toHaveValue('');
    await expect(kind).toHaveValue('');
    await expect(active).toHaveValue('');
    await expect(country).toHaveAttribute('aria-expanded', 'false');
    await expect(region).toHaveCount(0);
    expect(await horizontalOverflow(page)).toBe(0);
});

test('an admin creates, renames, deactivates and exports a country from the directory', async ({ page }) => {
    await signIn(page, 'admin', '/admin/geography');
    const main = page.getByRole('main');
    const editor = page.getByRole('dialog');
    const save = editor.getByRole('button', { name: 'Save location', exact: true });
    const nameField = editor.locator('input[name="name"]');
    const codeField = editor.locator('input[name="code"]');
    const enabled = editor.locator('input[name="is_active"]');
    const { code, name, nativeName } = await unusedCountry(page);
    const edit = main.getByRole('button', { name: `Edit ${name}`, exact: true });

    await main.getByRole('button', { name: 'Add Country', exact: true }).click();
    await nameField.fill(nativeName);
    await codeField.fill(code);
    await editor.locator('input[name="native_name"]').fill(nativeName);
    await expect(enabled).toBeChecked();
    const [post] = await Promise.all([responseFor(page, 'POST', `${api}/countries`), save.click()]);
    const { data: created } = await jsonFrom(post, 201);
    expect(created).toMatchObject({ kind: 'country', code, name: nativeName, native_name: nativeName, is_active: true });
    await expect(editor).toBeHidden();
    const publicPath = `/api/v1/countries?code=${code}`;
    const published = await jsonFrom(await audienceGet(page, publicPath));
    expect(published.data).toMatchObject([{ id: created.id, code }]);

    await main.getByRole('button', { name: `Edit ${nativeName}`, exact: true }).click();
    await expect(codeField).toHaveValue(code);
    await expect(codeField).not.toBeEditable();
    await nameField.fill(name);
    await enabled.uncheck();
    const [patch] = await Promise.all([responseFor(page, 'PATCH', `${api}/countries/${created.id}`), save.click()]);
    const { data: changed } = await jsonFrom(patch);
    const expected = { id: created.id, code, name, canonical_name: name, native_name: nativeName, is_active: false };
    expect(changed).toMatchObject(expected);
    await expect(editor).toBeHidden();
    await expect(edit).toBeVisible();
    const persisted = await jsonFrom(await audienceGet(page, `${api}/countries/${code}`));
    expect(persisted.data).toMatchObject(expected);
    const unpublished = await jsonFrom(await audienceGet(page, publicPath));
    expect(unpublished.data).toEqual([]);

    await page.reload();
    const kind = main.locator('select[name="kind"]');
    const active = main.locator('select[name="is_active"]');
    const editLithuania = main.getByRole('button', { name: 'Edit Lithuania', exact: true });
    await searchAfter(page, { kind: 'country' }, () => kind.selectOption('country'));
    const visible = await searchAfter(page, { kind: 'country', is_active: '1' }, () => active.selectOption('1'));
    expect(visible).toContainEqual(expect.objectContaining({ code: 'LT', is_active: true }));
    expect(visible.some((row) => row.code === code)).toBe(false);
    await expect(editLithuania).toBeVisible();
    await expect(edit).toHaveCount(0);
    const disabled = await searchAfter(page, { kind: 'country', is_active: '0' }, () => active.selectOption('0'));
    expect(disabled).toContainEqual(expect.objectContaining(expected));
    expect(disabled.every((row) => row.kind === 'country' && !row.is_active)).toBe(true);
    await expect(edit).toBeVisible();
    await expect(editLithuania).toHaveCount(0);
    await edit.click();
    await expect(nameField).toHaveValue(name);
    await expect(enabled).not.toBeChecked();
    await editor.getByRole('button', { name: 'Cancel', exact: true }).click();
    await main.getByTestId('geography-reset').click();

    await expect(main.getByRole('button', { name: 'Lithuania', exact: true })).toHaveAttribute('aria-expanded', 'false');
    const exportButton = main.getByTestId('geography-export');
    await expect(exportButton).toContainText('All countries');
    await main.getByRole('button', { name, exact: true }).click();
    await expect(exportButton).toContainText(name);
    const [response, download] = await Promise.all([
        responseFor(page, 'GET', `${api}/export`),
        page.waitForEvent('download'),
        exportButton.click(),
    ]);
    expect(response.status()).toBe(200);
    expect(new URL(response.url()).searchParams.get('country')).toBe(code);
    expect(response.headers()['content-type']).toContain('text/csv');
    expect(download.suggestedFilename()).toBe(`geography-${code}.csv`);
    const chunks = [];
    for await (const chunk of await download.createReadStream()) chunks.push(chunk);
    const rows = Buffer.concat(chunks).toString('utf8').trimEnd().split(/\r?\n/);
    expect(rows).toEqual([
        'kind,id,country_code,region_code,name,native_name,type,is_active,source,external_id',
        expect.stringContaining(`country,${created.id},${code},,${name},${nativeName},,0,`),
    ]);
});

test('adds a region and settlement through the tree and restores visibility without losing the open branch', async ({ page }) => {
    await signIn(page, 'admin', '/admin/geography');
    const main = page.getByRole('main');
    const dialog = page.getByRole('dialog');
    const button = (name) => main.getByRole('button', { name, exact: true });
    const row = (name) => main.locator('.geo-entry').filter({ has: page.getByRole('button', { name, exact: true }) });
    const field = (name) => dialog.locator('[name="' + name + '"]');
    async function save(method, path) {
        const [response] = await Promise.all([
            responseFor(page, method, api + path),
            dialog.getByRole('button', { name: 'Save location', exact: true }).click(),
        ]);
        const { data } = await jsonFrom(response, method === 'POST' ? 201 : 200);
        await expect(dialog).toBeHidden();
        return data;
    }

    await button('Lithuania').click();
    await expect(button('Vilnius County')).toBeVisible();
    await row('Lithuania').getByRole('button', { name: 'Add Region', exact: true }).click();
    await expect(dialog.getByRole('combobox', { name: 'Country', exact: true })).toHaveValue('Lithuania');
    await field('name').fill('Northern District');
    await field('code').fill('LT-NORTH');
    await field('type').fill('district');
    const region = await save('POST', '/regions');
    await expect(button('Northern District')).toBeVisible();
    await row('Northern District').getByRole('button', { name: 'Add City', exact: true }).click();
    await expect(dialog.getByRole('combobox', { name: 'Region', exact: true })).toHaveValue('Northern District');
    await field('name').fill('Pine Ridge');
    await field('type').fill('village');
    await field('description').fill('At the edge of the forest');
    await field('timezone').fill('Europe/Vilnius');
    await field('alternate_names').fill('Pine Grove');
    const city = await save('POST', '/cities');
    expect(city).toMatchObject({
        country_id: region.country_id, region_id: region.id, timezone: 'Europe/Vilnius',
        canonical_description: 'At the edge of the forest', alternate_names: ['Pine Grove'],
    });
    await expect(button('Northern District')).toHaveAttribute('aria-expanded', 'false');
    await button('Northern District').click();
    const publicPath = '/api/v1/regions/' + region.id + '/cities';
    for (const active of [false, true]) {
        await button('Edit Pine Ridge').click();
        await expect(field('description')).toHaveValue(city.canonical_description);
        await expect(field('timezone')).toHaveValue(city.timezone);
        await field('is_active').setChecked(active);
        const saved = await save('PATCH', '/cities/' + city.id);
        expect(saved.is_active).toBe(active);
        await expect(row('Pine Ridge').getByText(active ? 'Active' : 'Inactive', { exact: true })).toBeVisible();
        const response = await jsonFrom(await audienceGet(page, publicPath));
        expect(response.data.map(place => place.id)).toEqual(active ? [city.id] : []);
    }
    await searchAfter(page, { q: 'Pine Grove' }, () => main.getByRole('combobox', { name: 'Search geography' }).fill('Pine Grove'));
    await expect(button('Edit Pine Ridge')).toBeVisible();
});
