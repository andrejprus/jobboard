import { expect, test } from '@playwright/test';
import { jsonFrom } from './employer-helpers';
import { pageAddress } from './page-address';

async function loadPage(page, number, action) {
    const [response] = await Promise.all([
        page.waitForResponse(result => {
            const { pathname, searchParams } = new URL(result.url());
            return pathname === '/api/v1/public/references/professions'
                && searchParams.get('group_names') === '1' && searchParams.get('page') === String(number);
        }),
        action(),
    ]);
    const { data, meta } = await jsonFrom(response);
    expect(meta.current_page).toBe(number);
    expect(data.length).toBeGreaterThan(0);
    expect(data.some(entry => entry.paths?.length)).toBe(true);
    return data;
}

async function expectCategories(picker, entries) {
    await expect(picker.locator('input[data-profession-id]')).toHaveCount(entries.length);
    const groups = await picker.locator('.profession-category').evaluateAll(sections => sections.map(section => ({
        title: section.querySelector('.profession-category-title').innerText.trim(),
        rows: Array.from(section.querySelectorAll('.profession-options .occupation-choice'), row => ({
            id: row.querySelector('input[data-profession-id]').dataset.professionId,
            name: row.innerText.trim(),
        })),
    })));
    const titles = groups.map(group => group.title);
    expect(new Set(titles).size).toBe(titles.length);
    const { compare } = new Intl.Collator('en');
    expect(titles).toEqual([...titles].sort(compare));
    const rows = groups.flatMap(group => group.rows);
    expect(rows.map(row => row.id).sort()).toEqual(entries.map(entry => String(entry.id)).sort());
    expect(new Set(rows.map(row => row.name.normalize().toLocaleLowerCase('en'))).size).toBe(entries.length);
    const byId = new Map(entries.map(entry => [String(entry.id), entry]));
    for (const group of groups) {
        expect(group.title).toMatch(/^[^\p{L}]*\p{Lu}/u);
        expect(group.rows.length).toBeGreaterThan(0);
        const names = group.rows.map(row => row.name);
        expect(names).toEqual([...names].sort(compare));
        for (const { id, name } of group.rows) {
            const entry = byId.get(id);
            expect(name).toMatch(/^[^\p{L}]*\p{Lu}/u);
            expect(name.toLocaleLowerCase('en')).toBe(entry.name.trim().replace(/\s+/gu, ' ').toLocaleLowerCase('en'));
            if (entry.paths.length) expect(group.title.toLocaleLowerCase('en'))
                .toBe(entry.paths[0].category_name.trim().replace(/\s+/gu, ' ').toLocaleLowerCase('en'));
        }
    }
}

test('job search keeps a profession selected while the next page joins the alphabetized categories', async ({ page }, testInfo) => {
    const activate = control => testInfo.project.use.hasTouch ? control.tap() : control.press('Enter');
    await page.goto('/jobs?lang=en');
    const filters = page.getByRole('button', { name: 'Search filters', exact: true });
    const details = page.getByRole('button', { name: 'Vacancy details', exact: true });
    await expect(filters.or(details).first()).toBeVisible();
    if (await filters.isVisible()) await activate(filters);
    await activate(details);
    const picker = page.getByTestId('profession-picker');
    const first = await loadPage(page, 1, () => activate(page.getByTestId('profession-picker-open')));
    await expectCategories(picker, first);
    const chosen = first[0];
    const checkbox = picker.locator(`input[data-profession-id="${chosen.id}"]`);
    if (testInfo.project.use.hasTouch) await checkbox.tap();
    else await checkbox.press('Space');
    await expect(checkbox).toBeChecked();
    const second = await loadPage(page, 2, () => activate(picker.getByTestId('profession-more')));
    await expectCategories(picker, [...first, ...second]);
    await expect(picker.locator('.profession-category-title').nth(1)).toBeVisible();
    await expect(picker.locator('.profession-category .occupation-choice:nth-child(2)').first()).toBeVisible();
    await expect(checkbox).toBeChecked();
    await expect(picker.locator('input[data-profession-id]:checked')).toHaveCount(1);
    await activate(page.getByTestId('profession-apply'));
    await expect(picker).toBeHidden();
    await expect.poll(() => {
        const params = pageAddress(page.url()).searchParams;
        return [...params.getAll('profession_id'), ...params.getAll('profession_ids[]')].sort();
    }).toEqual((chosen.profession_ids ?? [chosen.id]).map(String).sort());
});
