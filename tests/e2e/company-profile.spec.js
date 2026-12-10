import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { signIn } from './helpers';
import { jsonFrom, responseFor } from './employer-helpers';

const officeImage = Buffer.from(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jR1sAAAAASUVORK5CYII=',
    'base64',
);

test('employer updates the public company profile and manages its office images @company-profile', async ({ page, browser, baseURL }) => {
    await signIn(page, 'employer', '/employer/company');
    await page.getByLabel('Short description', { exact: true }).fill('Engineering and recruitment in one team.');
    await page.getByLabel('Public email', { exact: true }).fill('careers@company.example');
    await page.getByLabel('Public address', { exact: true }).fill('14 Public Avenue');
    await page.getByLabel('Registered address', { exact: true }).fill('Private registration address');
    await page.getByRole('textbox', { name: 'Benefits', exact: true }).fill('Professional training budget.');
    const saved = responseFor(page, 'PATCH', '/api/v1/employer/company');
    await page.getByRole('button', { name: 'Save company profile', exact: true }).click();
    const { data: company } = await jsonFrom(await saved);
    await expect(page.getByText('Company profile saved.', { exact: true })).toBeVisible();

    const officeUpload = page.getByLabel('Office photo', { exact: true });
    await officeUpload.setInputFiles({ name: 'office.png', mimeType: 'image/png', buffer: officeImage });
    const uploaded = responseFor(page, 'POST', '/api/v1/employer/company/media');
    await page.locator('div').filter({ has: officeUpload }).filter({
        has: page.getByRole('button', { name: 'Upload a file', exact: true }),
    }).last().getByRole('button', { name: 'Upload a file', exact: true }).click();
    const { data: image } = await jsonFrom(await uploaded, 201);
    await expect(page.getByRole('img', { name: 'Office photo 1', exact: true })).toBeVisible();

    const visitor = await browser.newContext({ baseURL, viewport: { width: 390, height: 844 } });
    try {
        const profile = await visitor.newPage();
        await profile.goto(`/companies/${company.slug}`);
        const sections = profile.getByRole('navigation', { name: 'Company page sections' });
        await expect(sections.getByRole('link', { name: 'Overview', exact: true })).toBeVisible();
        await expect(sections.getByRole('link', { name: 'Open vacancies', exact: true })).toBeVisible();
        await expect(sections.getByRole('link', { name: 'About', exact: true })).toBeVisible();
        await expect(sections.getByRole('link', { name: 'Benefits', exact: true })).toBeVisible();
        await sections.getByRole('link', { name: 'Contact', exact: true }).press('Enter');
        await expect(profile.getByRole('heading', { name: 'Contact', exact: true })).toBeInViewport();
        await expect(profile.getByRole('link', { name: 'Email: careers@company.example', exact: true })).toHaveAttribute('href', 'mailto:careers@company.example');
        await expect(profile.getByText('Private registration address')).toHaveCount(0);
        await expect(profile.getByRole('img', { name: 'Office photos 1' })).toHaveAttribute('src', image.url);
        const accessibility = await new AxeBuilder({ page: profile }).include('main')
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
        expect(accessibility.violations).toEqual([]);

        const removed = responseFor(page, 'DELETE', `/api/v1/employer/company/media/${image.id}`);
        await page.getByRole('button', { name: 'Remove Office photo 1', exact: true }).click();
        expect((await removed).status()).toBe(204);
        await expect(page.getByRole('img', { name: 'Office photo 1', exact: true })).toHaveCount(0);
        expect((await profile.request.get(image.url)).status()).toBe(404);
    } finally {
        await visitor.close();
    }
});
