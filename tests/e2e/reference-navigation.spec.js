import { expect, test } from '@playwright/test';
import { signIn } from './helpers';
import { jsonFrom, responseFor } from './employer-helpers';

test.use({ serviceWorkers: 'block' });

test('switches reference lists while an earlier response is pending', async ({ page }) => {
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    const earlier = '/api/v1/admin/references/categories';
    let release;
    const pending = new Promise((resolve) => { release = resolve; });
    await page.route((url) => url.pathname === earlier, async (route) => {
        await pending;
        await route.continue();
    });
    const requested = page.waitForRequest((request) => new URL(request.url()).pathname === earlier);
    try {
        await signIn(page, 'admin', '/admin/references');
        await requested;
        const select = page.getByRole('combobox', { name: 'Reference list', exact: true });
        const loaded = responseFor(page, 'GET', '/api/v1/admin/references/professions');
        await select.selectOption('professions');
        const result = await jsonFrom(await loaded);
        expect(result.data.length).toBeGreaterThan(0);
        await expect(select).toHaveValue('professions');
        await expect(page.getByTestId('profession-suggestions')).toBeVisible();
    } finally {
        release();
    }
    await page.unrouteAll({ behavior: 'wait' });
    const next = responseFor(page, 'GET', '/api/v1/admin/references/skills');
    await page.getByRole('combobox', { name: 'Reference list', exact: true }).selectOption('skills');
    await jsonFrom(await next);
    await expect(page.getByTestId('profession-suggestions')).toHaveCount(0);
    expect(errors).toEqual([]);
});
