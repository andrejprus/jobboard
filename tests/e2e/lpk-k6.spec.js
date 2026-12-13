import { expect, test } from '@playwright/test';
import { horizontalOverflow, signIn } from './helpers';

const codes = /833204|1-SD K6|\b8332\b/;

test('employer can find an occupation by code while seeing only its name', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, 'employer', '/employer/jobs/new');
    const profession = page.locator('#job-form-profession_id');
    await profession.fill('833204');
    const option = page.getByRole('listbox').getByRole('option').first();
    await expect(option).toBeVisible();
    await expect(option).not.toContainText(codes);
    const label = await option.locator('bdi').first().innerText();
    await option.click();
    await expect(profession).toHaveValue(label);
    await expect(page.getByText(codes)).toHaveCount(0);
    expect(await horizontalOverflow(page)).toBe(0);
    const lookup = page.locator('.form-combobox').filter({ has: profession });
    await lookup.getByRole('button', { name: 'Clear selection', exact: true }).click();
    await expect(profession).toHaveValue('');
});

test('admin LPK editor preserves the codes and reloads explicit profession and subgroup icons', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await signIn(page, 'admin', '/admin/references');
    for (const [kind, code] of [['professions', '833204'], ['subcategories', '8332']]) {
        let row;
        async function findRow() {
            await page.getByRole('combobox', { name: 'Reference list' }).selectOption(kind);
            const result = page.waitForResponse(response => {
                const url = new URL(response.url());
                return url.pathname.endsWith('/admin/references/' + kind) && url.searchParams.get('q') === code;
            });
            await page.locator('#reference-search').fill(code);
            const entry = (await (await result).json()).data.find(item => item.code === code);
            row = page.getByRole('row').filter({ has: page.locator('#reference-edit-' + entry.id) });
            await expect(row).toBeVisible();
            await expect(row).not.toContainText(code);
        }
        await findRow();
        await row.getByRole('button', { name: 'Edit', exact: true }).click();
        await expect(page.locator('textarea[name="name"]')).toHaveAttribute('lang', 'en');
        await expect(page.getByText(codes)).toHaveCount(0);
        await page.getByRole('button', { name: 'Choose icon', exact: true }).click();
        const dialog = page.getByRole('dialog', { name: 'Choose icon' });
        await dialog.getByRole('searchbox', { name: 'Search icons' }).fill('server');
        await dialog.getByRole('radio', { name: 'Server', exact: true }).check();
        await dialog.getByRole('button', { name: 'Use icon', exact: true }).click();
        const patch = page.waitForResponse((response) => response.request().method() === 'PATCH'
            && new URL(response.url()).pathname.includes('/admin/references/' + kind + '/'));
        await page.getByRole('button', { name: 'Save entry', exact: true }).click();
        const response = await patch;
        expect(response.status()).toBe(200);
        const { data } = await response.json();
        expect(data).toMatchObject({ icon_code: 'lucide:server', code });
        expect(data.sodra_k6).toBe(kind === 'professions' ? '8332' : undefined);
        await page.reload();
        await findRow();
        await expect(row.locator('.lucide-server')).toBeVisible();
    }
});
