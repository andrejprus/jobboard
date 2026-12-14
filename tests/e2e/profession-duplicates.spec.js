import { expect, test } from '@playwright/test';
import { jsonFrom } from './employer-helpers';
import { selectInterfaceLanguage } from './helpers';
import { pageAddress } from './page-address';

const catalog = '/api/v1/public/references/professions';
const term = 'advokatas';
const exactName = /^advokatas$/iu;
const filterIds = url => {
    const { pathname, searchParams } = new URL(url);
    if (pathname.startsWith('/api/')) return searchParams.getAll('profession_ids[]').sort();
    return pageAddress(url).searchParams.getAll('profession_ids[]').sort();
};

test('one Lithuanian profession checkbox covers the matching LPK and ESCO jobs across reload and language changes', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    const { data } = await jsonFrom(await page.request.get(catalog, { params: { locale: 'lt', q: term, per_page: 20 } }));
    const originals = data.filter(row => exactName.test(row.name));
    expect(originals.map(row => row.name)).toEqual(expect.arrayContaining(['Advokatas', 'advokatas']));
    const ids = originals.map(row => String(row.id)).sort();
    expect(new Set(ids).size).toBe(ids.length);

    await page.goto('/jobs?lang=lt');
    await page.getByRole('button', { name: 'Darbo skelbimo informacija', exact: true }).click();
    const trigger = page.getByTestId('profession-picker-open');
    const picker = page.getByTestId('profession-picker');
    const option = picker.getByRole('checkbox', { name: exactName });
    const selected = picker.locator('.form-chip-list li');
    const lawyer = page.locator('.job-filter-chips li').filter({ hasText: /advokatas/iu });
    await trigger.press('Enter');
    const [result] = await Promise.all([
        page.waitForResponse(response => {
            const url = new URL(response.url());
            return url.pathname === catalog && url.searchParams.get('q') === term;
        }),
        picker.getByRole('searchbox').fill(term),
    ]);
    const matches = (await jsonFrom(result)).data.filter(row => exactName.test(row.name));
    expect(matches).toHaveLength(1);
    expect(matches[0].profession_ids.map(String).sort()).toEqual(ids);
    await expect(option).toHaveCount(1);
    await option.press('Space');
    await expect(option).toBeChecked();
    await expect(selected).toHaveCount(1);
    await expect(selected).toContainText(/advokatas/iu);
    const [jobs] = await Promise.all([
        page.waitForResponse(response => new URL(response.url()).pathname === '/api/jobs' && filterIds(response.url()).length > 0),
        page.getByTestId('profession-apply').click(),
    ]);
    expect(jobs.ok()).toBe(true);
    expect(filterIds(jobs.url())).toEqual(ids);
    await expect.poll(() => filterIds(page.url())).toEqual(ids);
    await expect(lawyer).toHaveCount(1);

    await page.reload();
    await expect(trigger).toContainText(/advokatas/iu);
    await trigger.click();
    await picker.getByRole('searchbox').fill(term);
    await expect(option).toBeChecked();
    await expect(selected).toHaveCount(1);
    await page.keyboard.press('Escape');

    const language = page.getByTestId('interface-language');
    await selectInterfaceLanguage(language, 'en');
    for (const name of [/advocate/iu, /lawyer/iu]) await expect(page.locator('.job-filter-chips')).toContainText(name);
    expect(filterIds(page.url())).toEqual(ids);
    await selectInterfaceLanguage(language, 'lt');
    await expect(lawyer).toHaveCount(1);
    await lawyer.getByRole('button').click();
    await expect.poll(() => filterIds(page.url())).toEqual([]);
    expect(pageAddress(page.url()).searchParams.has('profession_id')).toBe(false);
    await expect(lawyer).toHaveCount(0);
});
