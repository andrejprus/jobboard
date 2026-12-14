import { openJobPicker, applyJobPicker } from './job-picker.js';
import { expect, test } from '@playwright/test';
import { checkPublicLocales, horizontalOverflow } from './helpers';
import { matchesPage, pageAddress } from './page-address';

test('home search, vacancy list and footer align with the public navigation', async ({ page }) => {
    await page.goto('/');
    const form = page.locator('.home-hero form');
    await expect(form).toBeVisible();
    await expect(page.locator('.home-guides article')).toHaveCount(2);
    await expect(page.locator('.home-guides a')).toHaveAttribute('href', '/faq');
    for (const role of ['candidate', 'employer']) {
        await expect(page.locator('[aria-labelledby="home-' + role + '"] a')).toHaveAttribute('href', '/register/' + role);
    }
    for (const width of [390, 768, 1440, 1920]) {
        await page.setViewportSize({ width, height: 900 });
        const bounds = await page.evaluate(() => {
            const edges = (selector) => {
                const { left, right } = document.querySelector(selector).getBoundingClientRect();
                return [left, right];
            };
            const footer = document.querySelector('.site-footer > .ui-container');
            const footerBox = footer.getBoundingClientRect();
            const footerStyle = getComputedStyle(footer);
            return [
                edges('.public-navigation-bar'),
                edges('.home-hero form'),
                edges('[aria-labelledby="home-latest"]'),
                [footerBox.left + parseFloat(footerStyle.paddingLeft), footerBox.right - parseFloat(footerStyle.paddingRight)],
            ];
        });
        const [navigation, ...sections] = bounds;
        for (const [left, right] of sections) {
            expect(left).toBeCloseTo(navigation[0], 0);
            expect(right).toBeCloseTo(navigation[1], 0);
        }
    }
});

test('active locales render the home search at 320 pixels', { tag: '@public-locale-sweep' }, async ({ page }) => {
    await checkPublicLocales(page, '/', 'home.title', async (page, catalog) => {
        await expect(page.locator('#home-guides')).toHaveText(catalog['home.guides']);
        await expect(page.locator('.home-tip h3')).toHaveText([catalog['home.guides.resumeTitle'], catalog['home.guides.jobTitle']]);
        const search = page.getByRole('form', { name: catalog['home.search.form'] });
        await expect(search.getByLabel(catalog['home.search.keyword'])).toBeVisible();
        await expect(search.getByRole('button', { name: catalog['navigation.browseJobs'] })).toBeVisible();
    });
});

