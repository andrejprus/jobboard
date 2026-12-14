import { expect, test } from '@playwright/test';
import { anonymousJob, responseFor } from './employer-helpers';
import { chooseCountry, horizontalOverflow, signIn, waitForContentArrival } from './helpers';
import { applyJobPicker, openJobPicker } from './job-picker';

const endpoint = '/api/v1/admin/dashboard';
const all = { period: 'all' };
const periods = ['all', 'today', 'week', 'month', 'year'];
const locationFields = { Country: 'country_code', Region: 'region_id', City: 'city_id' };
const geo = (form, name) => form.getByRole('combobox', { name, exact: true });
const picker = form => form.locator('button[data-picker-control][name="category"]');
const select = (form, name) => form.locator(`select[name="${name}"]`);
const pending = form => form.getByRole('status').filter({ hasText: 'Apply the filters to update the statistics.' });

async function expectDashboard(page, response, filters) {
    expect(response.status()).toBe(200);
    const query = new URL(response.url()).searchParams;
    expect(query.size).toBe(Object.keys(filters).length);
    expect(Object.fromEntries(query)).toEqual(filters);
    const { data } = await response.json();
    const main = page.getByRole('main');
    for (const [label, value] of [
        ['Users', data.metrics.users], ['Companies', data.metrics.companies],
        ['Active jobs', data.metrics.jobs_active], ['Applications', data.metrics.applications],
        ['Open complaints', data.metrics.reports_open], ['API errors', data.technical.error_requests],
    ]) {
        const card = main.getByRole('group', { name: label, exact: true });
        await expect(card.getByTestId('stat-value')).toHaveText(value.toLocaleString('en'));
    }
    const trend = main.getByTestId('bar-chart').filter({ hasText: 'Registrations by month' });
    await expect(trend.getByTestId('chart-table').locator('tbody td'))
        .toHaveText(data.registration_trend.map(row => row.value.toLocaleString('en')));
    await expect(main.getByRole('heading', { name: 'System health', exact: true })).toBeVisible();
    return data.metrics;
}

async function expectDefaults(form) {
    await expect(select(form, 'period')).toHaveValue('all');
    for (const name of ['locale', 'company']) await expect(select(form, name)).toHaveValue('');
    await expect(picker(form)).toHaveJSProperty('value', '');
    for (const [name, field] of Object.entries(locationFields)) {
        await expect(geo(form, name)).toHaveAttribute('data-validation-field', field);
        await expect(geo(form, name)).toHaveValue('');
    }
    await expect(geo(form, 'Region')).toBeDisabled();
    await expect(geo(form, 'City')).toBeDisabled();
    await expect(form.getByTestId('dashboard-reset')).toBeDisabled();
    await expect(pending(form)).toHaveCount(0);
}

async function openDashboard(page, path, title) {
    const [initial, options] = await Promise.all([
        responseFor(page, 'GET', endpoint),
        responseFor(page, 'GET', endpoint + '-filters'),
        signIn(page, 'admin', path),
    ]);
    await expect(page).toHaveURL(url => url.pathname === path);
    await expect(page.getByRole('heading', { level: 1, name: title, exact: true })).toBeVisible();
    const form = page.getByTestId('dashboard-filters');
    await expect(form).toHaveAccessibleName('Statistics filters');
    expect(options.status()).toBe(200);
    const { data } = await options.json();
    const metrics = await expectDashboard(page, initial, all);
    expect(metrics.companies).toBeGreaterThan(1);
    await expect(select(form, 'company')).toBeEnabled();
    await expect(picker(form)).toBeEnabled();
    await expectDefaults(form);
    expect(await select(form, 'period').locator('option').evaluateAll(rows => rows.map(row => row.value))).toEqual(periods);
    await expect(select(form, 'locale').locator('option[value="lt"]')).toHaveCount(1);
    await expect(form.getByTestId('dashboard-apply')).toHaveAttribute('type', 'submit');
    await expect(form.getByTestId('dashboard-apply')).toHaveAccessibleName('Apply filters');
    await expect(form.getByTestId('dashboard-reset')).toHaveAccessibleName('Clear filters');
    await waitForContentArrival(page);
    const requests = [];
    page.on('request', request => {
        if (new URL(request.url()).pathname === endpoint) requests.push(request.method());
    });
    return { form, data, metrics, requests };
}

