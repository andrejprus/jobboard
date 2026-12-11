import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { checkPublicLocales, horizontalOverflow, selectInterfaceLanguage, signIn } from './helpers';

const widths = [320, 360, 375, 390, 414, 480, 640, 768, 1024, 1280, 1440, 1920, 2560];
const wcag = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];
const escoNotice = 'This service uses the ESCO classification of the European Commission.';
const escoNoticeLink = 'a[href="https://esco.ec.europa.eu/"]';

test('robots publishes an XML sitemap for the public site', async ({ request }) => {
    const robots = await request.get('/robots.txt');
    expect(robots.ok()).toBe(true);
    expect(robots.headers()['content-type']).toContain('text/plain');
    const indexUrl = new URL('/sitemap.xml', robots.url());
    expect(await robots.text()).toContain(`Sitemap: ${indexUrl.href}`);

    const index = await request.get(indexUrl.href);
    expect(index.ok()).toBe(true);
    expect(index.headers()['content-type']).toContain('application/xml');
    const pagesUrl = new URL('/sitemaps/pages.xml', indexUrl);
    const categoriesUrl = new URL('/sitemaps/categories.xml', indexUrl);
    const sitemap = await index.text();
    expect(sitemap).toContain(pagesUrl.href);
    expect(sitemap).toContain(categoriesUrl.href);

    const categories = await request.get(categoriesUrl.href);
    const catalogUrl = new URL('/job-categories?lang=en', indexUrl);
    expect(categories.ok()).toBe(true);
    expect(await categories.text()).toContain(catalogUrl.href);
    const catalog = await request.get(catalogUrl.href);
    expect(catalog.ok()).toBe(true);
    const markup = await catalog.text();
    expect(markup).toContain(`<link rel="canonical" href="${catalogUrl.href}" />`);
    expect(markup).not.toContain(escoNotice);
});

test('visitors explore the profession tree and search within the selected branch', async ({ page }) => {
    await page.goto('/');
    const currentJob = await page.request.get('/api/v1/public/jobs?q=Platform+Engineer+E2E');
    const { data: [job] } = await currentJob.json();
    await page.getByRole('main').getByRole('link', { name: 'Job categories', exact: true }).click();
    await expect(page.getByRole('heading', { level: 1, name: 'Job categories' })).toBeVisible();

    const category = page.getByRole('main').locator(`a[href="/job-categories/categories/${job.category_id}"]`);
    await category.focus();
    await page.keyboard.press('Enter');
    await page.getByRole('link', { name: /^Platform infrastructure/ }).click();
    await page.getByRole('link', { name: /^Platform Engineer Vacancies/ }).click();
    await expect(page.getByRole('heading', { level: 1, name: 'Platform Engineer' })).toBeVisible();
    await expect(page.getByRole('heading', { level: 3, name: 'Platform Engineer E2E' })).toBeVisible();
    await expect(page.getByRole('main').getByText(escoNotice, { exact: true })).toHaveCount(0);
    await expect(page.getByRole('main').locator(escoNoticeLink)).toHaveCount(0);

    const breadcrumbs = page.getByRole('navigation', { name: 'Vacancy navigation' });
    await expect(breadcrumbs.getByRole('link', { name: 'Platform infrastructure' })).toBeVisible();
    await expect(breadcrumbs.locator('[aria-current=page]')).toHaveText('Platform Engineer');

    for (const width of widths) {
        await page.setViewportSize({ width, height: 900 });
        expect(await horizontalOverflow(page)).toBe(0);
    }
    await page.setViewportSize({ width: 320, height: 800 });
    expect((await new AxeBuilder({ page }).include('main').withTags(wcag).analyze()).violations).toEqual([]);

    await page.getByRole('main').getByRole('link', { name: 'Browse jobs', exact: true }).click();
    await expect(page).toHaveURL(/\/jobs\?/);
    const url = new URL(page.url());
    expect(url.searchParams.get('category_id')).toBe(String(job.category_id));
    expect(url.searchParams.has('subcategory_id')).toBe(true);
    expect(url.searchParams.has('profession_id')).toBe(true);
    await expect(page.getByRole('heading', { name: 'Platform Engineer E2E' })).toBeVisible();
});

