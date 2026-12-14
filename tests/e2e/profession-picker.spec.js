import { expect, test } from '@playwright/test';
import { horizontalOverflow } from './helpers';
import { lpkPaths } from './occupation-fixture';
import { pageAddress } from './page-address';

const developer = 'Software developer';
const engineer = 'Software engineer';
const opener = page => page.getByRole('region', { name: 'Vacancy details', exact: true }).getByTestId('profession-picker-open');
const checkbox = (root, name) => root.getByRole('checkbox', { name, exact: true });

async function visitJobs(page) {
    const { data } = await lpkPaths(page.request);
    await page.goto(`/jobs?country_code=SE&category_id=${data.category_id}&lang=en`);
    return { category: String(data.category_id), profession: String(data.profession.id) };
}

async function openPicker(page, touch = false) {
    const trigger = opener(page);
    await expect(trigger).toHaveAttribute('aria-haspopup', 'dialog');
    await expect(trigger.locator('svg').first()).toBeVisible();
    if (touch) await trigger.tap();
    else await trigger.press('Enter');
    const dialog = page.getByRole('dialog').filter({ has: page.getByTestId('profession-picker') });
    await expect(dialog.getByRole('searchbox')).toBeFocused();
    await expect(dialog.getByRole('searchbox')).toHaveAccessibleName(/.+/u);
    return dialog;
}

async function search(page, dialog, category, name) {
    const [result] = await Promise.all([
        page.waitForResponse(response => {
            const url = new URL(response.url());
            return url.pathname.endsWith('/references/professions') && url.searchParams.get('q') === name;
        }),
        dialog.getByRole('searchbox').fill(name),
    ]);
    expect(result.status()).toBe(200);
    expect(new URL(result.url()).searchParams.getAll('category_ids[]')).toEqual([category]);
    const { data } = await result.json();
    const entry = data.find(row => row.name === name);
    expect(entry).toBeDefined();
    const row = dialog.locator('label').filter({ has: checkbox(page, name) });
    await expect(checkbox(dialog, name)).toHaveAttribute('data-profession-id', String(entry.id));
    await expect(row.locator('svg').first()).toBeVisible();
    await expect(row).not.toContainText(entry.code);
    return String(entry.id);
}

function expectFilters(query, category, ids) {
    expect(query.getAll('country_code')).toEqual(['SE']);
    expect(query.getAll('category_id')).toEqual([category]);
    expect(query.has('q')).toBe(false);
    expect(query.getAll('profession_id')).toEqual(ids.length === 1 ? ids : []);
    expect(query.getAll('profession_ids[]').sort()).toEqual(ids.length > 1 ? [...ids].sort() : []);
    expect(query.has('profession_code')).toBe(false);
}

async function apply(page, dialog, category, ids, touch = false) {
    const button = dialog.getByTestId('profession-apply');
    const [response] = await Promise.all([
        page.waitForResponse(result => {
            const url = new URL(result.url());
            return url.pathname === '/api/jobs' && url.searchParams.has('profession_id') === (ids.length === 1)
                && url.searchParams.has('profession_ids[]') === (ids.length > 1);
        }),
        touch ? button.tap() : button.click(),
    ]);
    expect(response.status()).toBe(200);
    expectFilters(new URL(response.url()).searchParams, category, ids);
    await expect(dialog).toBeHidden();
    expectFilters(pageAddress(page.url()).searchParams, category, ids);
}

async function checkLayout(page, dialog, path) {
    await expect(dialog.getByTestId('profession-apply')).toBeInViewport({ ratio: 1 });
    await expect(dialog.getByTestId('profession-cancel')).toBeInViewport({ ratio: 1 });
    for (const region of [dialog, dialog.getByTestId('profession-picker'), dialog.locator('.occupation-filter-results')]) {
        expect(await region.evaluate(element => element.scrollWidth - element.clientWidth)).toBeLessThanOrEqual(1);
    }
    expect(await horizontalOverflow(page)).toBe(0);
    await page.screenshot({ path, animations: 'disabled' });
}

