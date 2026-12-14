import { expect, test } from '@playwright/test';
import { horizontalOverflow, sessionHeaders, signIn } from './helpers';
import { matchesPage, pageAddress } from './page-address';

const technology = 'IT, programming and data';
const transport = 'Road and rail transport';
const farming = 'Agriculture, forestry and fisheries';
const platform = 'Platform infrastructure';
const software = 'Software developers';
const clerks = 'Transport clerks';
const technicians = 'Agricultural technicians';
const platformJob = 'Platform Engineer E2E';
const trigger = (root) => root.getByTestId('occupation-filter-open');
const card = (page, name) => page.getByTestId('job-card').getByRole('heading', { name, exact: true });

async function openPicker(page, root = page) {
    await trigger(root).press('Enter');
    const dialog = page.getByRole('dialog').filter({ has: page.getByTestId('occupation-filter-dialog') }).last();
    await expect(dialog.getByRole('searchbox')).toBeFocused();
    return dialog;
}

async function option(dialog, name) {
    await dialog.getByRole('searchbox').fill(name);
    const checkbox = dialog.getByRole('checkbox', { name, exact: true });
    await expect(checkbox).toBeEnabled();
    return checkbox;
}

async function select(dialog, names) {
    const ids = [];
    for (const name of names) {
        const checkbox = await option(dialog, name);
        await checkbox.check();
        await expect(checkbox).toBeChecked();
        const id = await checkbox.getAttribute('data-occupation-id');
        expect(id).toMatch(/^\d+$/u);
        ids.push(id);
    }
    return ids;
}

async function partialParent(dialog, name) {
    const checkbox = await option(dialog, name);
    await expect(checkbox).toBeChecked({ indeterminate: true });
    await expect(checkbox).toHaveAttribute('aria-checked', 'mixed');
    return checkbox.getAttribute('data-occupation-id');
}

async function mixedSelection(dialog, technologyBranches) {
    const [technologyId] = await select(dialog, [technology]);
    await expect(await option(dialog, platform)).toBeChecked();
    const [clerkId] = await select(dialog, [clerks]);
    const transportId = await partialParent(dialog, transport);
    await (await option(dialog, technology)).uncheck();
    await expect(await option(dialog, platform)).not.toBeChecked();
    const branches = await select(dialog, technologyBranches);
    expect(await partialParent(dialog, technology)).toBe(technologyId);
    return { category_ids: [technologyId, transportId], subcategory_ids: [clerkId, ...branches] };
}

function expectSelection(query, selection) {
    for (const [key, ids] of Object.entries(selection)) {
        expect(query.getAll(key + '[]').sort()).toEqual([...ids].sort());
    }
    expect(query.has('category_id')).toBe(false);
    expect(query.has('subcategory_id')).toBe(false);
}

async function applySearch(page, submit, selection, candidate = false) {
    const path = candidate ? '/api/v1/candidate/jobs' : '/api/jobs';
    const result = page.waitForResponse(response => {
        const url = new URL(response.url());
        return url.pathname === path && url.searchParams.has('category_ids[]');
    });
    await submit.click();
    const response = await result;
    expect(response.status()).toBe(200);
    expectSelection(new URL(response.url()).searchParams, selection);
    expectSelection(pageAddress(page.url()).searchParams, selection);
    return (await response.json()).data.map(job => job.title);
}

test('job search narrows one category to two branches without losing a second category on cancel or reload', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/jobs?lang=en&q=Search+Fixture');
    const matched = 'Search Fixture Engineer';
    const excluded = 'Search Fixture Design Engineer';
    await expect(card(page, excluded)).toBeVisible();
    const modal = await openPicker(page);
    const selection = await mixedSelection(modal, [software, platform]);
    const titles = await applySearch(page, modal.getByTestId('occupation-filter-apply'), selection);
    expect(titles).toContain(matched);
    expect(titles).not.toContain(excluded);
    await expect(card(page, matched)).toBeVisible();
    await expect(card(page, excluded)).toHaveCount(0);
    const chips = page.locator('.job-filter-chips');
    await expect(chips).toContainText('Job categories · ' + technology);
    await expect(chips).toContainText('Subcategories · ' + platform);
    const applied = page.url();

    await openPicker(page);
    const parent = await option(modal, technology);
    await expect(parent).toBeChecked({ indeterminate: true });
    await parent.click();
    await expect(parent).toBeChecked();
    await parent.uncheck();
    await expect(await option(modal, software)).not.toBeChecked();
    await expect(await option(modal, platform)).not.toBeChecked();
    await expect(await option(modal, clerks)).toBeChecked();
    await modal.getByTestId('occupation-filter-cancel').click();
    await expect(trigger(page)).toBeFocused();
    await expect(page).toHaveURL(applied);
    await openPicker(page);
    await partialParent(modal, technology);
    await expect(await option(modal, platform)).toBeChecked();
    await page.keyboard.press('Escape');
    await expect(trigger(page)).toBeFocused();
    await page.reload();
    await expect(card(page, matched)).toBeVisible();
    await expect(chips).toContainText('Job categories · ' + transport);
    await expect(chips).toContainText('Subcategories · ' + clerks);
    await openPicker(page);
    for (const root of [technology, transport]) await partialParent(modal, root);
    for (const name of [software, platform, clerks]) {
        await expect(await option(modal, name)).toBeChecked();
    }
    await modal.getByTestId('occupation-filter-clear').click();
    await expect(modal.getByTestId('occupation-filter-clear')).toBeDisabled();
    await modal.getByTestId('occupation-filter-apply').click();
    await expect(card(page, excluded)).toBeVisible();
    expectSelection(pageAddress(page.url()).searchParams, { category_ids: [], subcategory_ids: [] });
    expect(pageAddress(page.url()).searchParams.get('q')).toBe('Search Fixture');
    await page.goBack();
    await expect(page).toHaveURL(applied);
    await expect(card(page, matched)).toBeVisible();
    await expect(card(page, excluded)).toHaveCount(0);
});

