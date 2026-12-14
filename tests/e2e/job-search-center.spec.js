import { expect, test } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { checkPublicLocales, signIn, horizontalOverflow, sessionHeaders, waitForContentArrival } from './helpers';
import { matchesPage, pageAddress } from './page-address';

const fixture = 'Platform Engineer E2E';

test('active locales render public vacancy search at 320 pixels', { tag: '@public-locale-sweep' }, async ({ page }) => {
    await checkPublicLocales(page, `/jobs?q=${encodeURIComponent(fixture)}&work_mode=hybrid`, 'jobs.search.title', async (page, catalog) => {
        await expect(page.getByRole('searchbox', { name: catalog['home.search.keyword'] })).toHaveValue(fixture);
        await expect(page.getByRole('button', { name: catalog['home.search.filters'], exact: true })).toBeVisible();
        await expect(page.getByRole('heading', { name: fixture, exact: true })).toBeVisible();
    });
});

test('desktop search restores URL filters and the quick preview through browser history', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/jobs?q=Platform+Engineer+E2E&work_mode=hybrid');
    const card = page.getByRole('heading', { name: fixture, exact: true });
    await expect(card).toBeVisible();
    await expect(page.getByRole('complementary', { name: 'Search filters' })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Search filters', exact: true })).toBeHidden();
    const preview = page.getByRole('button', { name: 'Quick preview ' + fixture });
    await preview.click();
    await expect(page).toHaveURL(matchesPage(({ searchParams }) => searchParams.has('preview')));
    const panel = page.getByRole('complementary', { name: 'Quick preview' });
    await expect(panel.getByRole('heading', { name: fixture })).toBeVisible();
    await expect(panel.getByText('Hybrid', { exact: true })).toBeVisible();
    await expect(panel.getByText(/EUR.*Monthly · Gross/)).toBeVisible();
    await expect(panel.getByRole('heading', { name: 'Quick preview', exact: true })).toBeFocused();
    await waitForContentArrival(page);
    const accessibility = await new AxeBuilder({ page }).include('.job-search-center')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(accessibility.violations).toEqual([]);

    await panel.getByRole('button', { name: 'Close', exact: true }).click();
    await expect(preview).toBeFocused();
    const workMode = page.getByRole('button', { name: /^Remove Work format/ });
    await expect(workMode).toHaveText(/Hybrid/);
    await page.getByLabel('Work format', { exact: true }).selectOption('office');
    await expect(workMode).toHaveText(/Hybrid/);
    await expect(page).toHaveURL(matchesPage(({ searchParams }) => searchParams.get('work_mode') === 'hybrid'));
    await workMode.click();
    await expect(page).toHaveURL(matchesPage(({ searchParams }) => !searchParams.has('work_mode')));
    await page.goBack();
    await expect(page).toHaveURL(matchesPage(({ searchParams }) => searchParams.get('work_mode') === 'hybrid'));
    await expect(workMode).toBeVisible();
    await page.reload();
    await expect(card).toBeVisible();
    await expect(page.getByRole('searchbox', { name: 'Profession or skill' })).toHaveValue(fixture);
});

