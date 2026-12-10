import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { chooseCountry, signIn } from './helpers';
import { jsonFrom, responseFor } from './employer-helpers';

const officeImage = Buffer.from(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jR1sAAAAASUVORK5CYII=',
    'base64',
);

test('employer updates the public company profile and manages its office images @company-profile', async ({ page, browser, baseURL }) => {
    await signIn(page, 'employer', '/employer/company');
    await page.getByLabel('Short description', { exact: true }).fill('Engineering and recruitment in one team.');
    await page.getByLabel('Company size', { exact: true }).selectOption({ label: '50–249 employees' });
    await chooseCountry(page, 'Country', 'Lithuania');
    await chooseCountry(page, 'Region', 'Vilnius County');
    await chooseCountry(page, 'City', 'Vilnius');
    await page.getByLabel('Public email', { exact: true }).fill('careers@company.example');
    await page.getByLabel('Public address', { exact: true }).fill('14 Public Avenue');
    await page.getByLabel('Registered address', { exact: true }).fill('Private registration address');
    await page.getByRole('textbox', { name: 'Benefits', exact: true }).fill('Professional training budget.');
    const saved = responseFor(page, 'PATCH', '/api/v1/employer/company');
    await page.getByRole('button', { name: 'Save company profile', exact: true }).click();
    const { data: company } = await jsonFrom(await saved);
    expect(company.profile.company_size).toBe('50-249');
    await expect(page.getByText('Company profile saved.', { exact: true })).toBeVisible();

    const officeUpload = page.getByLabel('Office photo', { exact: true });
    await officeUpload.setInputFiles({ name: 'office.png', mimeType: 'image/png', buffer: officeImage });
    const uploaded = responseFor(page, 'POST', '/api/v1/employer/company/media');
    await page.locator('div').filter({ has: officeUpload }).filter({
        has: page.getByRole('button', { name: 'Upload a file', exact: true }),
    }).last().getByRole('button', { name: 'Upload a file', exact: true }).click();
    const { data: image } = await jsonFrom(await uploaded, 201);
    await expect(page.getByRole('img', { name: 'Office photo 1', exact: true })).toBeVisible();

    const visitor = await browser.newContext({ baseURL, viewport: { width: 320, height: 844 } });
    try {
        const profile = await visitor.newPage();
        await profile.goto(`/companies/${company.slug}`);
        const sections = profile.getByRole('tablist', { name: 'Company page sections' });
        await expect(sections.getByRole('tab')).toHaveCount(4);
        const overview = sections.getByRole('tab', { name: 'Overview', exact: true });
        const about = sections.getByRole('tab', { name: 'About', exact: true });
        const contact = sections.getByRole('tab', { name: 'Contact', exact: true });
        await expect(overview).toHaveAttribute('aria-selected', 'true');
        await expect(profile.getByText('Vilnius, Vilnius County, Lithuania')).toBeVisible();
        await expect(profile.getByText('50–249 employees', { exact: true })).toBeVisible();
        await overview.focus();
        await overview.press('End');
        await expect(contact).toBeFocused();
        await expect(contact).toHaveAttribute('aria-selected', 'true');
        await expect(profile.getByRole('tabpanel', { name: 'Contact' })).toBeVisible();
        await expect(profile.getByRole('link', { name: 'Email: careers@company.example', exact: true })).toHaveAttribute('href', 'mailto:careers@company.example');
        await expect(profile.getByText('Private registration address')).toHaveCount(0);
        await contact.press('ArrowLeft');
        await expect(about).toHaveAttribute('aria-selected', 'true');
        await expect(profile.getByText('Professional training budget.')).toBeVisible();
        await expect(profile.getByRole('img', { name: 'Office photos 1' })).toHaveAttribute('src', image.url);
        expect(await profile.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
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
