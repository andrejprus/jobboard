import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { signIn } from './helpers';

test('admin geography discloses individual branches and supports keyboard navigation at 390 px', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    const requested = [];
    page.on('request', (request) => {
        const path = new URL(request.url()).pathname;
        if (path.includes('/api/v1/admin/geography')) requested.push(path);
    });

    await signIn(page, 'admin', '/admin/geography');
    await expect(page.getByRole('heading', { name: 'Geography' })).toBeVisible();
    const country = page.getByRole('button', { name: 'Expand Lithuania', exact: true });
    await expect(country).toBeVisible();
    expect(requested.filter((path) => path.endsWith('/regions') || path.endsWith('/cities'))).toEqual([]);

    await country.focus();
    await page.keyboard.press('Enter');
    const county = page.getByRole('button', { name: 'Expand Vilnius County', exact: true });
    await expect(county).toBeVisible();
    expect(requested.filter((path) => path.endsWith('/regions'))).toEqual(['/api/v1/admin/geography/countries/LT/regions']);
    expect(requested.some((path) => path.endsWith('/cities'))).toBe(false);

    await county.click();
    await expect(page.getByRole('button', { name: 'Collapse Vilnius County', exact: true })).toBeVisible();
    await expect(page.getByRole('navigation', { name: 'Location path' })).toContainText('Vilnius County');
    await expect.poll(() => requested.filter((path) => path.endsWith('/cities')).length).toBe(1);

    await page.getByRole('searchbox', { name: 'Search geography' }).fill('Siauliai');
    await expect(page.getByRole('button', { name: /Šiauliai/ }).first()).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(390);

    const axe = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
    expect(axe.violations.map(({ id, nodes }) => ({ id, targets: nodes.map(({ target }) => target) }))).toEqual([]);
});
