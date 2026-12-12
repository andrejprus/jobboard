import { expect, test } from '@playwright/test';
import { horizontalOverflow, sessionHeaders, signIn } from './helpers';

test('occupation search expands the shared path and reports provenance in the editor', async ({ browserName, page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, 'admin', '/admin/references');
    const cookie = (await page.context().cookies()).find(({ name }) => name === 'XSRF-TOKEN');
    const create = async (kind, data) => {
        const response = await page.request.post('/api/v1/admin/references/' + kind, {
            headers: { ...sessionHeaders(page), 'X-XSRF-TOKEN': decodeURIComponent(cookie.value) }, data,
        });
        expect(response.status(), await response.text()).toBe(201);
        return (await response.json()).data;
    };
    const label = 'Maritime survey ' + browserName;
    const root = await create('categories', { name: label });
    const branch = await create('subcategories', { name: 'Underwater surveying', parent_id: root.registry_id });
    const role = await create('professions', {
        name: 'Acoustic surveyor', code: 'acoustic-surveyor-' + browserName, parent_id: branch.registry_id,
        description_labels: { en: 'Maps the seabed using acoustic measurements.' },
    });
    const otherRole = await create('professions', {
        name: 'Acoustic survey technician', code: 'acoustic-survey-technician-' + browserName, parent_id: branch.registry_id,
    });
    const tree = page.getByRole('tab', { name: 'Occupation tree', exact: true });
    await tree.click();
    await page.getByRole('searchbox', { name: 'Search', exact: true }).fill('acoustic-survey');
    const path = page.locator('[data-taxonomy-path="' + branch.registry_id + '"]');
    await expect(path).toHaveCount(1);
    await expect(path.getByRole('button', { name: branch.name, exact: true })).toBeVisible();
    const row = path.locator('[data-taxonomy-code="' + role.code + '"]');
    await expect(row).toBeVisible();
    await expect(path.locator('[data-taxonomy-code="' + otherRole.code + '"]')).toBeVisible();
    await row.getByRole('button', { name: 'Edit', exact: true }).click();
    const context = page.locator('[data-taxonomy-context]');
    await context.getByRole('button', { name: 'Coverage by language', exact: true }).press('Enter');
    const origins = context.getByRole('region', { name: 'Coverage by language' });
    await expect(origins.getByRole('listitem').filter({ hasText: 'English' })).toContainText('Edited by an administrator');
    await expect(origins.getByRole('listitem').filter({ hasText: 'French' })).toBeVisible();
    expect(await horizontalOverflow(page)).toBe(0);
    await page.getByRole('button', { name: 'Cancel', exact: true }).click();
    await expect(row.getByRole('button', { name: 'Edit', exact: true })).toBeFocused();
    await page.getByRole('tab', { name: 'Catalog quality', exact: true }).click();
    await page.locator('[data-taxonomy-issue="without_skills"]').click();
    await page.getByRole('searchbox', { name: 'Search', exact: true }).fill(otherRole.code);
    await expect(path.locator('[data-taxonomy-code="' + otherRole.code + '"]')).toBeVisible();
    await expect(path.locator('[data-taxonomy-code="' + role.code + '"]')).toHaveCount(0);
    await page.getByRole('tab', { name: 'Table', exact: true }).click();
    await expect(page.getByRole('combobox', { name: 'Reference list' })).toBeVisible();
});

test('administrators save and reset a category icon shown on the public site', async ({ browser, baseURL, page }) => {
    const jobs = await page.request.get('/api/v1/public/jobs?q=Platform+Engineer+E2E');
    expect(jobs.ok()).toBe(true);
    const { data: [job] } = await jobs.json();
    const categoryUrl = `/job-categories/categories/${job.category_id}`;
    const discovery = await page.request.get(`/api/v1/public/job-discovery/categories/${job.category_id}`, { headers: { 'Accept-Language': 'en' } });
    expect(discovery.ok()).toBe(true);
    const { data: { hierarchy: [category] } } = await discovery.json();
    expect(category.icon).toMatch(/^lucide:/u);
    expect(category.icon).not.toBe('lucide:server');

    await page.setViewportSize({ width: 1440, height: 900 });
    await signIn(page, 'admin', '/admin/references');
    await page.getByRole('searchbox', { name: 'Search', exact: true }).fill(category.name);
    const edit = page.getByRole('row').filter({ has: page.getByRole('cell', { name: category.name, exact: true }) })
        .getByRole('button', { name: 'Edit', exact: true });
    const openPicker = page.getByRole('button', { name: 'Choose icon', exact: true });
    const dialog = page.getByRole('dialog', { name: 'Choose icon' });
    const updatePath = `/api/v1/admin/references/categories/${job.category_id}`;
    async function saveIcon(code, effectiveCode) {
        const saved = page.waitForResponse((response) => response.request().method() === 'PATCH' && new URL(response.url()).pathname === updatePath);
        await page.getByRole('button', { name: 'Save entry', exact: true }).click();
        const response = await saved;
        expect(response.status(), await response.text()).toBe(200);
        expect(response.request().postDataJSON().icon_code).toBe(code);
        expect((await response.json()).data).toMatchObject({ icon: effectiveCode, icon_code: code, default_icon: category.icon });
    }

    await edit.click();
    await openPicker.click();
    await page.setViewportSize({ width: 390, height: 844 });
    await dialog.getByRole('searchbox', { name: 'Search icons' }).fill('server');
    await dialog.getByRole('radio', { name: 'Server', exact: true }).check();
    expect(await horizontalOverflow(page)).toBe(0);
    await dialog.getByRole('button', { name: 'Use icon', exact: true }).click();
    await saveIcon('lucide:server', 'lucide:server');
    await page.setViewportSize({ width: 1280, height: 900 });

    const visitor = await browser.newContext({ baseURL });
    try {
        const publicPage = await visitor.newPage();
        await publicPage.goto('/?lang=en');
        const homeIcon = publicPage.locator('[aria-labelledby="home-categories"] a').filter({ hasText: category.name })
            .locator('.lucide-server[data-size="category"]');
        await expect(homeIcon).toBeVisible();
        await expect(homeIcon).toHaveAttribute('aria-hidden', 'true');
        await expect(homeIcon).toHaveCSS('width', '32px');

        await publicPage.goto(categoryUrl + '?lang=en');
        const branch = publicPage.getByRole('link', { name: /^Platform infrastructure/u });
        await expect(branch.locator('.lucide-server[data-size="category"]')).toBeVisible();
        for (const width of [320, 390, 1440]) {
            await publicPage.setViewportSize({ width, height: 900 });
            expect(await horizontalOverflow(publicPage)).toBe(0);
        }

        await page.reload();
        await page.getByRole('searchbox', { name: 'Search', exact: true }).fill(category.name);
        await edit.click();
        await openPicker.click();
        await dialog.getByRole('button', { name: 'Clear icon', exact: true }).click();
        await saveIcon(null, category.icon);

        await publicPage.reload();
        await expect(branch.locator(`.lucide-${category.icon.slice('lucide:'.length)}[data-size="category"]`)).toBeVisible();
        await expect(branch.locator('.lucide-server')).toHaveCount(0);
    } finally {
        await visitor.close();
    }
});