test('switching inline previews keeps results loaded and restores the previous vacancy from history', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 700 });
    await page.goto('/jobs?q=E2E&lang=en');
    const first = page.getByRole('button', { name: 'Quick preview ' + fixture });
    const secondTitle = 'Infrastructure Specialist E2E';
    const second = page.getByRole('button', { name: 'Quick preview ' + secondTitle });
    await expect(first).toBeVisible();
    await expect(second).toBeVisible();
    const listRequests = [];
    page.on('request', (request) => {
        if (new URL(request.url()).pathname === '/api/jobs') listRequests.push(request.url());
    });
    const panel = page.getByRole('complementary', { name: 'Quick preview' });
    await first.click();
    await expect(panel.getByRole('heading', { name: fixture, exact: true })).toBeVisible();
    const firstUrl = page.url();
    await second.click();
    await expect(panel.getByRole('heading', { name: secondTitle, exact: true })).toBeVisible();
    await expect(second).toHaveAttribute('aria-pressed', 'true');
    await expect(first).toHaveAttribute('aria-pressed', 'false');
    await expect(page).not.toHaveURL(firstUrl);
    expect(listRequests).toEqual([]);

    const detail = panel.getByRole('link', { name: 'View Details' });
    const secondUrl = page.url();
    await detail.scrollIntoViewIfNeeded();
    const offset = await page.evaluate(() => window.scrollY);
    await detail.click();
    await expect(page.getByRole('heading', { level: 1, name: secondTitle, exact: true })).toBeVisible();
    await page.goBack();
    await expect(page).toHaveURL(secondUrl);
    await expect(panel.getByRole('heading', { name: secondTitle, exact: true })).toBeVisible();
    await expect.poll(() => page.evaluate(() => window.scrollY)).toBe(offset);
    await page.goBack();
    await expect(page).toHaveURL(firstUrl);
    await expect(panel.getByRole('heading', { name: fixture, exact: true })).toBeVisible();
    await expect(first).toHaveAttribute('aria-pressed', 'true');
});

test('medium screens keep the vacancy in a keyboard-operated drawer and reuse it across layouts', async ({ page }, testInfo) => {
    await page.setViewportSize({ width: 1024, height: 650 });
    const listRequests = [];
    const previewRequests = [];
    page.on('request', (request) => {
        const { pathname } = new URL(request.url());
        if (pathname === '/api/jobs') listRequests.push(request.url());
        if (/^\/api\/v1\/public\/jobs\/[^/]+$/u.test(pathname)) previewRequests.push(request.url());
    });
    await page.goto('/jobs?q=Platform+Engineer+E2E&work_mode=hybrid&lang=en');
    const card = page.getByTestId('job-card').filter({ has: page.getByRole('heading', { name: fixture, exact: true }) });
    const link = card.getByRole('link', { name: fixture, exact: true });
    const trigger = card.getByRole('button', { name: 'Quick preview ' + fixture });
    await expect(trigger).toBeVisible();
    await trigger.scrollIntoViewIfNeeded();
    const scrollPosition = await page.evaluate(() => window.scrollY);
    expect(scrollPosition).toBeGreaterThan(0);
    const searchRequestCount = listRequests.length;
    const slug = (await link.getAttribute('href')).split('/').at(-1);

    await trigger.press('Enter');
    const drawer = page.getByRole('dialog', { name: 'Quick preview' });
    const drawerTitle = drawer.getByRole('heading', { name: 'Quick preview', exact: true });
    await expect(drawerTitle).toBeFocused();
    await expect(drawer).toHaveAttribute('data-placement', 'center');
    await expect(drawer.getByRole('heading', { name: fixture, exact: true })).toBeVisible();
    await expect(drawer.getByText('Hybrid', { exact: true })).toBeVisible();
    await expect(page.getByRole('complementary', { name: 'Quick preview' })).toHaveCount(0);
    expect(Object.fromEntries(pageAddress(page.url()).searchParams)).toMatchObject({
        q: fixture, work_mode: 'hybrid', lang: 'en', preview: slug,
    });
    await waitForContentArrival(page);
    const accessibility = await new AxeBuilder({ page }).include('dialog[open]')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(accessibility.violations).toEqual([]);
    await page.screenshot({ path: testInfo.outputPath('preview-drawer-1024.png'), animations: 'disabled' });

    const close = drawer.getByRole('button', { name: 'Close', exact: true });
    const fullDetails = drawer.getByRole('link', { name: 'View Details' });
    await close.focus();
    await page.keyboard.press('Shift+Tab');
    await expect(fullDetails).toBeFocused();
    await page.keyboard.press('Tab');
    await expect(close).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(drawer).toHaveCount(0);
    await expect(trigger).toBeFocused();
    await expect(page).toHaveURL(matchesPage(({ searchParams }) => !searchParams.has('preview')));
    expect(await page.evaluate(() => window.scrollY)).toBe(scrollPosition);

    await page.goBack();
    await expect(drawer.getByRole('heading', { name: fixture, exact: true })).toBeVisible();
    const openedUrl = page.url();
    const requestCount = previewRequests.length;
    await page.setViewportSize({ width: 1440, height: 900 });
    const sidebar = page.getByRole('complementary', { name: 'Quick preview' });
    await expect(sidebar.getByRole('heading', { name: fixture, exact: true })).toBeVisible();
    await expect(sidebar.getByRole('heading', { name: 'Quick preview', exact: true })).toBeFocused();
    await expect(trigger).toHaveAttribute('aria-pressed', 'true');
    await expect(drawer).toHaveCount(0);
    await expect(page).toHaveURL(openedUrl);
    await page.screenshot({ path: testInfo.outputPath('preview-inline-1440.png'), animations: 'disabled' });

    await page.setViewportSize({ width: 3440, height: 1440 });
    await expect(sidebar.getByRole('heading', { name: fixture, exact: true })).toBeVisible();
    const sidebarWidth = await sidebar.evaluate((element) => element.getBoundingClientRect().width);
    expect(sidebarWidth).toBeGreaterThanOrEqual(420);
    expect(sidebarWidth).toBeLessThanOrEqual(600);
    expect(await horizontalOverflow(page)).toBe(0);

    await page.setViewportSize({ width: 1024, height: 650 });
    await expect(drawer.getByRole('heading', { name: fixture, exact: true })).toBeVisible();
    await expect(drawerTitle).toBeFocused();
    expect(previewRequests).toHaveLength(requestCount);

    await page.setViewportSize({ width: 390, height: 844 });
    await expect(drawer).toHaveCount(0);
    await expect(sidebar).toHaveCount(0);
    await expect(trigger).toHaveCount(0);
    await expect(link).toBeFocused();
    await expect(link).toHaveAttribute('href', '/jobs/' + slug);
    await expect(page).toHaveURL(openedUrl);
    expect(listRequests).toHaveLength(searchRequestCount);
    expect(previewRequests).toHaveLength(requestCount);
    expect(await horizontalOverflow(page)).toBe(0);
});