// Measure the visible field border, including the icons outside the native control.
async function bounds(control) {
    await expect(control).toBeVisible();
    await expect(control).toHaveAccessibleName(/\S/u);
    return control.evaluate(element => {
        const field = element.closest('.form-input-layout') ?? element;
        const { left, right, top, bottom } = field.getBoundingClientRect();
        return { left, right, top, bottom };
    });
}

function aligned(row, ...edges) {
    for (const edge of edges) {
        const values = row.map(box => box[edge]);
        expect(Math.max(...values) - Math.min(...values), `Aligned ${edge} edges`).toBeLessThanOrEqual(1);
    }
}

async function layout(page, form, width, testInfo, phone = false) {
    await page.setViewportSize({ width, height: phone ? 844 : 1000 });
    await page.evaluate(() => document.fonts.ready);
    const first = await Promise.all([
        select(form, 'period'), select(form, 'locale'), picker(form), select(form, 'company'),
    ].map(bounds));
    const places = await Promise.all(Object.keys(locationFields).map(name => bounds(geo(form, name))));
    const actions = await Promise.all(['dashboard-apply', 'dashboard-reset'].map(async id => {
        const button = form.getByTestId(id);
        await expect(button.locator('svg[class*="lucide-"]').first()).toBeVisible();
        return bounds(button);
    }));
    if (phone) {
        const fields = [...first, ...places];
        aligned(fields, 'left', 'right');
        for (const [index, field] of fields.slice(1).entries()) expect(field.top).toBeGreaterThan(fields[index].bottom);
        for (const button of actions) expect(button.top).toBeGreaterThan(places[2].bottom);
    } else {
        aligned(first, 'top', 'bottom');
        aligned([...places, ...actions], 'top', 'bottom');
        for (const [index, place] of places.entries()) {
            aligned([first[index], place], 'left', 'right');
            expect(place.top).toBeGreaterThan(first[index].bottom);
            expect(first[index + 1].left).toBeGreaterThan(first[index].right);
        }
        const [left, right] = actions.sort((a, b) => a.left - b.left);
        aligned([first[3], left], 'left');
        aligned([first[3], right], 'right');
        expect(right.left).toBeGreaterThan(left.right);
    }
    expect(await form.evaluate(element => element.scrollWidth - element.clientWidth)).toBeLessThanOrEqual(1);
    await expect.poll(() => horizontalOverflow(page)).toBe(0);
    await form.screenshot({ path: testInfo.outputPath(`filters-${width}.png`), animations: 'disabled' });
}

async function selectVilnius(page, form) {
    const [regions] = await Promise.all([
        page.waitForResponse(response => new URL(response.url()).pathname.endsWith('/countries/LT/regions')),
        chooseCountry(form, 'Country', 'Lithuania'),
    ]);
    expect(regions.status()).toBe(200);
    const region = (await regions.json()).data.find(row => row.name === 'Vilnius County');
    expect(region).toBeDefined();
    const [cities] = await Promise.all([
        page.waitForResponse(response => new URL(response.url()).pathname.endsWith(`/regions/${region.id}/cities`)),
        chooseCountry(form, 'Region', 'Vilnius County'),
    ]);
    expect(cities.status()).toBe(200);
    const city = (await cities.json()).data.find(row => row.name === 'Vilnius');
    expect(city).toBeDefined();
    await chooseCountry(form, 'City', city.name);
    await expect(geo(form, 'City')).toHaveValue(city.name);
    return { country_code: 'LT', region_id: String(region.id), city_id: String(city.id) };
}