test('geography only opens related branches and explicit locale links work on reload', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/');
    await page.getByRole('main').getByRole('link', { name: 'Jobs by location', exact: true }).click();
    await page.getByRole('link', { name: /^Lithuania Vacancies/ }).click();
    await expect(page.getByRole('heading', { level: 1, name: 'Lithuania' })).toBeVisible();
    await page.getByRole('link', { name: /^Vilnius County Vacancies/ }).click();
    await page.getByRole('link', { name: /^Vilnius Vacancies/ }).click();
    await expect(page.getByRole('heading', { level: 1, name: 'Vilnius' })).toBeVisible();
    const gallery = page.getByTestId('media-gallery');
    const photo = gallery.getByRole('button', { name: 'Panorama of Vilnius from Gediminas Castle Tower' });
    await expect(photo).toBeVisible();
    await expect.poll(() => photo.locator('img').evaluate((image) => image.complete && image.naturalWidth > 0)).toBe(true);
    await expect(gallery.getByRole('link', { name: 'CC BY 2.0' })).toHaveAttribute('href', 'https://creativecommons.org/licenses/by/2.0/');
    await expect(page.getByRole('heading', { name: 'Companies hiring now' })).toBeVisible();
    const company = page.getByRole('region', { name: 'Companies hiring now' }).getByRole('link').first();
    await expect(company).toHaveAttribute('href', /^\/companies\/[^/?]+$/);
    expect((await page.request.get(await company.getAttribute('href'))).ok()).toBe(true);

    const city = new URL(page.url());
    city.searchParams.set('lang', 'lt');
    await page.goto(city.href);
    await expect(page.locator('html')).toHaveAttribute('lang', 'lt');
    await expect(gallery.getByRole('button', { name: 'Vilniaus panorama nuo Gedimino pilies bokšto' })).toBeVisible();
    await expect(page.locator('link[rel="canonical"]')).toHaveAttribute('href', city.href);
    await expect(page.locator('link[rel="alternate"][hreflang="en"]')).toHaveCount(1);

    await selectInterfaceLanguage(page.getByTestId('interface-language'), 'en');
    await expect(page).toHaveURL(/\?lang=en$/);
    await expect(page.locator('html')).toHaveAttribute('lang', 'en');
    await page.reload();
    await expect(page.locator('html')).toHaveAttribute('lang', 'en');
    await page.getByRole('main').getByRole('link', { name: 'Browse jobs', exact: true }).click();
    await expect(page).toHaveURL(/country_code=LT.*region_id=\d+.*city_id=\d+/);
    await expect(page.getByRole('heading', { name: 'Platform Engineer E2E' })).toBeVisible();
});

test('signed-in candidates can browse locations from both versions of the site header', async ({ page }) => {
    await signIn(page, 'seeker', '/candidate/preferences');
    await page.setViewportSize({ width: 1440, height: 900 });
    const header = page.getByTestId('site-header');
    await header.getByRole('link', { name: 'Jobs by location', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Countries', exact: true })).toBeVisible();
    await expect(page.getByRole('main').getByRole('link', { name: /^Lithuania Vacancies/ })).toBeVisible();
    await page.setViewportSize({ width: 320, height: 844 });
    await header.getByRole('button', { name: 'Open main menu' }).click();
    await page.getByRole('navigation', { name: 'Mobile' }).getByRole('link', { name: 'Jobs by location', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Jobs by location', exact: true })).toBeVisible();
    const location = page.getByRole('combobox', { name: 'Location', exact: true });
    await location.fill('Vilnius');
    await page.getByRole('option', { name: /^Vilnius,/ }).click();
    await page.getByRole('button', { name: 'Open', exact: true }).click();
    await expect(page).toHaveURL(/\/job-locations\/cities\/\d+$/u);
    await expect(page.getByRole('heading', { name: 'Vilnius', level: 1 })).toBeVisible();
    expect(await horizontalOverflow(page)).toBe(0);
});

test('a failed directory request can be retried and an absent record returns 404', async ({ page }) => {
    await page.route('**/api/v1/public/job-discovery/countries?*', (route) => route.abort(), { times: 1 });
    await page.goto('/job-locations');
    await expect(page.getByRole('main').getByRole('alert')).toBeVisible();
    await page.getByRole('button', { name: 'Try again' }).click();
    await expect(page.getByRole('link', { name: /^Lithuania Vacancies/ })).toBeVisible();
    const response = await page.goto('/job-locations/cities/999999999');
    expect(response.status()).toBe(404);
    await expect(page.getByRole('heading', { level: 1, name: 'Page not found' })).toBeVisible();
    await expect(page.locator('meta[name=robots]')).toHaveAttribute('content', 'noindex, follow');
});

test('active locales render the public catalog in their own language on a narrow screen', { tag: '@public-locale-sweep' }, async ({ page }) => {
    await checkPublicLocales(page, '/job-categories', 'jobs.discovery.categories', async (page) => {
        const catalog = page.locator('main#main');
        const branches = catalog.locator('a.ui-surface[href^="/job-categories/categories/"]');
        await expect(branches.first()).toBeVisible();
        const offsets = await branches.evaluateAll((links) => links.map((link) => {
            const title = link.querySelector('.font-semibold');
            const row = title.parentElement.parentElement;
            const top = title.getBoundingClientRect().top;
            return [row.firstElementChild, row.lastElementChild].map((icon) => Math.abs(icon.getBoundingClientRect().top - top));
        }));
        for (const [leading, trailing] of offsets) {
            expect(leading).toBeLessThanOrEqual(1);
            expect(trailing).toBeLessThanOrEqual(1);
        }
        await expect(catalog.locator(escoNoticeLink)).toHaveCount(0);
    }, { localeInUrl: true });
});
