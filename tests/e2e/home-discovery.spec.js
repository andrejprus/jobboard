import { expect, test } from '@playwright/test';
import { horizontalOverflow } from './helpers';
import { matchesPage, pageAddress } from './page-address';

const shortcuts = [
    ['today', 'Last 24 hours', 'published_within', '1'],
    ['week', 'Last 7 days', 'published_within', '7'],
    ['salary', 'With salary', 'has_salary', '1'],
    ['remote', 'Remote', 'work_mode', 'remote'],
];
const format = new Intl.NumberFormat('en').format;
const section = (page, name) => page.locator(`main#main [aria-labelledby="home-${name}"]`);
const directoryLinks = (page, name) => section(page, name).getByRole('link');
const total = results => results.meta.total + (results.partners?.total ?? 0) + (results.uzt?.total ?? 0);

async function openHome(page) {
    const [response] = await Promise.all([
        page.waitForResponse(result => new URL(result.url()).pathname === '/api/v1/public/home'),
        page.goto('/?lang=en'),
    ]);
    expect(response.status()).toBe(200);
    const { data } = await response.json();
    await expect(page.locator('#app[data-v-app] main#main')).toBeVisible();
    expect(data.quick_counts.today).toBeGreaterThan(0);
    expect(data.quick_counts.salary).toBeGreaterThan(0);
    await expect(page.getByTestId('home-quick-today')).toBeVisible();
    return data;
}

async function expectLink(link, name, count, query) {
    expect(count).toBeGreaterThan(0);
    await expect(link).toHaveRole('link');
    await expect(link).toBeVisible();
    const label = RegExp.escape(name);
    const number = `(?<!\\d)${RegExp.escape(format(count))}(?!\\d)`;
    const description = new RegExp(`${label}.*${number}|${number}.*${label}`, 'su');
    await expect(link).toHaveAccessibleName(description);
    await expect(link).toContainText(description, { useInnerText: true });
    await expect(link.locator('svg[class*="lucide-"][aria-hidden="true"]').first()).toBeVisible();
    const lines = await link.locator('strong').evaluate(node => {
        const range = document.createRange();
        range.selectNodeContents(node);
        return new Set([...range.getClientRects()].map(rect => rect.top)).size;
    });
    expect(lines).toBe(1);
    const href = pageAddress(await link.getAttribute('href'), link.page().url());
    expect(href.origin).toBe(new URL(link.page().url()).origin);
    expect(href.pathname).toBe('/jobs');
    if (href.searchParams.has('lang')) expect(href.searchParams.get('lang')).toBe('en');
    href.searchParams.delete('lang');
    expect(href.searchParams.size).toBe(Object.keys(query).length);
    expect(Object.fromEntries(href.searchParams)).toEqual(query);
    expect(await link.evaluate(element => element.scrollWidth - element.clientWidth)).toBeLessThanOrEqual(1);
}

async function verifyHome(page, home) {
    expect(home.quick_counts.week).toBeGreaterThanOrEqual(home.quick_counts.today);
    for (const [key, name, field, value] of shortcuts) {
        const link = page.getByTestId('home-quick-' + key);
        const count = home.quick_counts[key];
        if (count === 0) {
            await expect(link).toHaveCount(0);
            await expect(page.locator(`main#main a[href*="/${field}/${value}"], main#main a[href*="${field}=${value}"]`)).toHaveCount(0);
            const response = await page.request.get('/api/jobs', { params: { [field]: value } });
            expect(response.ok()).toBe(true);
            expect(total(await response.json())).toBe(0);
        } else {
            await expectLink(link, name, count, { [field]: value });
        }
    }

    for (const [name, rows, key] of [
        ['professions', home.popular_professions, 'profession_id'],
        ['categories', home.categories, 'category_id'],
    ]) {
        expect(rows.length).toBeGreaterThan(0);
        await expect(section(page, name)).toHaveAccessibleName(/\S/u);
        const links = directoryLinks(page, name);
        await expect(links).toHaveCount(rows.length);
        for (const [index, row] of rows.entries()) {
            await expectLink(links.nth(index), row.name, row.jobs_count, { [key]: String(row.id) });
        }
    }
    expect(home.cities.length).toBeGreaterThan(0);
    const cities = directoryLinks(page, 'cities');
    await expect(cities).toHaveCount(home.cities.length);
    for (const [index, city] of home.cities.entries()) {
        const query = city.city_id
            ? { country_code: city.country, city_id: String(city.city_id) }
            : { city: city.name, country: city.country };
        if (city.city_id && city.region_id) query.region_id = String(city.region_id);
        await expectLink(cities.nth(index), city.name, city.jobs_count, query);
    }
    expect(await horizontalOverflow(page)).toBe(0);
}

