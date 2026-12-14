import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { sessionHeaders, signIn, horizontalOverflow, selectInterfaceLanguage, expectPageReadyForContrast } from './helpers';
import { jsonFrom } from './employer-helpers';

test('admin geography discloses individual branches and supports keyboard navigation at 390 px', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    const requested = [];
    page.on('request', (request) => {
        const path = new URL(request.url()).pathname;
        if (path.includes('/api/v1/admin/geography')) requested.push(path);
    });

    await signIn(page, 'admin', '/admin/geography');
    await expect(page.getByRole('heading', { name: 'Geography' })).toBeVisible();
    const country = page.getByRole('button', { name: 'Lithuania', exact: true });
    await expect(country).toHaveAttribute('aria-expanded', 'false');
    await expectPageReadyForContrast(page);
    const collapsed = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(collapsed.violations).toEqual([]);
    expect(requested.filter((path) => path.endsWith('/regions') || path.endsWith('/cities'))).toEqual([]);

    await country.focus();
    await page.keyboard.press('Enter');
    const county = page.getByRole('button', { name: 'Vilnius County', exact: true });
    await expect(county).toBeVisible();
    expect(requested.filter((path) => path.endsWith('/regions'))).toEqual(['/api/v1/admin/geography/countries/LT/regions']);
    expect(requested.some((path) => path.endsWith('/cities'))).toBe(false);

    await county.click();
    await expect(county).toHaveAttribute('aria-expanded', 'true');
    await expect(page.getByRole('navigation', { name: 'Location path' })).toContainText('Vilnius County');
    await expect.poll(() => requested.filter((path) => path.endsWith('/cities')).length).toBe(1);

    await page.getByRole('combobox', { name: 'Search geography' }).fill('Siauliai');
    await page.keyboard.press('Escape');
    await expect(page.getByRole('button', { name: /Šiauliai/ }).first()).toBeVisible();
    expect(await horizontalOverflow(page)).toBe(0);

    await expectPageReadyForContrast(page);
    const axe = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(axe.violations.map(({ id, nodes }) => ({ id, targets: nodes.map(({ target }) => target) }))).toEqual([]);

    const language = page.getByTestId('interface-language');
    await selectInterfaceLanguage(language, 'pl');
    await expect(page.locator('html')).toHaveAttribute('lang', 'pl');
    await expect(page.getByRole('heading', { name: 'Geografia', exact: true })).toBeVisible();
    await expect(page.getByRole('combobox', { name: /szukaj|wyszukaj/i })).toHaveValue('Siauliai');
    await selectInterfaceLanguage(language, 'en');
    await expect(page.locator('html')).toHaveAttribute('lang', 'en');
});

test('the geography editor allows edits and hides creation inside an inactive branch', async ({ page }) => {
    await signIn(page, 'admin', '/admin/geography');
    const { value: csrf } = (await page.context().cookies()).find(({ name }) => name === 'XSRF-TOKEN');
    const headers = { ...sessionHeaders(page), 'X-XSRF-TOKEN': decodeURIComponent(csrf) };
    const path = '/api/v1/admin/geography';
    const { data: country } = await jsonFrom(await page.request.post(`${path}/countries`, {
        headers, data: { code: 'NZ', name: 'New Zealand' },
    }), 201);
    await jsonFrom(await page.request.post(`${path}/regions`, {
        headers, data: { country_id: country.id, code: 'NZ-TST', name: 'Test Region', type: 'region' },
    }), 201);
    await jsonFrom(await page.request.patch(`${path}/countries/${country.id}`, {
        headers, data: { is_active: false },
    }));

    await page.reload();
    const expand = page.getByRole('button', { name: 'New Zealand', exact: true });
    const branch = page.getByRole('listitem').filter({ has: expand });
    await expect(branch.getByRole('button', { name: 'Edit New Zealand', exact: true })).toBeVisible();
    await expect(branch.getByRole('button', { name: 'Add Region', exact: true })).toHaveCount(0);
    await expand.click();
    await expect(page.getByRole('button', { name: 'Edit Test Region', exact: true })).toBeVisible();
    await expect(page.getByRole('listitem').filter({ has: page.getByRole('button', { name: 'Edit Test Region', exact: true }) })
        .getByRole('button', { name: 'Add City', exact: true })).toHaveCount(0);
});