test('a failed drawer preview can retry without reloading vacancy results', async ({ page }) => {
    await page.setViewportSize({ width: 1024, height: 800 });
    await page.goto('/jobs?q=Platform+Engineer+E2E');
    const card = page.getByTestId('job-card').filter({ has: page.getByRole('heading', { name: fixture, exact: true }) });
    const title = card.getByRole('link', { name: fixture, exact: true });
    const slug = (await title.getAttribute('href')).split('/').at(-1);
    const endpoint = (url) => new URL(url).pathname === '/api/v1/public/jobs/' + slug;
    let releaseFailure;
    const pending = new Promise((resolve) => { releaseFailure = resolve; });
    await page.route(endpoint, async (route) => {
        await pending;
        await route.fulfill({ status: 503, json: { message: 'Preview temporarily unavailable.' } });
    }, { times: 1 });
    const listRequests = [];
    page.on('request', (request) => {
        if (new URL(request.url()).pathname === '/api/jobs') listRequests.push(request.url());
    });
    const trigger = card.getByRole('button', { name: 'Quick preview ' + fixture });
    const drawer = page.getByRole('dialog', { name: 'Quick preview' });
    try {
        await trigger.click();
        await expect(drawer.getByRole('status')).toBeVisible();
        await expect(drawer.getByRole('button', { name: 'Close', exact: true })).toBeEnabled();
    } finally {
        releaseFailure();
    }
    await expect(drawer.getByRole('alert')).toContainText('Preview temporarily unavailable.');
    const refreshed = page.waitForResponse((response) => endpoint(response.url()) && response.ok());
    await drawer.getByRole('button', { name: 'Try again', exact: true }).click();
    await refreshed;
    await expect(drawer.getByRole('heading', { name: fixture, exact: true })).toBeVisible();
    await drawer.getByRole('button', { name: 'Close', exact: true }).click();
    await expect(trigger).toBeFocused();
    expect(listRequests).toEqual([]);
});