test('job search applies one profession, restores a pair and clears only professions', async ({ page }, testInfo) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    const { category, profession } = await visitJobs(page);
    const dialog = await openPicker(page);
    expect(await search(page, dialog, category, developer)).toBe(profession);
    await checkbox(dialog, developer).press('Space');
    await expect(checkbox(dialog, developer)).toBeChecked();
    expectFilters(pageAddress(page.url()).searchParams, category, []);
    await apply(page, dialog, category, [profession]);

    await expect(opener(page)).toContainText(developer);
    const applied = page.url();
    await openPicker(page);
    await dialog.getByTestId('profession-clear').click();
    await expect(dialog.getByTestId('profession-clear')).toBeDisabled();
    await dialog.getByTestId('profession-cancel').click();
    await expect(opener(page)).toBeFocused();
    await expect(page).toHaveURL(applied);

    await openPicker(page);
    const second = await search(page, dialog, category, engineer);
    await checkbox(dialog, engineer).check();
    await expect(checkbox(dialog, engineer)).toBeChecked();
    expectFilters(pageAddress(page.url()).searchParams, category, [profession]);
    await checkLayout(page, dialog, testInfo.outputPath('profession-picker-desktop.png'));
    await apply(page, dialog, category, [profession, second]);

    await page.reload();
    const chips = page.locator('.job-filter-chips');
    await expect(chips).toContainText(developer);
    await expect(chips).toContainText(engineer);
    await openPicker(page);
    for (const name of [developer, engineer]) {
        await dialog.getByRole('searchbox').fill(name);
        await expect(checkbox(dialog, name)).toBeChecked();
    }
    await dialog.getByTestId('profession-clear').click();
    await expect(checkbox(dialog, engineer)).not.toBeChecked();
    expectFilters(pageAddress(page.url()).searchParams, category, [profession, second]);
    await apply(page, dialog, category, []);
    await expect(chips).not.toContainText(developer);
    await expect(chips).not.toContainText(engineer);
    expect(await horizontalOverflow(page)).toBe(0);
});

test.describe('phone filters', () => {
    test.use({ viewport: { width: 320, height: 568 }, hasTouch: true });

    test('a second page extends the list and Escape discards only the profession draft', async ({ page }, testInfo) => {
        const { category, profession } = await visitJobs(page);
        const filters = page.getByRole('button', { name: 'Search filters', exact: true });
        await filters.tap();
        const initial = page.url();
        const dialog = await openPicker(page, true);
        await expect(page.locator('dialog[open]')).toHaveCount(2);
        const rows = dialog.locator('[data-profession-id]');
        const ids = () => rows.evaluateAll(items => items.map(item => item.dataset.professionId));
        const more = dialog.getByTestId('profession-more');
        await expect(more).toBeEnabled();
        const firstPage = await ids();
        expect(firstPage.length).toBeGreaterThan(0);
        await more.tap();
        await expect.poll(() => rows.count()).toBeGreaterThan(firstPage.length);
        const bothPages = await ids();
        // New matches can sort before older ones within a category.
        expect(bothPages.filter(id => firstPage.includes(id))).toEqual(firstPage);
        expect(new Set(bothPages).size).toBe(bothPages.length);
        expect(await search(page, dialog, category, developer)).toBe(profession);
        await checkbox(dialog, developer).tap();
        await expect(checkbox(dialog, developer)).toBeChecked();
        await checkLayout(page, dialog, testInfo.outputPath('profession-picker-phone.png'));
        await page.keyboard.press('Escape');
        await expect(page.locator('dialog[open]')).toHaveCount(1);
        await expect(opener(page)).toBeFocused();
        await expect(page).toHaveURL(initial);
        expectFilters(pageAddress(page.url()).searchParams, category, []);

        await openPicker(page, true);
        await dialog.getByRole('searchbox').fill(developer);
        await expect(checkbox(dialog, developer)).toBeVisible();
        await expect(checkbox(dialog, developer)).not.toBeChecked();
        await checkbox(dialog, developer).tap();
        await apply(page, dialog, category, [profession], true);
        await expect(page.locator('dialog[open]')).toHaveCount(0);
        await expect(filters).toBeFocused();
        expect(await horizontalOverflow(page)).toBe(0);
    });
});
