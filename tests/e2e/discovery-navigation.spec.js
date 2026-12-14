import { test, expect } from '@playwright/test';
import { horizontalOverflow } from './helpers';

async function expectLocationLayout(links) {
    await expect(links.first().locator('.ui-country-flag')).toBeVisible();
    const misaligned = await links.evaluateAll((items) => items.filter((link) => {
        const rect = (selector) => link.querySelector(selector).getBoundingClientRect();
        const middle = (box) => box.y + box.height / 2;
        const center = middle(link.closest('li').getBoundingClientRect());
        const name = rect('.location-name');
        const count = rect('.discovery-branch-count');
        const line = parseFloat(getComputedStyle(link.querySelector('.location-name')).lineHeight);
        return count.top < name.bottom || Math.abs(count.left - name.left) > 1
            || Math.abs(middle(rect('.ui-country-flag')) - name.top - line / 2) > 1
            || [rect('.discovery-branch-copy'), link.getBoundingClientRect()]
                .some(box => Math.abs(middle(box) - center) > 1)
            || link.scrollWidth > link.clientWidth + 1;
    }).map(link => link.getAttribute('href')));
    expect(misaligned).toEqual([]);
}

test('location directory aligns controls, flags, counts and arrows at narrow and wide widths', async ({ page }) => {
    await page.route('**/api/v1/public/job-discovery/countries?*', async (route) => {
        const response = await route.fetch();
        const json = await response.json();
        Object.assign(json.data.children[0], { jobs_count: 12345, name: 'W'.repeat(60) });
        await route.fulfill({ response, json });
    });
    // Force the API fallback so the long localized label is tested independently of the first HTML.
    await page.route('**/job-locations?lang=en', async route => {
        const response = await route.fetch();
        await route.fulfill({ response, body: (await response.text()).replace('id="public-directory"', 'id="unused-directory"') });
    });
    await page.goto('/job-locations?lang=en');
    const main = page.locator('main#main');
    const countries = main.locator('.discovery-branch[href^="/job-locations/countries/"]');
    await expect(countries.first()).toBeVisible();
    await expect(countries.first().locator('.ui-country-flag')).toBeVisible();
    await expect(countries.first().locator('.discovery-branch-count')).toBeVisible();

    for (const width of [320, 390, 768, 1024, 1440]) {
        await page.setViewportSize({ width, height: 900 });
        await expectLocationLayout(countries.first());
        await expect.poll(() => main.evaluate((element) => {
            const boxes = ['.ui-breadcrumbs', '.location-search-panel', '.discovery-branch']
                .map((selector) => element.querySelector(selector).getBoundingClientRect());
            const title = element.querySelector('h1').getBoundingClientRect();
            const searchForm = element.querySelector('.discovery-location-search').getBoundingClientRect();
            const field = element.querySelector('.discovery-location-search .form-search-actions');
            const [search, action] = [...field.children].map(node => node.getBoundingClientRect());
            const centered = [...element.querySelectorAll('.discovery-branch-row')].every((row) => {
                const midpoints = [...row.children].filter(child => !child.matches('.ui-country-flag')).map((child) => {
                    const box = child.getBoundingClientRect();
                    return box.top + box.height / 2;
                });
                return row.children.length === 3 && Math.max(...midpoints) - Math.min(...midpoints) <= 1
                    && row.scrollWidth <= row.clientWidth + 1;
            });
            return {
                aligned: Math.abs(title.left - searchForm.left) <= 1 && boxes.every((box) => Math.abs(box.left - boxes[0].left) <= 1),
                controls: innerWidth < 640
                    ? action.top >= search.bottom && Math.abs(search.width - action.width) <= 1
                    : Math.abs(action.top - search.top) <= 1,
                centered,
            };
        })).toEqual({ aligned: true, controls: true, centered: true });
        expect(await horizontalOverflow(page)).toBe(0);
    }
});

test('a keyboard visitor can follow a localized breadcrumb back through the location directory', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 850 });
    await page.goto('/job-locations?lang=en');
    const main = page.locator('main#main');
    const countries = main.locator('.discovery-branch[href^="/job-locations/countries/"]');
    const name = await countries.first().locator('.location-name').innerText();
    await countries.first().press('Enter');
    const trail = main.locator('.ui-breadcrumbs');
    const current = trail.locator('[aria-current="page"]');
    await expect(current).toHaveText(name);
    await expect(current.locator('.ui-country-flag')).toBeVisible();
    await expect(trail.locator('a[aria-current]')).toHaveCount(0);
    await expect(trail.locator('.ui-breadcrumb-separator[aria-hidden="true"]')).toHaveCount(2);
    expect(await horizontalOverflow(page)).toBe(0);
    await trail.locator('a[href="/job-locations/_/lang/en"]').press('Enter');
    await expect(countries.first()).toBeVisible();
    await expect(current).toHaveText('Jobs by location');
});

