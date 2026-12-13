import { expect, test } from '@playwright/test';
import { horizontalOverflow, registerCandidate, selectInterfaceLanguage } from './helpers';
import { applyJobPicker, openJobPicker } from './job-picker';
import { jsonFrom, responseFor } from './employer-helpers';

test('preferences save multiple native categories and subcategory codes across both profile routes', async ({ page }, testInfo) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await registerCandidate(page, 'occupation-preferences-' + testInfo.project.name + '@example.test');
    await page.goto('/candidate/preferences');
    const categories = page.locator('#desired_categories');
    const groups = page.locator('#desired_subcategory_codes');
    const picker = await openJobPicker(page, categories);
    const search = picker.getByRole('searchbox');
    await search.fill('technology');
    const root = picker.getByRole('checkbox', { name: 'IT, programming and data', exact: true });
    await root.check();
    const id = Number(await root.getAttribute('data-occupation-id'));
    for (const [code, name] of [['2512', 'Software developers'], ['2240', 'Paramedics']]) {
        await search.fill(code);
        const choice = picker.locator('[data-occupation-kind="subcategories"]').getByRole('checkbox', { name, exact: true });
        await choice.check();
    }
    await applyJobPicker(picker);
    await expect(groups).toHaveJSProperty('value', '2512,2240');
    const request = responseFor(page, 'PATCH', '/api/v1/candidate/preferences');
    await page.getByRole('button', { name: 'Save preferences' }).click();
    const response = await request;
    const patch = response.request().postDataJSON();
    expect(patch.desired_categories).toHaveLength(2);
    expect(patch.desired_categories).toContain(id);
    expect(patch.desired_categories.every(Number.isInteger)).toBe(true);
    expect(patch.desired_subcategory_codes).toEqual(['2512', '2240']);
    expect((await jsonFrom(response)).data).toMatchObject(patch);
    await page.goto('/candidate/profile?section=preferences');
    await expect(groups).toContainText('Software developers');
    await selectInterfaceLanguage(page.getByTestId('interface-language'), 'lt');
    await expect(groups).toContainText('Programinės įrangos kūrėjai');
    const reopened = await openJobPicker(page, groups);
    await reopened.getByRole('searchbox').fill('2240');
    await expect(reopened.getByRole('checkbox', { name: 'Paramedikai', exact: true })).toBeChecked();
    await reopened.getByTestId('occupation-filter-clear').click();
    await reopened.getByTestId('occupation-filter-cancel').click();
    await expect(groups).toBeFocused();
    await expect(groups).toHaveJSProperty('value', '2512,2240');
    await expect(categories).toHaveJSProperty('value', patch.desired_categories.join(','));
    expect(await horizontalOverflow(page)).toBe(0);
});
