import { expect, test } from '@playwright/test';
import { horizontalOverflow, selectInterfaceLanguage } from './helpers';
import { lpkPaths } from './occupation-fixture';
import { matchesPage, pageAddress } from './page-address';

test('popular roles open a localized profile without adding a level to the category tree', async ({ page }, testInfo) => {
    const { branch, data } = await lpkPaths(page.request);
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await page.setViewportSize({ width: 390, height: 900 });
    await page.goto(`${branch}?lang=en`);
    const main = page.locator('main#main');
    const popular = main.getByRole('region', { name: 'Popular occupations' });
    const role = popular.getByRole('link', { name: /Software developer/u });
    await expect(role).toHaveAttribute('href', new RegExp(`/job-categories/professions/${data.profession.id}(?:/_/|$)`));
    await role.click();
    await expect(page).toHaveURL(new RegExp(`/job-categories/professions/${data.profession.id}(?:/_/|$)`));
    const toggle = main.getByRole('button', { name: 'About this occupation' });
    await expect(toggle).toHaveAttribute('aria-expanded', 'true');
    const profile = main.getByRole('region', { name: 'About this occupation' });
    await expect(profile.getByRole('heading', { name: 'Software developer', exact: true })).toBeVisible();
    await expect(profile.getByRole('link', { name: /Software developers/u })).toBeVisible();
    await selectInterfaceLanguage(page.getByTestId('interface-language'), 'ru');
    await expect(main.getByRole('region', { name: 'О профессии' }).getByRole('heading', { name: 'Разработчик программного обеспечения', exact: true })).toBeVisible();
    expect(pageAddress(page.url()).pathname).toBe(`/job-categories/professions/${data.profession.id}`);
    await expect(main.getByRole('link', { name: 'Посмотреть вакансии', exact: true })).toHaveAttribute('href', new RegExp(`/profession_id/${data.profession.id}(?:/|$)`));
    expect(await horizontalOverflow(page)).toBe(0);
    await page.screenshot({ path: testInfo.outputPath('profession-profile.png') });
    expect(errors).toEqual([]);
});

test('occupation search resolves shared codes, keeps multiple professions, and refreshes the detail in place', async ({ page }, testInfo) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    const { data } = await lpkPaths(page.request);
    await page.goto('/jobs?lang=en&category_key=technology&subcategory_code=2512&profession_code=251203');
    await expect(page).toHaveURL(matchesPage(({ searchParams }) => searchParams.get('profession_id') === String(data.profession.id)));
    const trigger = page.getByTestId('profession-picker-open');
    const picker = page.getByTestId('profession-picker');
    await expect(trigger).toContainText('Software developer');
    await trigger.click();
    for (const [code, label] of [['251202', 'Software engineer'], ['251201', 'Computer systems engineer']]) {
        await picker.getByRole('searchbox').fill(code);
        await picker.getByRole('checkbox', { name: label, exact: true }).check();
    }
    await page.getByTestId('profession-apply').click();
    const values = () => pageAddress(page.url()).searchParams.getAll('profession_ids[]');
    await expect.poll(values).toHaveLength(3);
    const chosen = values();
    expect(chosen).toContain(String(data.profession.id));
    await page.reload();
    await trigger.click();
    const selected = picker.locator('.form-chip-list');
    for (const name of ['Software developer', 'Software engineer', 'Computer systems engineer']) await expect(selected).toContainText(name);
    await page.keyboard.press('Escape');
    const changeLanguage = page.getByTestId('interface-language');
    await selectInterfaceLanguage(changeLanguage, 'ru');
    await trigger.click();
    for (const name of ['Разработчик программного обеспечения', 'Инженер по программному обеспечению', 'Инженер по компьютерным системам']) {
        await expect(selected).toContainText(name);
    }
    expect(values()).toEqual(chosen);
    await page.keyboard.press('Escape');
    await expect(page.getByTestId('job-card').filter({ hasText: 'Search Fixture Engineer' })).toBeVisible();
    await page.screenshot({ path: testInfo.outputPath('profession-groups.png') });
    expect(await horizontalOverflow(page)).toBe(0);
    await page.goto('/jobs/seo-fixture-engineer?lang=en');
    const job = page.getByRole('main');
    await expect(job).toContainText('Software developer');
    await selectInterfaceLanguage(changeLanguage, 'ru');
    await expect(job).toContainText('Разработчик программного обеспечения');
    expect(errors).toEqual([]);
});