test('home search keeps a whole category alongside branches from two other categories', async ({ page }) => {
    await page.goto('/?lang=en');
    const form = page.locator('form.location-search-panel');
    await form.locator('input[name="q"]').fill(platformJob);
    await form.locator('[aria-controls="home-job-filters"]').click();
    const modal = await openPicker(page, form);
    const [whole] = await select(modal, [technology]);
    const branches = await select(modal, [clerks, technicians]);
    const selection = {
        category_ids: [whole, await partialParent(modal, transport), await partialParent(modal, farming)],
        subcategory_ids: branches,
    };
    await modal.getByTestId('occupation-filter-apply').click();
    await expect(trigger(form)).toBeFocused();
    const titles = await applySearch(page, form.getByTestId('home-submit-search'), selection);
    expect(pageAddress(page.url()).pathname).toBe('/jobs');
    expect(pageAddress(page.url()).searchParams.get('q')).toBe(platformJob);
    expect(titles).toContain(platformJob);
    await expect(card(page, platformJob)).toBeVisible();
});

test('a candidate can save and reopen a multi-category search from the phone drawer', async ({ page }, testInfo) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, 'seeker', '/candidate/jobs?q=Platform+Engineer+E2E');
    await expect(card(page, platformJob)).toBeVisible();
    const search = page.locator('.job-search-center');
    await expect(search.locator('a:is([href*="/country_code/"], [href*="country_code="]), a:is([href*="/country/"], [href*="country="])')).toHaveCount(0);
    await expect(search).not.toContainText('Jobs abroad');
    const country = page.locator('.job-search-hero').getByRole('combobox', { name: 'Location' });
    await country.fill('Lithuania');
    await page.getByRole('option', { name: 'Lithuania', exact: true }).click();
    await expect(page).toHaveURL(matchesPage(({ searchParams }) => searchParams.get('country_code') === 'LT' && searchParams.get('q') === platformJob));
    await expect(card(page, platformJob)).toBeVisible();
    const filters = page.getByRole('button', { name: 'Search filters', exact: true });
    await filters.press('Enter');
    const drawer = page.getByRole('dialog', { name: 'Search filters', exact: true });
    const modal = await openPicker(page, drawer);
    const selection = await mixedSelection(modal, [platform]);
    expect(await modal.evaluate(element => element.scrollWidth - element.clientWidth)).toBeLessThanOrEqual(1);
    const apply = modal.getByTestId('occupation-filter-apply');
    for (const [width, height] of [[320, 568], [412, 460], [390, 844]]) {
        await page.setViewportSize({ width, height });
        await expect(apply).toBeInViewport({ ratio: 1 });
        await expect(modal.getByTestId('occupation-filter-cancel')).toBeInViewport({ ratio: 1 });
        expect(await modal.evaluate(element => element.scrollWidth - element.clientWidth)).toBeLessThanOrEqual(1);
    }
    const titles = await applySearch(page, apply, selection, true);
    expect(titles).toContain(platformJob);
    await expect(drawer).toBeHidden();
    await expect(filters).toBeFocused();

    await page.getByRole('button', { name: 'Save changes', exact: true }).click();
    const save = page.getByRole('dialog', { name: 'Save search' });
    const name = `Platform and transport (${testInfo.project.name})`;
    await save.getByLabel('Name this search').fill(name);
    const saved = page.waitForResponse(response => response.request().method() === 'POST'
        && new URL(response.url()).pathname === '/api/v1/candidate/saved-searches');
    await save.getByRole('button', { name: 'Save search', exact: true }).click();
    const response = await saved;
    expect(response.status()).toBe(201);
    const { data } = await response.json();
    try {
        expect(data.filters.country_code).toBe('LT');
        for (const [key, ids] of Object.entries(selection)) {
            expect(data.filters[key].map(String).sort()).toEqual([...ids].sort());
        }
        await page.getByRole('status').filter({ hasText: 'Search saved.' }).getByRole('link', { name: 'Saved searches' }).click();
        const link = page.getByRole('link', { name, exact: true });
        await link.click();
        await expect(card(page, platformJob)).toBeVisible();
        expectSelection(pageAddress(page.url()).searchParams, selection);
        await expect(country).toHaveValue('Lithuania');
        expect(pageAddress(page.url()).searchParams.get('country_code')).toBe('LT');
        expect(pageAddress(page.url()).searchParams.get('saved_search_id')).toBe(String(data.id));
        await filters.click();
        await openPicker(page, drawer);
        for (const root of [technology, transport]) await partialParent(modal, root);
        for (const label of [platform, clerks]) {
            await expect(await option(modal, label)).toBeChecked();
        }
        await page.keyboard.press('Escape');
        await expect(trigger(drawer)).toBeFocused();
        expect(await horizontalOverflow(page)).toBe(0);
    } finally {
        const { value: csrf } = (await page.context().cookies()).find(({ name }) => name === 'XSRF-TOKEN');
        const removed = await page.request.delete('/api/v1/candidate/saved-searches/' + data.id, {
            headers: { ...sessionHeaders(page), 'X-XSRF-TOKEN': decodeURIComponent(csrf) },
        });
        expect(removed.status()).toBe(204);
    }
});