test('the public home searches by all selected filters and provides real shortcuts at narrow widths', async ({ page }) => {
    const outcome = await page.request.get('/api/v1/public/jobs?q=Platform%20Engineer%20E2E');
    expect(outcome.ok()).toBe(true);
    const { data: [job] } = await outcome.json();
    const totals = await page.request.get('/api/v1/public/home');
    expect(totals.ok()).toBe(true);
    const { data: home } = await totals.json();
    const company = home.companies.find(({ logo }) => logo);
    expect(company).toBeDefined();
    const companyLogoPath = new URL(company.logo, totals.url()).pathname;
    const companyLogoRequests = [];
    const isCompanyLogo = (url) => {
        const { pathname, searchParams } = new URL(url);
        return pathname === companyLogoPath && ['40', '80'].includes(searchParams.get('w'));
    };
    page.on('request', (request) => {
        if (isCompanyLogo(request.url())) companyLogoRequests.push(request.url());
    });

    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/');
    await expect(page.getByRole('heading', { name: 'Latest vacancies' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Companies hiring now' })).toBeVisible();
    await expect(page.getByText(`${home.total_jobs} open vacancies`, { exact: true }).first()).toBeVisible();
    await expect(page.getByText(`Hiring companies · ${home.total_hiring_companies}`, { exact: true })).toBeVisible();

    await expect(page.getByRole('link', { name: 'Open frequently asked questions' })).toHaveAttribute('href', '/faq');
    expect(await horizontalOverflow(page)).toBe(0);

    const companyCard = page.getByRole('region', { name: 'Companies hiring now' }).getByRole('link').filter({ hasText: company.name });
    await expect(companyCard.locator('.ui-avatar > img')).toHaveCount(0);
    expect(companyLogoRequests).toEqual([]);
    const logoResponse = page.waitForResponse((response) => isCompanyLogo(response.url()));
    await companyCard.scrollIntoViewIfNeeded();
    expect((await logoResponse).ok()).toBe(true);
    const logo = companyCard.locator('.ui-avatar > img');
    await expect.poll(() => logo.evaluate((image) => image.naturalWidth)).toBeGreaterThan(0);
    expect(companyLogoRequests).toHaveLength(1);

    const form = page.getByRole('form', { name: 'Vacancy search' });
    await form.getByLabel('Profession or skill').fill('Platform Engineer E2E');
    const location = form.getByRole('combobox', { name: 'Location' });
    await location.fill('Vilnius');
    await expect(form.getByRole('option', { name: /^Vilnius,/ })).toBeVisible();
    await form.getByRole('option', { name: /^Vilnius,/ }).click();
    await expect(form.getByLabel('Category', { exact: true })).toBeHidden();
    await form.getByRole('button', { name: 'Search filters' }).click();
    const dialog = await openJobPicker(page, form.locator('#category'));
    await dialog.getByRole('searchbox').fill(job.category);
    await dialog.getByRole('checkbox', { name: job.category, exact: true }).check();
    await applyJobPicker(dialog);
    await expect(form.locator('#category')).toContainText(job.category);
    await form.getByLabel('Job Type').selectOption(String(job.job_type_id));
    await form.getByLabel('Work format').selectOption('hybrid');
    await form.getByRole('button', { name: 'Browse jobs' }).click();
    await expect(page).toHaveURL(/\/jobs\/_\//);
    const parameters = pageAddress(page.url()).searchParams;
    expect(Object.fromEntries(parameters)).toMatchObject({
        q: 'Platform Engineer E2E', country_code: 'LT', category_id: String(job.category_id),
        employment_type: String(job.job_type_id), work_mode: 'hybrid',
    });
    expect(Number(parameters.get('city_id'))).toBeGreaterThan(0);
    await expect(page.getByRole('heading', { name: job.title, exact: true })).toBeVisible();

    await page.goto('/');
    await page.getByRole('link', { name: /^Vilnius, Lithuania/ }).click();
    await expect(page.getByRole('heading', { name: job.title, exact: true })).toBeVisible();
});

test('advanced search retains the current filters and opens the controls for the viewport', async ({ page }) => {
    const filterRequests = [];
    page.on('request', (request) => {
        const path = new URL(request.url()).pathname;
        if (/^\/api\/v1\/public\/references\/(categories|employment_types|work_formats)$/u.test(path)) filterRequests.push(path);
    });
    for (const width of [390, 1280]) {
        filterRequests.length = 0;
        await page.setViewportSize({ width, height: 900 });
        await page.goto('/');
        const form = page.getByRole('form', { name: 'Vacancy search' });
        const keyword = form.getByLabel('Profession or skill');
        await expect(keyword).toHaveAttribute('maxlength', '150');
        await keyword.fill('Platform Engineer E2E');
        const revealFilters = form.getByRole('button', { name: /^Search filters/ });
        const workMode = form.getByLabel('Work format');
        await expect(page.getByTestId('job-card').first()).toBeVisible();
        expect(filterRequests).toEqual([]);
        await expect(revealFilters).toHaveAttribute('aria-expanded', 'false');
        await expect(workMode).toHaveCount(0);
        await revealFilters.press('Enter');
        await expect(revealFilters).toHaveAttribute('aria-expanded', 'true');
        await workMode.selectOption('hybrid');
        expect(filterRequests).toContain('/api/v1/public/references/work_formats');
        expect(filterRequests).not.toContain('/api/v1/public/references/categories');
        await expect(revealFilters).toHaveAccessibleName('Search filters (1)');
        await revealFilters.click();
        await expect(workMode).toBeHidden();
        await form.getByRole('link', { name: 'Advanced search' }).click();
        await expect(page).toHaveURL(matchesPage(({ pathname, searchParams }) => pathname === '/jobs' && searchParams.get('advanced') === '1'));
        const parameters = pageAddress(page.url()).searchParams;
        expect(parameters.get('q')).toBe('Platform Engineer E2E');
        expect(parameters.get('work_mode')).toBe('hybrid');
        expect(new URL(page.url()).hash).toBe('');
        const filters = width < 640
            ? page.getByRole('dialog', { name: 'Search filters' })
            : page.locator('#job-search-filters');
        await expect(filters).toBeVisible();
        await expect(filters.getByLabel('Work format')).toHaveValue('hybrid');
        if (width >= 640) {
            await expect(filters).toBeFocused();
        } else {
            await page.keyboard.press('Escape');
            await expect(page.getByRole('button', { name: 'Search filters' })).toBeFocused();
        }
    }
});

test('editing a selected location clears the previous geographic filter', async ({ page }) => {
    await page.goto('/');
    const form = page.getByRole('form', { name: 'Vacancy search' });
    const location = form.getByRole('combobox', { name: 'Location' });
    await location.fill('Vilnius');
    await form.getByRole('option', { name: /^Vilnius,/ }).click();
    await location.fill('Berlin');
    await form.getByRole('button', { name: 'Browse jobs' }).click();
    await expect(page).toHaveURL(/\/jobs$/);
});

test('location suggestions work for countries and regions as well as cities', async ({ page }) => {
    for (const [query, label, region] of [
        ['Lithuania', 'Lithuania', false],
        ['Vilnius County', 'Vilnius County, Lithuania', true],
    ]) {
        await page.goto('/');
        const form = page.getByRole('form', { name: 'Vacancy search' });
        await form.getByRole('combobox', { name: 'Location' }).fill(query);
        await form.getByRole('option', { name: label, exact: true }).click();
        await form.getByRole('button', { name: 'Browse jobs' }).click();
        await expect(page).toHaveURL(/\/jobs\/_\//);
        const parameters = pageAddress(page.url()).searchParams;
        expect(parameters.get('country_code')).toBe('LT');
        expect(parameters.has('region_id')).toBe(region);
        expect(parameters.has('city_id')).toBe(false);
    }
});

test('a failed home overview leaves the search available and keeps the counters empty until a successful retry', async ({ page }) => {
    const overview = /\/api\/v1\/public\/home(?:\?|$)/;
    // Exercise the fallback for an older HTML response without the inline overview.
    await page.route('/', async route => {
        const response = await route.fetch();
        await route.fulfill({ response, body: (await response.text()).replace('id="initial-home"', 'id="old-home"') });
    });
    await page.route(overview, (route) => route.fulfill({ status: 503, json: { message: 'Overview temporarily unavailable.' } }));
    await page.goto('/');
    await expect(page.getByRole('form', { name: 'Vacancy search' })).toBeVisible();
    await expect(page.getByText('Overview temporarily unavailable.')).toBeVisible();
    await expect(page.getByText(/Hiring companies · \d/)).toHaveCount(0);
    await expect(page.getByRole('heading', { name: 'Frequently asked questions' })).toBeVisible();

    await page.unroute(overview);
    await page.getByRole('button', { name: 'Try again' }).click();
    await expect(page.getByText(/Hiring companies · \d/)).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Companies hiring now' })).toBeVisible();
});

test('opens the FAQ from the footer and from the public URL without a fragment', async ({ page }) => {
    await page.goto('/jobs');
    await page.getByRole('contentinfo').getByRole('link', { name: 'Frequently asked questions' }).click();
    await expect(page).toHaveURL('/faq');
    const title = process.env.JOBBOARD_E2E_VISUAL_ROUTES === '1' ? 'Questions about JobBoard' : 'Frequently asked questions';
    const heading = page.getByRole('heading', { name: title, level: 1, exact: true });
    await expect(heading).toBeFocused();
    await expect(heading).toBeInViewport();

    await page.reload();
    await expect(heading).toBeFocused();
    await expect(heading).toBeInViewport();
});