async function applyAndReset(page, dashboard, filters, touch = false) {
    const { form, requests, metrics } = dashboard;
    await expect(pending(form)).toBeVisible();
    await expect(form.getByTestId('dashboard-reset')).toBeEnabled();
    expect(await horizontalOverflow(page)).toBe(0);
    expect(requests).toEqual([]);
    const submit = async id => {
        const button = form.getByTestId(id);
        await expect(button).toBeEnabled();
        const [response] = await Promise.all([
            responseFor(page, 'GET', endpoint),
            touch ? button.tap() : button.press('Enter'),
        ]);
        return response;
    };
    const filtered = await expectDashboard(page, await submit('dashboard-apply'), filters);
    await expect(pending(form)).toHaveCount(0);
    await expect(page.locator('html')).toHaveAttribute('lang', 'en');
    expect(filtered.companies).toBe(1);
    expect(filtered.jobs_active).toBeGreaterThan(0);
    expect(filtered.jobs_active).toBeLessThan(metrics.jobs_active);
    const reset = await expectDashboard(page, await submit('dashboard-reset'), all);
    await expectDefaults(form);
    await expect(select(form, 'period')).toBeFocused();
    expect(reset.companies).toBe(metrics.companies);
    expect(reset.jobs_active).toBe(metrics.jobs_active);
    expect(requests).toEqual(['GET', 'GET']);
    expect(await horizontalOverflow(page)).toBe(0);
}

for (const [path, title] of [['/admin', 'Platform dashboard'], ['/admin/analytics', 'Analytics']]) {
    test.describe(path, () => {
        test('two aligned rows filter the dashboard by a real vacancy and reset in one step', async ({ page }, testInfo) => {
            await page.setViewportSize({ width: 1440, height: 1000 });
            const job = await anonymousJob(page.request, 'Platform Engineer E2E');
            expect(job).toBeDefined();
            const dashboard = await openDashboard(page, path, title);
            const { form, data } = dashboard;
            for (const width of [1280, 1440, 1920]) await layout(page, form, width, testInfo);
            const category = data.categories.find(row => row.id === job.category_id);
            expect(category).toBeDefined();
            await select(form, 'period').press('Enter');
            await form.locator('.form-select-search').getByRole('option', { name: 'This year', exact: true }).click();
            await expect(select(form, 'period')).toHaveValue('year');
            const language = select(form, 'locale');
            const label = (await language.locator('option[value="lt"]').textContent()).trim();
            await language.click();
            const panel = form.locator('.form-select-search');
            await panel.getByRole('combobox').fill(label);
            await panel.getByRole('option', { name: label, exact: true }).click();
            await expect(language).toHaveValue('lt');
            const dialog = await openJobPicker(page, picker(form));
            await dialog.getByRole('searchbox').fill(category.name);
            await dialog.getByRole('checkbox', { name: category.name, exact: true }).check();
            await applyJobPicker(dialog);
            await expect(picker(form)).toHaveJSProperty('value', String(category.id));
            await select(form, 'company').selectOption(String(job.company.id));
            const location = await selectVilnius(page, form);
            await applyAndReset(page, dashboard, {
                period: 'year', locale: 'lt', category: String(category.id), company: String(job.company.id), ...location,
            });
        });

        test.describe('phone', () => {
            test.use({ viewport: { width: 320, height: 844 }, hasTouch: true });

            test('filters are directly accessible in one column and omit blank values', async ({ page }, testInfo) => {
                const dashboard = await openDashboard(page, path, title);
                const { form, data } = dashboard;
                for (const width of [320, 390]) await layout(page, form, width, testInfo, true);
                const company = data.companies.find(row => row.name === 'Tech Corp');
                expect(company).toBeDefined();
                await select(form, 'company').tap();
                const panel = form.locator('.form-select-search');
                await panel.getByRole('combobox').fill(company.name);
                await panel.getByRole('option', { name: company.name, exact: true }).tap();
                await expect(select(form, 'company')).toHaveValue(String(company.id));
                await applyAndReset(page, dashboard, { period: 'all', company: String(company.id) }, true);
            });
        });
    });
}