async function follow(page, link, key, value, count, touch = false) {
    const [response] = await Promise.all([
        page.waitForResponse(result => {
            const url = new URL(result.url());
            return url.pathname === '/api/jobs' && url.searchParams.has(key);
        }),
        touch ? link.tap() : link.press('Enter'),
    ]);
    expect(response.status()).toBe(200);
    await expect(page).toHaveURL(matchesPage(url => url.pathname === '/jobs' && url.searchParams.get(key) === value));
    expect(new URL(response.url()).searchParams.getAll(key)).toEqual([value]);
    const results = await response.json();
    expect(total(results)).toBe(count);
    await expect(page.locator('.job-results-count .ui-badge')).toHaveText(format(count));
    if (results.data.length) {
        const first = page.getByTestId('job-card').first();
        await expect(first.getByRole('heading', { name: results.data[0].title, exact: true })).toBeVisible();
    }
    expect(await horizontalOverflow(page)).toBe(0);
}

test('home shortcut counts match the searches opened from the keyboard', async ({ page }, testInfo) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    const home = await openHome(page);
    await verifyHome(page, home);
    await page.screenshot({ path: testInfo.outputPath('home-shortcuts.png'), animations: 'disabled' });
    for (const [key, name, field, value] of shortcuts) {
        if (home.quick_counts[key] === 0) continue;
        await test.step(name, async () => {
            const link = page.getByTestId('home-quick-' + key);
            await follow(page, link, field, value, home.quick_counts[key]);
            await page.goBack();
            await expect(link).toBeVisible();
        });
    }
    const category = home.categories[0];
    await follow(page, directoryLinks(page, 'categories').first(), 'category_id', String(category.id), category.jobs_count);
    await expect(page.locator('.job-filter-chips')).toContainText(category.name);
});

test('the home search sends both selected professions to the catalogue', async ({ page }) => {
    await openHome(page);
    const form = page.getByRole('form', { name: 'Vacancy search' });
    await form.getByRole('button', { name: 'Search filters' }).click();
    await form.getByTestId('profession-picker-open').press('Enter');
    const dialog = page.getByRole('dialog').filter({ has: page.getByTestId('profession-picker') });
    const ids = [];
    for (const name of ['Software developer', 'Software engineer']) {
        const results = page.waitForResponse(response => {
            const url = new URL(response.url());
            return url.pathname.endsWith('/references/professions') && url.searchParams.get('q') === name;
        });
        await dialog.getByRole('searchbox').fill(name);
        const { data } = await (await results).json();
        const entry = data.find(row => row.name.toLowerCase() === name.toLowerCase());
        expect(entry.paths.length).toBeGreaterThan(0);
        const box = dialog.getByRole('checkbox', { name, exact: true });
        await expect(box).toHaveAttribute('data-profession-id', String(entry.id));
        await box.check();
        ids.push(...(entry.profession_ids ?? [entry.id]).map(String));
    }
    await dialog.getByTestId('profession-apply').click();
    await expect(form.getByTestId('profession-picker-open')).toBeFocused();
    const [response] = await Promise.all([
        page.waitForResponse(result => new URL(result.url()).pathname === '/api/jobs'),
        form.getByTestId('home-submit-search').click(),
    ]);
    expect(response.ok()).toBe(true);
    for (const url of [new URL(response.url()), pageAddress(page.url())]) {
        expect(url.searchParams.getAll('profession_ids[]').sort()).toEqual([...ids].sort());
    }
    expect(pageAddress(page.url()).searchParams.get('lang')).toBe('en');
});

test.describe('phone home page', () => {
    test.use({ viewport: { width: 320, height: 780 }, hasTouch: true });

    test('a visitor opens vacancies with salary and then a popular profession by touch', async ({ page }, testInfo) => {
        const home = await openHome(page);
        await verifyHome(page, home);
        await follow(page, page.getByTestId('home-quick-salary'), 'has_salary', '1', home.quick_counts.salary, true);
        await page.goBack();
        const profession = home.popular_professions[0];
        const link = directoryLinks(page, 'professions').first();
        await expect(link).toBeVisible();
        await link.scrollIntoViewIfNeeded();
        await expect(link).toBeInViewport({ ratio: 1 });
        await page.screenshot({ path: testInfo.outputPath('home-professions-phone.png'), animations: 'disabled' });
        await follow(page, link, 'profession_id', String(profession.id), profession.jobs_count, true);
        await expect(page.locator('.job-filter-chips')).toContainText(profession.name);
    });
});
