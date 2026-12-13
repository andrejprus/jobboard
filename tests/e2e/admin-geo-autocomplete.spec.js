import { expect, test } from '@playwright/test';
import { flagAssetPattern, horizontalOverflow, signIn } from './helpers';

test('admin suggestions reuse the editable geography results and show the country on selection', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    const queries = [];
    page.on('request', (request) => {
        const url = new URL(request.url());
        if (url.pathname.endsWith('/geography/locations/search')) {
            queries.push([url.pathname, url.searchParams.get('q')]);
        }
    });
    await signIn(page, 'admin', '/admin/geography');
    const input = page.getByRole('combobox', { name: 'Search geography' });
    const list = page.getByRole('listbox', { name: 'Search geography' });
    const affix = page.locator('.form-combobox .form-affix .ui-country-flag');
    const clear = page.getByRole('button', { name: 'Clear selection', exact: true });
    const path = page.getByRole('navigation', { name: 'Location path' });

    await input.fill('Lithuania');
    const country = list.getByRole('option', { name: /Lithuania/ });
    await expect(country).not.toContainText(/\bLT\b/u);
    await expect(country.locator('img')).toHaveAttribute('src', flagAssetPattern('lt'));
    await input.press('Enter');
    await expect(input).toHaveValue('Lithuania');
    await expect(affix).toHaveAttribute('src', flagAssetPattern('lt'));
    await expect(path).toContainText('Lithuania');
    await expect(page.getByRole('button', { name: 'Edit Lithuania', exact: true })).toBeVisible();

    await input.fill('Viln');
    const city = list.getByRole('option').filter({ hasText: 'City' }).filter({ hasText: 'Vilnius' }).first();
    await expect(city).toContainText('Lithuania');
    await expect(city.locator('img')).toHaveAttribute('src', flagAssetPattern('lt'));
    await city.click();
    await expect(input).toHaveValue('Vilnius');
    await expect(affix).toHaveAttribute('src', flagAssetPattern('lt'));
    await expect(path).toContainText('Vilnius County');
    await page.getByRole('button', { name: 'Edit Vilnius', exact: true }).click();
    const editor = page.getByRole('dialog');
    await expect(editor.getByRole('navigation')).toContainText('Lithuania');
    await editor.getByRole('button', { name: 'Cancel' }).click();
    await clear.click();
    await expect(input).toHaveValue('');
    await expect(affix).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Lithuania', exact: true })).toBeVisible();
    expect(queries).toEqual([
        ['/api/v1/admin/geography/locations/search', 'Lithuania'],
        ['/api/v1/admin/geography/locations/search', 'Viln'],
    ]);
    expect(await horizontalOverflow(page)).toBe(0);
});