test('a narrow screen skips the preview request and can reset an empty search', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    const previewRequests = [];
    page.on('request', (request) => {
        if (/\/api\/v1\/public\/jobs\/[^/?]+$/.test(request.url())) previewRequests.push(request.url());
    });
    await page.goto('/jobs?q=Platform+Engineer+E2E');
    const card = page.getByRole('heading', { name: fixture, exact: true });
    const link = card.getByRole('link');
    await expect(link).toBeVisible();
    const slug = (await link.getAttribute('href')).split('/').at(-1);
    await page.goto('/jobs?q=Platform+Engineer+E2E&preview=' + slug);
    await expect(card).toBeVisible();
    await expect(page.getByRole('complementary', { name: 'Quick preview' })).toHaveCount(0);
    await expect(page.getByRole('dialog', { name: 'Quick preview' })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Quick preview ' + fixture })).toHaveCount(0);
    expect(previewRequests).toEqual([]);
    await expect(link).toHaveAttribute('href', '/jobs/' + slug);

    await page.getByRole('searchbox', { name: 'Profession or skill' }).fill('vacancy-with-no-matches-e2e');
    await page.getByRole('button', { name: 'Search', exact: true }).click();
    const empty = page.locator('[data-state=empty]');
    await expect(empty).toContainText('No jobs found matching your criteria.');
    await empty.getByRole('button', { name: 'Clear all', exact: true }).click();
    await expect(page).toHaveURL(/\/jobs$/);
    await expect(page.locator('#job-search-results')).toBeFocused();
    await expect(page.getByRole('searchbox', { name: 'Profession or skill' })).toHaveValue('');
    await expect(page.getByTestId('job-card').first()).toBeVisible();
    await page.goBack();
    await expect(empty).toBeVisible();
    expect(await horizontalOverflow(page)).toBe(0);
});

test('radius needs city coordinates and salary sorting supplies missing units', async ({ page }) => {
    const regionResult = await page.request.get('/api/v1/countries/LT/regions');
    expect(regionResult.ok()).toBeTruthy();
    const { data: regions } = await regionResult.json();
    const regionIds = Object.fromEntries(regions.map((region) => [region.code, region.id]));
    const city = async (regionId, name) => {
        const result = await page.request.get('/api/v1/regions/' + regionId + '/cities', { params: { q: name } });
        expect(result.ok()).toBeTruthy();
        return (await result.json()).data.find((item) => item.name === name).id;
    };
    const siauliai = await city(regionIds['LT-SA'], 'Šiauliai');
    const vilnius = await city(regionIds['LT-VL'], 'Vilnius');
    const radius = page.getByLabel('Search radius (km)');
    const sort = page.getByLabel('Sort by');

    await page.goto('/jobs?country_code=LT&region_id=' + regionIds['LT-SA'] + '&city_id=' + siauliai);
    await expect(page.getByRole('combobox', { name: 'City', exact: true })).toHaveValue('Šiauliai');
    await expect(radius).toBeDisabled();
    await expect(sort.locator('option[value="salary_asc"]')).toBeEnabled();
    await sort.selectOption('salary_asc');
    await expect(page).toHaveURL(matchesPage(url => url.searchParams.get('sort') === 'salary_asc'
        && url.searchParams.get('salary_currency') === 'EUR'
        && url.searchParams.get('salary_period') === 'reported'));
    await page.goto('/jobs?country_code=LT&region_id=' + regionIds['LT-VL'] + '&city_id=' + vilnius
        + '&salary_currency=EUR&salary_period=monthly');
    await expect(radius).toBeEnabled();
    await radius.fill('20');
    await page.getByRole('button', { name: 'Apply filters' }).click();
    await expect(page).toHaveURL(matchesPage(({ searchParams }) => searchParams.get('radius_km') === '20'));
    await expect(page.getByRole('heading', { name: fixture, exact: true })).toBeVisible();
    const request = page.waitForRequest((request) => new URL(request.url()).searchParams.get('sort') === 'salary_asc');
    await sort.selectOption('salary_asc');
    expect(new URL((await request).url()).searchParams.get('salary_currency')).toBe('EUR');
    await page.getByRole('button', { name: /^Remove Country/ }).click();
    await expect(page).toHaveURL(matchesPage(({ searchParams }) => ['region_id', 'city_id', 'radius_km'].every(key => !searchParams.has(key))));
    await page.getByRole('button', { name: /^Remove Pay period/ }).click();
    await expect(page).toHaveURL(matchesPage(({ searchParams }) => !searchParams.has('salary_period') && searchParams.get('sort') !== 'salary_asc'));
    await expect(sort.locator('option[value="salary_asc"]')).toBeEnabled();
});

