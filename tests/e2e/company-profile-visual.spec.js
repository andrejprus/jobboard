import { readFile } from 'node:fs/promises';
import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { horizontalOverflow } from './helpers';

const profilePath = '/companies/tech-corp?lang=en';

test('company profile prioritizes real openings and works by keyboard at narrow and wide widths', async ({ page, request }, testInfo) => {
    const response = await request.get('/api/v1/public/companies/tech-corp');
    expect(response.ok()).toBe(true);
    const { data: company } = await response.json();
    expect(company.jobs_count).toBeGreaterThan(2);
    expect(company.profile.cover_url).toBeTruthy();

    await page.setViewportSize({ width: 320, height: 800 });
    await page.goto(profilePath);
    const brand = page.getByTestId('company-brand-header');
    const heading = brand.getByRole('heading', { level: 1 });
    const openings = brand.getByRole('button', { name: 'Open vacancies', exact: true });
    await expect(heading).toHaveText(company.name);
    await expect(brand.getByText('Verified company')).toBeVisible();
    await expect(brand.locator('dd').last()).toHaveText(String(company.jobs_count));
    await expect(brand.getByRole('link', { name: 'Company website' })).toHaveAttribute('href', company.website);
    await expect(openings).toBeInViewport();
    const cover = brand.locator('div > img').last();
    await expect.poll(() => cover.evaluate((image) => image.naturalWidth)).toBeGreaterThan(0);
    expect(await cover.getAttribute('src')).toContain(new URL(company.profile.cover_url, response.url()).pathname);
    expect(await openingBeforeCover(openings, cover)).toBe(true);
    const coverVariants = (await cover.getAttribute('srcset')).split(',').map((variant) => variant.trim().split(' ')[0]);
    for (const variant of coverVariants) {
        const image = await request.get(variant);
        expect(image.ok(), `Company cover variant ${variant}`).toBe(true);
        expect(image.headers()['content-type']).toMatch(/^image\//u);
    }

    const overview = page.getByRole('tabpanel', { name: 'Overview' });
    const previews = overview.getByTestId('job-card');
    await expect(previews).toHaveCount(2);
    await expect(previews.first()).toHaveAttribute('data-variant', 'compact');
    await expect(previews.first().getByRole('link', { name: company.jobs[0].title, exact: true })).toBeVisible();
    await expect(page.getByTestId('media-gallery')).toHaveCount(0);
    for (const width of [320, 390, 768, 1024, 1440, 1920, 2560, 3440]) {
        await page.setViewportSize({ width, height: width < 400 ? 800 : 900 });
        expect(await horizontalOverflow(page), `Company profile width ${width}`).toBe(0);
        if ([320, 1440].includes(width)) {
            await page.evaluate(() => document.fonts.ready);
            await page.screenshot({ path: testInfo.outputPath(`company-${width}.png`), animations: 'disabled' });
        }
    }

    await page.setViewportSize({ width: 320, height: 800 });
    const accessibility = await new AxeBuilder({ page }).include('main')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(accessibility.violations).toEqual([]);

    await openings.press('Enter');
    await expect(page).toHaveURL(/\btab=jobs$/u);
    const panel = page.getByRole('region', { name: 'Open vacancies' });
    await expect(panel).toBeFocused();
    await expect(panel.getByTestId('job-card')).toHaveCount(company.jobs.length);
    await panel.getByRole('link', { name: company.jobs[0].title, exact: true }).click();
    await expect(page).toHaveURL(new RegExp(`/jobs/${company.jobs[0].slug}`, 'u'));
    await page.goBack();
    await expect(panel).toBeVisible();

    const jobsTab = page.getByRole('tab', { name: 'Open vacancies' });
    await jobsTab.press('ArrowRight');
    await expect(page.getByRole('tab', { name: 'About', exact: true })).toBeFocused();
    await expect(page.getByTestId('media-gallery')).toBeVisible();
});

async function openingBeforeCover(openings, cover) {
    const [action, image] = await Promise.all([openings.boundingBox(), cover.boundingBox()]);
    return action && image && action.y + action.height <= image.y;
}

test('company profile has meaningful Laravel HTML and demonstration stays out of indexing', async ({ browser, baseURL }) => {
    const visitor = await browser.newContext({ baseURL, javaScriptEnabled: false });
    try {
        const page = await visitor.newPage();
        expect((await page.goto(profilePath)).ok()).toBe(true);
        const html = page.locator('#public-page-content');
        await expect(html.getByRole('heading', { level: 1 })).toHaveText('Tech Corp');
        const vacancy = html.locator('a[href^="/jobs/tech-corp-demo-position-"]').first();
        await expect(vacancy).toBeVisible();
        await expect(page.locator('meta[name="robots"]')).toHaveAttribute('content', /noindex/u);
        const title = await vacancy.innerText();
        await vacancy.click();
        await expect(html.getByRole('heading', { name: title, exact: true })).toBeVisible();
    } finally {
        await visitor.close();
    }
});

test('active locales fit the company identity and openings action at 320 pixels', { tag: '@public-locale-sweep' }, async ({ page }) => {
    const response = await page.request.get('/api/v1/public/languages');
    expect(response.ok()).toBe(true);
    const { data: languages } = await response.json();
    expect(languages.length).toBeGreaterThanOrEqual(12);
    await page.setViewportSize({ width: 320, height: 800 });
    for (const { code } of languages) {
        const catalog = JSON.parse(await readFile(new URL(`../../resources/js/localization/locales/${code}.json`, import.meta.url), 'utf8'));
        const document = await page.goto(`/companies/tech-corp?lang=${code}`);
        expect(document.ok()).toBe(true);
        expect(document.headers()['content-language']).toBe(code);
        const profile = page.getByTestId('company-brand-header');
        await expect(profile.getByRole('heading', { name: 'Tech Corp', level: 1, exact: true })).toBeVisible();
        await expect(profile.getByRole('button', { name: catalog['company.public.jobs'], exact: true })).toBeInViewport();
        expect(await horizontalOverflow(page), `Company profile locale ${code}`).toBe(0);
    }
});
