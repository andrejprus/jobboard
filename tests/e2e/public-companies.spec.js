import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { checkPublicLocales, chooseCountry, sessionHeaders, signIn, horizontalOverflow } from './helpers';
import { anonymousJob, jsonFrom, publishFixtureVacancy } from './employer-helpers';
import { matchesPage, pageAddress } from './page-address';

test('active locales render the company directory at 320 pixels', { tag: '@public-locale-sweep' }, async ({ page }) => {
    await checkPublicLocales(page, '/companies?q=Tech+Corp', 'navigation.public.companies', async (page, catalog) => {
        const filters = page.getByRole('form', { name: catalog['common.ui.apply-filters'] });
        await expect(filters.getByRole('searchbox', { name: catalog['common.fields.search'], exact: true })).toHaveValue('Tech Corp');
        await expect(page.getByRole('heading', { name: 'Tech Corp', exact: true })).toBeVisible();
    });
});

test('company directory filters real companies, keeps the URL state and links to their vacancies', async ({ browser, page, request, baseURL }) => {
    await signIn(page, 'employer', '/employer');
    const { data: industries } = await jsonFrom(await request.get('/api/v1/public/references/industries'));
    const industry = industries.find(({ code }) => code === 'technology');
    const csrf = (await page.context().cookies()).find(({ name }) => name === 'XSRF-TOKEN');
    await jsonFrom(await page.request.patch('/api/v1/employer/company', {
        headers: { ...sessionHeaders(page), 'X-XSRF-TOKEN': decodeURIComponent(csrf.value) },
        data: {
            country_code: 'LT', industry_id: industry.id, size: '51–200', employee_count: null, short_description: 'Build accessible hiring tools.',
        },
    }));

    const visitor = await browser.newContext({ baseURL, viewport: { width: 320, height: 800 } });
    try {
        const directory = await visitor.newPage();
        await directory.goto('/companies');
        const filters = directory.getByRole('form', { name: 'Apply filters' });
        const search = filters.getByRole('searchbox', { name: 'Search', exact: true });
        await search.fill('Tech Corp');
        await chooseCountry(directory, 'Country', 'Lithuania');
        await filters.getByLabel('Industry', { exact: true }).selectOption({ label: 'Information technology' });
        await filters.getByLabel('Company size', { exact: true }).fill('51–200');
        await filters.getByRole('checkbox', { name: 'Verified companies' }).check();
        await filters.getByRole('checkbox', { name: 'Companies with open vacancies' }).check();
        await filters.getByRole('button', { name: 'Apply filters' }).click();
        await expect(directory).toHaveURL(matchesPage(({ searchParams }) => searchParams.get('country_code') === 'LT'));
        const url = pageAddress(directory.url());
        expect(Object.fromEntries(url.searchParams)).toMatchObject({
            q: 'Tech Corp', country_code: 'LT', industry_id: String(industry.id), size: '51–200', verified: '1', has_jobs: '1',
        });

        const card = directory.getByTestId('company-directory-card');
        await expect(card).toHaveCount(1);
        await expect(card.getByRole('heading', { name: 'Tech Corp' })).toBeVisible();
        await expect(card.getByText('Build accessible hiring tools.')).toBeVisible();
        await expect(card.getByText('Information technology', { exact: true })).toBeVisible();
        await expect(card.getByText('Verified company')).toBeVisible();
        await expect(card.getByText(/Lithuania/u)).toBeVisible();
        for (const width of [320, 360, 375, 390, 414, 480, 640, 768, 1024, 1280, 1440, 1920, 2560]) {
            await directory.setViewportSize({ width, height: 900 });
            expect(await horizontalOverflow(directory), `Directory width ${width}`).toBe(0);
        }
        await directory.setViewportSize({ width: 320, height: 800 });
        const accessibility = await new AxeBuilder({ page: directory }).include('main')
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
        expect(accessibility.violations).toEqual([]);

        await directory.reload();
        await expect(search).toHaveValue('Tech Corp');
        await expect(filters.getByRole('checkbox', { name: 'Companies with open vacancies' })).toBeChecked();
        await expect(card).toHaveCount(1);
        await card.getByRole('link', { name: /Company profile/ }).click();
        await expect(directory).toHaveURL(/\/companies\/tech-corp$/);
        await directory.goBack();
        await card.getByRole('link', { name: /Open vacancies/ }).click();
        await expect(directory).toHaveURL(/\/jobs\/_\/company_id\/\d+/);
        await expect(directory.getByRole('heading', { name: 'Platform Engineer E2E' })).toBeVisible();

        await directory.goBack();
        await search.fill('Unmatched Browser Directory Search');
        await search.press('Enter');
        await expect(directory.getByText('No companies match these filters.')).toBeVisible();
        await filters.getByRole('button', { name: 'Clear all' }).click();
        await expect(directory).toHaveURL(/\/companies$/);
        await expect(directory.getByTestId('company-directory-card').first()).toBeVisible();
    } finally {
        await visitor.close();
    }
});