test('invalid search links report their errors and keep the keyword editable', async ({ page }) => {
    const invalidKeyword = 'x'.repeat(151);
    await page.goto('/jobs?q=' + invalidKeyword);
    const search = page.getByRole('searchbox', { name: 'Profession or skill' });
    await expect(page.locator('[data-state=error]')).toBeVisible();
    await expect(search).toHaveValue(invalidKeyword);
    await expect(search).toHaveAttribute('aria-invalid', 'true');
    await search.fill(fixture);
    await page.getByRole('button', { name: 'Search', exact: true }).click();
    await expect(page.getByRole('heading', { name: fixture, exact: true })).toBeVisible();
    await expect(search).not.toHaveAttribute('aria-invalid', 'true');
});

test('mobile candidate opens the filter drawer and restores a saved search', async ({ page }, testInfo) => {
    await page.setViewportSize({ width: 390, height: 850 });
    await signIn(page, 'seeker', '/candidate/jobs?q=Platform+Engineer+E2E');
    await expect(page.getByRole('heading', { name: fixture, exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Quick preview ' + fixture })).toBeHidden();
    const filterTrigger = page.getByRole('button', { name: 'Search filters', exact: true });
    await filterTrigger.focus();
    await page.keyboard.press('Enter');
    const drawer = page.getByRole('dialog', { name: 'Search filters' });
    await expect(drawer).toBeVisible();
    await expect(drawer.getByRole('button', { name: 'Apply filters', exact: true })).toBeInViewport();
    await waitForContentArrival(page);
    const accessibility = await new AxeBuilder({ page }).include('dialog[open]')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(accessibility.violations).toEqual([]);
    await drawer.getByRole('button', { name: 'Vacancy details', exact: true }).click();
    await drawer.getByLabel('Work format').selectOption('hybrid');
    await drawer.getByRole('button', { name: 'Apply filters', exact: true }).click();
    await expect(drawer).toBeHidden();
    await expect(filterTrigger).toBeFocused();
    await expect(page).toHaveURL(matchesPage(({ searchParams }) => searchParams.get('work_mode') === 'hybrid'));
    await expect(page.getByRole('heading', { name: fixture, exact: true })).toBeVisible();

    await page.getByRole('button', { name: 'Save changes', exact: true }).click();
    const saveDialog = page.getByRole('dialog', { name: 'Save search' });
    const savedSearch = `Hybrid platform roles (${testInfo.project.name})`;
    await saveDialog.getByLabel('Name this search').fill(savedSearch);
    const saved = page.waitForResponse((response) =>
        response.url().endsWith('/api/v1/candidate/saved-searches') && response.request().method() === 'POST');
    await saveDialog.getByRole('button', { name: 'Save search', exact: true }).click();
    expect((await saved).status()).toBe(201);
    await expect(page.getByText('Search saved.', { exact: false })).toBeVisible();
    await page.getByRole('status').filter({ hasText: 'Search saved.' }).getByRole('link', { name: 'Saved searches' }).click();
    await page.getByRole('link', { name: savedSearch, exact: true }).click();
    await expect(page).toHaveURL(matchesPage(({ pathname, searchParams }) => pathname === '/candidate/jobs' && searchParams.get('work_mode') === 'hybrid'));
    await expect(page.getByRole('heading', { name: fixture, exact: true })).toBeVisible();
    expect(await horizontalOverflow(page)).toBe(0);
});

test('editing a saved search updates the named entry from a filter-only link and the saved list', async ({ page }) => {
    await signIn(page, 'seeker', '/candidate/saved-searches');
    const link = page.getByRole('link', { name: 'Infrastructure watch', exact: true });
    const savedUrl = pageAddress(await link.getAttribute('href'), page.url());
    const id = savedUrl.searchParams.get('saved_search_id');
    expect(id).toMatch(/^\d+$/);
    savedUrl.searchParams.delete('saved_search_id');
    await page.goto(savedUrl.href);
    const save = page.getByRole('button', { name: 'Save changes', exact: true });
    const mode = page.getByLabel('Work format', { exact: true });
    await expect(page.getByText('Infrastructure watch', { exact: false }).last()).toBeVisible();
    await expect(save).toHaveCount(0);
    await page.getByRole('complementary', { name: 'Search filters', exact: true })
        .getByRole('button', { name: 'Vacancy details', exact: true }).click();
    await mode.selectOption('hybrid');
    await expect(save).toBeVisible();
    await mode.selectOption('');
    await expect(save).toHaveCount(0);
    await mode.selectOption('remote');
    const update = page.waitForResponse(r => r.url().endsWith('/candidate/saved-searches/' + id) && r.request().method() === 'PUT');
    await save.click();
    expect((await update).status()).toBe(200);
    await expect(save).toHaveCount(0);
    await expect(page).toHaveURL(matchesPage(({ searchParams }) => searchParams.get('work_mode') === 'remote'));
    await page.goto('/candidate/saved-searches');
    await expect(link).toHaveCount(1);
    await link.click();
    await expect(page).toHaveURL(matchesPage(({ searchParams }) => searchParams.get('saved_search_id') === id));
    await page.reload();
    await expect(mode).toHaveValue('remote');
    await expect(save).toHaveCount(0);
    await page.setViewportSize({ width: 390, height: 850 });
    await page.getByRole('button', { name: 'Search filters', exact: true }).click();
    const drawer = page.getByRole('dialog', { name: 'Search filters' });
    await drawer.getByLabel('Work format').selectOption('hybrid');
    await drawer.getByRole('button', { name: 'Save changes', exact: true }).click();
    await expect(page.getByRole('status').filter({ hasText: 'Search saved.' })).toBeVisible();
    await page.reload();
    await expect(page).toHaveURL(matchesPage(({ searchParams }) => searchParams.get('work_mode') === 'hybrid'));
});

test('a direct link shared by two saved searches leaves the choice of entry to the candidate', async ({ page }) => {
    await signIn(page, 'seeker', '/candidate');
    const q = 'duplicate-filter-e2e';
    const { value: csrf } = (await page.context().cookies()).find(({ name }) => name === 'XSRF-TOKEN');
    const headers = { ...sessionHeaders(page), 'X-XSRF-TOKEN': decodeURIComponent(csrf) };
    for (const title of ['First duplicate', 'Second duplicate']) {
        const response = await page.request.post('/api/v1/candidate/saved-searches', { headers, data: { title, q } });
        expect(response.status()).toBe(201);
    }
    await page.goto('/candidate/jobs?q=' + q);
    const keyword = page.getByRole('searchbox', { name: 'Profession or skill' });
    await keyword.fill('modified-duplicate-filter');
    await page.getByRole('button', { name: 'Save changes', exact: true }).click();
    const dialog = page.getByRole('dialog', { name: 'Save search' });
    await expect(dialog.getByLabel('Name this search')).toHaveValue('modified-duplicate-filter');
    await dialog.getByRole('button', { name: 'Cancel' }).click();
    await page.goto('/candidate/saved-searches');
    for (const title of ['First duplicate', 'Second duplicate']) {
        await expect(page.getByRole('link', { name: title, exact: true })).toHaveAttribute('href', /\/q\/duplicate-filter-e2e\/saved_search_id\/\d+/);
    }
});
