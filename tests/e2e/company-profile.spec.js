import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { chooseCountry, expectPageReadyForContrast, fixturePng, flagAssetPattern, signIn, horizontalOverflow } from './helpers';
import { jsonFrom, responseFor } from './employer-helpers';
import { pageAddress } from './page-address';

test('employer updates the public company profile and manages its office images @company-profile', async ({ page, browser, baseURL }) => {
    await signIn(page, 'employer', '/employer/company');
    await page.locator('#company-public-profile').getByLabel('Short description', { exact: true }).fill('Engineering and recruitment in one team.');
    await page.locator('#company-employee_count').fill('');
    await page.getByLabel('Company size', { exact: true }).selectOption({ label: '50–249 employees' });
    const registeredLocation = page.locator('#company-location');
    await chooseCountry(registeredLocation, 'Country', 'Lithuania');
    await chooseCountry(registeredLocation, 'Region', 'Vilnius County');
    await chooseCountry(registeredLocation, 'City', 'Vilnius');
    await page.getByLabel('Public email', { exact: true }).fill('careers@company.example');
    await page.getByLabel('Public address', { exact: true }).fill('14 Public Avenue');
    const visit = {
        office_hours: 'Monday to Friday, 09:00 to 17:00',
        arrival_instructions: 'Take the courtyard entrance opposite the bus stop.',
        accessibility_info: 'A lift connects the entrance to reception.',
        products_services: 'Workforce scheduling and training software.',
        careers_url: 'https://careers.company.example/openings',
        office_latitude: '54.687157',
        office_longitude: '25.279652',
    };
    for (const [field, value] of Object.entries(visit)) {
        await page.locator('#company-' + field).fill(value);
    }
    await page.getByLabel('Registered address', { exact: true }).fill('Private registration address');
    await page.locator('#company-public-profile').getByRole('textbox', { name: 'Benefits', exact: true }).fill('Professional training budget.');
    const languageField = page.locator('#company-languages').locator('xpath=ancestor::div[contains(concat(" ", normalize-space(@class), " "), " form-field ")][1]');
    const removeLithuanian = languageField.getByRole('button', { name: 'Remove Lithuanian', exact: true });
    if (await removeLithuanian.isVisible()) await removeLithuanian.click();
    await page.getByRole('combobox', { name: 'Working languages' }).fill('Lithuanian');
    const lithuanian = page.getByRole('option', { name: 'Lithuanian', exact: true });
    await expect(lithuanian.locator('img')).toHaveAttribute('src', flagAssetPattern('lt'));
    await lithuanian.click();
    const saved = responseFor(page, 'PATCH', '/api/v1/employer/company');
    await page.getByRole('button', { name: 'Save company profile', exact: true }).click();
    const { data: company } = await jsonFrom(await saved);
    expect(company.profile.company_size).toBe('50-249');
    expect(company.profile.company_languages).toContain('lt');
    await expect(page.getByText('Company profile saved.', { exact: true })).toBeVisible();

    const officeUpload = page.getByLabel('Office photo', { exact: true });
    await officeUpload.setInputFiles({ name: 'office.png', mimeType: 'image/png', buffer: fixturePng });
    const uploaded = responseFor(page, 'POST', '/api/v1/employer/company/media');
    await page.getByRole('dialog', { name: 'Edit selected image' }).getByRole('button', { name: 'Use edited image' }).click();
    const { data: image } = await jsonFrom(await uploaded, 201);
    const uploadedPhoto = page.locator(`img[src="${image.url}"]`);
    const uploadedItem = page.getByRole('listitem').filter({ has: uploadedPhoto });
    await uploadedItem.scrollIntoViewIfNeeded();
    await expect(uploadedPhoto).toBeVisible();

    const visitor = await browser.newContext({ baseURL, viewport: { width: 320, height: 844 } });
    try {
        const profile = await visitor.newPage();
        await profile.goto(`/companies/${company.slug}`);
        const sections = profile.getByRole('tablist', { name: 'Company page sections' });
        for (const name of ['Overview', 'Open vacancies', 'About', 'Contact']) {
            await expect(sections.getByRole('tab', { name, exact: true })).toBeVisible();
        }
        const overview = sections.getByRole('tab', { name: 'Overview', exact: true });
        const about = sections.getByRole('tab', { name: 'About', exact: true });
        const contact = sections.getByRole('tab', { name: 'Contact', exact: true });
        await expect(overview).toHaveAttribute('aria-selected', 'true');
        await expect(profile.getByTestId('company-brand-header').getByText(/Lithuania/u)).toBeVisible();
        await expect(profile.getByTestId('company-brand-header').locator('img.ui-country-flag')).toHaveAttribute('src', flagAssetPattern('lt'));
        await expect(profile.getByRole('tabpanel', { name: 'Overview' }).locator('dl dd img.ui-country-flag[src$="/lt.svg"]')).toHaveAttribute('src', flagAssetPattern('lt'));
        await expect(profile.getByText('50–249 employees', { exact: true })).toBeVisible();
        await overview.focus();
        await overview.press('End');
        await expect(contact).toBeFocused();
        await expect(contact).toHaveAttribute('aria-selected', 'true');
        await expect(profile.getByRole('tabpanel', { name: 'Contact' })).toBeVisible();
        await expect(profile.getByRole('link', { name: 'Email: careers@company.example', exact: true })).toHaveAttribute('href', 'mailto:careers@company.example');
        const contacts = profile.getByRole('tabpanel', { name: 'Contact' });
        await expect(contacts.locator('address')).toContainText('14 Public Avenue');
        for (const field of ['office_hours', 'arrival_instructions', 'accessibility_info', 'products_services']) {
            await expect(contacts.getByText(visit[field], { exact: true })).toBeVisible();
        }
        await expect(contacts.locator('a[href="' + visit.careers_url + '"]')).toBeVisible();
        const officeMap = contacts.getByTestId('company-office-map');
        await expect(officeMap).toBeVisible();
        const mapAsset = await officeMap.locator('svg image').getAttribute('href');
        expect(mapAsset).toMatch(/^\/maps\/[^/]+\.webp$/u);
        const mapResponse = await profile.request.get(mapAsset);
        expect(mapResponse.ok()).toBe(true);
        expect(mapResponse.headers()['content-type']).toContain('image/webp');
        expect(await horizontalOverflow(profile)).toBe(0);
        await profile.setViewportSize({ width: 1440, height: 900 });
        await expect(officeMap).toBeVisible();
        expect(await horizontalOverflow(profile)).toBe(0);
        await profile.setViewportSize({ width: 320, height: 844 });
        await expect(profile.getByText('Private registration address')).toHaveCount(0);
        await about.click();
        await expect(about).toHaveAttribute('aria-selected', 'true');
        await expect(profile.getByText('Professional training budget.')).toBeVisible();
        const gallery = profile.getByTestId('media-gallery');
        const photoSelector = `img[src="${image.url}?w=480"]`;
        const officePhoto = gallery.locator(photoSelector);
        await expect(officePhoto).toBeAttached();
        await officePhoto.scrollIntoViewIfNeeded();
        await expect.poll(() => officePhoto.evaluate((image) => image.complete && image.naturalWidth > 0)).toBe(true);
        const photoButton = gallery.getByRole('button').filter({ has: profile.locator(photoSelector) });
        await photoButton.press('Enter');
        const fullPhoto = profile.getByRole('dialog', { name: 'Office photos' });
        await expect(fullPhoto.getByRole('img')).toHaveAttribute('src', image.url);
        await profile.keyboard.press('Escape');
        await expect(photoButton).toBeFocused();
        expect(await horizontalOverflow(profile)).toBe(0);
        await expectPageReadyForContrast(profile);
        const accessibility = await new AxeBuilder({ page: profile }).include('main')
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
        expect(accessibility.violations).toEqual([]);

        const removed = responseFor(page, 'DELETE', `/api/v1/employer/company/media/${image.id}`);
        await uploadedItem.getByRole('button', { name: /^Remove Office photo/ }).click();
        await page.getByRole('alertdialog', { name: 'Delete' }).getByRole('button', { name: 'Delete', exact: true }).click();
        expect((await removed).status()).toBe(204);
        await expect(uploadedPhoto).toHaveCount(0);
        expect((await profile.request.get(image.url)).status()).toBe(404);
    } finally {
        await visitor.close();
    }
});

test('employer creates and reopens another company separately', async ({ page }) => {
    await signIn(page, 'employer', '/employer/company');
    const name = page.locator('#company-name');
    await expect(name).not.toHaveValue('');
    const original = await name.inputValue();
    const create = page.getByTestId('create-company');
    const first = pageAddress(await create.getAttribute('href'), page.url()).searchParams.get('company_id');
    await create.click();
    await expect(name).toHaveValue('');
    const label = 'Second office ' + Date.now();
    await name.fill(label);
    const saved = page.waitForResponse(r => r.url().endsWith('/api/companies') && r.request().method() === 'POST');
    await page.getByRole('button', { name: 'Create company', exact: true }).click();
    const response = await saved;
    expect(response.status()).toBe(201);
    const id = (await response.json()).id;
    expect(String(id)).not.toBe(first);
    await expect(page).toHaveURL(new RegExp('/company_id/' + id + '$'));
    await page.reload();
    await expect(name).toHaveValue(label);
    await page.goto('/employer/company?company_id=' + first);
    await expect(name).toHaveValue(original);
});