test('country and region share city suggestions with a flag and keep the chosen language', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/job-locations?lang=en');
    const main = page.locator('main#main');
    const field = main.locator('.discovery-location-search').getByRole('combobox');
    for (const branch of [/^Lithuania Vacancies/u, /^Vilnius County Vacancies/u]) {
        await main.getByRole('link', { name: branch }).click();
        await expect(main.locator('.discovery-heading .ui-country-flag')).toBeVisible();
        await expect(field).toHaveValue('');
        await main.locator('.discovery-location-search [data-input-action=expand]').click();
        await expect(main.locator('.discovery-location-search').getByRole('option').first()).toBeVisible();
        await field.press('Escape');
        await field.fill('Vilni');
        const city = page.getByRole('option', { name: /^Vilnius\b/u }).first();
        await expect(city.locator('.ui-country-flag')).toBeVisible();
        await city.click();
        expect(await horizontalOverflow(page)).toBe(0);
    }
    await main.getByRole('button', { name: 'Open', exact: true }).click();
    await expect(page).toHaveURL(/\/job-locations\/cities\/\d+\/_\/lang\/en/u);
    await expect(main.getByRole('heading', { name: 'Vilnius', level: 1 })).toBeVisible();
});

test('uses the first directory without a second network request or page controls', async ({ page }) => {
    const calls = [];
    page.on('request', request => { if (request.url().includes('/job-discovery/')) calls.push(request.url()); });
    const response = await page.goto('/job-locations?lang=en');
    const html = await response.text();
    expect(html).toContain('id="public-directory"');
    const links = html.match(/href="[^"]*job-locations\/countries\//gu) ?? [];
    expect(links.length).toBeGreaterThan(0);
    await expect(page.locator('main#main .discovery-branch')).toHaveCount(links.length);
    await expect(page.locator('main#main .ui-pagination')).toHaveCount(0);
    expect(calls).toEqual([]);
});

test('regional directory preserves the complete list, keyboard search and the return from a city', async ({ page }) => {
    await page.setViewportSize({ width: 360, height: 800 });
    await page.goto('/job-locations?lang=en');
    const main = page.locator('main#main');
    await main.getByRole('link', { name: /^Lithuania Vacancies/u }).click();
    const region = main.getByRole('link', { name: /^Vilnius County Vacancies/u });
    await expectLocationLayout(region);
    const path = await region.getAttribute('href');
    const response = await page.goto(path);
    const html = await response.text();
    const directory = main.locator('.location-index .discovery-branch');
    const field = main.locator('#location-query');
    const links = html.match(/href="[^"]*job-locations\/cities\//gu) ?? [];
    expect(links.length).toBeGreaterThan(0);
    await expect(directory).toHaveCount(links.length);
    await expect(directory.locator('.ui-country-flag')).toHaveCount(links.length);
    await expectLocationLayout(directory);
    await page.setViewportSize({ width: 1024, height: 900 });
    await expectLocationLayout(directory);
    await page.setViewportSize({ width: 360, height: 800 });
    await expect(main.locator('.ui-pagination')).toHaveCount(0);
    await main.locator('.location-letters a[href="#location-V"]').press('Enter');
    await expect(main.locator('#location-V')).toBeFocused();
    await main.locator('#location-V').locator('..').getByRole('button').press('Enter');
    await expect(field).toBeFocused();
    await field.fill('ViLnIuS');
    await field.press('Enter');
    const city = main.getByRole('link', { name: /^Vilnius Vacancies/u }).first();
    await expect(city).toBeFocused();
    await city.press('Enter');
    await expect(page).toHaveURL(/\/job-locations\/cities\/\d+\/_\/lang\/en/u);
    await page.goBack();
    await expect(field).toHaveValue('ViLnIuS');
    await expect(city).toBeFocused();
    await field.fill('no-such-location-xyz');
    await expect(directory).toHaveCount(0);
    await field.press('Escape');
    await expect(field).toHaveValue('no-such-location-xyz');
    await expect(field).toHaveAttribute('aria-expanded', 'false');
    await field.press('Escape');
    await expect(directory).toHaveCount(links.length);
    expect(await horizontalOverflow(page)).toBe(0);
});