test('company vacancies use bounded pages and keep the selected page on reload', async ({ page, browser, request, baseURL }) => {
    await signIn(page, 'employer', '/employer');
    for (let number = 1; number <= 11; number++) {
        await publishFixtureVacancy(page, `Company Listing Page Fixture ${number}`);
    }

    const job = await anonymousJob(request, 'Company Listing Page Fixture 11');
    const visitor = await browser.newContext({ baseURL, viewport: { width: 390, height: 844 } });
    try {
        const profile = await visitor.newPage();
        await profile.goto(`/companies/${job.company.slug}`);
        await profile.getByRole('tab', { name: 'Open vacancies' }).click();
        const vacancies = profile.getByRole('tabpanel', { name: 'Open vacancies' });
        await expect(vacancies.getByRole('heading', { level: 3 })).toHaveCount(10);
        await expect(vacancies.getByRole('heading', { name: 'Company Listing Page Fixture 11' })).toBeVisible();
        const pagination = vacancies.getByRole('navigation', { name: 'Company vacancy pages' });
        await pagination.getByRole('button', { name: 'Next', exact: true }).click();
        await expect(profile).toHaveURL(/\/_\/page\/2$/);
        await expect(vacancies.getByRole('heading', { name: 'Company Listing Page Fixture 1', exact: true })).toBeVisible();
        await expect(vacancies.getByRole('heading', { name: 'Company Listing Page Fixture 11' })).toHaveCount(0);

        await profile.reload();
        await expect(pagination.getByRole('button', { name: 'Page 2', exact: true })).toHaveAttribute('aria-current', 'page');
        await pagination.getByRole('button', { name: 'Previous', exact: true }).click();
        await expect(vacancies.getByRole('heading', { name: 'Company Listing Page Fixture 11' })).toBeVisible();
    } finally {
        await visitor.close();
    }
});

test('company profile hides tabs without public content', async ({ page, request }) => {
    await signIn(page, 'team-employer', '/employer');
    const csrf = (await page.context().cookies()).find(({ name }) => name === 'XSRF-TOKEN');
    await jsonFrom(await page.request.patch('/api/v1/employer/company', {
        headers: { ...sessionHeaders(page), 'X-XSRF-TOKEN': decodeURIComponent(csrf.value) },
        data: { description: null, website: null },
    }));
    const { data: companies } = await jsonFrom(await request.get('/api/v1/public/companies?q=Independent'));
    const company = companies.find(({ name }) => name === 'Independent Recruiting Browser Company');
    await page.goto(`/companies/${company.slug}`);

    const tabs = page.getByRole('tablist', { name: 'Company page sections' });
    await expect(tabs.getByRole('tab')).toHaveText(['Overview']);
    await expect(page.getByRole('tabpanel', { name: 'Overview' })).toBeVisible();
});
