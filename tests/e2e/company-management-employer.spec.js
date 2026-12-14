import { expect, test } from '@playwright/test';
import { horizontalOverflow, pdfDocument, signIn } from './helpers';
import { jsonFrom, responseFor } from './employer-helpers';

test('employer saves and reloads company branding, location, translation and privacy', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, 'employer', '/employer/company');
    await expect(page.getByRole('navigation', { name: 'Company management', exact: true })).toBeVisible();

    await page.locator('#company-manager-tagline').fill('Technology for welcoming workplaces');
    await page.locator('#company-manager-company_type').selectOption('private_company');
    const officeSection = page.locator('#company-management-offices');
    await officeSection.getByRole('button', { name: 'Add entry', exact: true }).click();
    const office = officeSection.locator('section').last();
    await office.locator('input[name$=".name"]').fill('Engineering studio');
    await office.locator('select[name$=".location_type"]').selectOption('branch');
    const country = office.getByRole('combobox', { name: 'Country', exact: true });
    await country.fill('Lithuania');
    await office.getByRole('option', { name: /^Lithuania$/ }).click();
    await office.locator('input[name$=".street"]').fill('Parko g.');
    await office.locator('input[name$=".is_public"]').check();

    await page.locator('#company-content-language').selectOption('lt');
    await page.locator('[name="translations.lt.tagline"]').fill('Kuriame svetingas darbo vietas');
    await page.locator('[name="privacy.employees_count"]').uncheck();
    const saved = responseFor(page, 'PATCH', '/api/v1/employer/company');
    await page.getByRole('button', { name: 'Save company profile', exact: true }).click();
    const { data: company } = await jsonFrom(await saved);
    expect(company.profile.tagline).toBe('Technology for welcoming workplaces');
    expect(company.profile.privacy.employees_count).toBe(false);
    expect(company.profile.translations.lt.tagline).toBe('Kuriame svetingas darbo vietas');
    expect(company.offices).toEqual(expect.arrayContaining([
        expect.objectContaining({ name: 'Engineering studio', country_code: 'LT', street: 'Parko g.', is_public: true }),
    ]));
    expect(await horizontalOverflow(page)).toBe(0);
    await page.reload();
    await expect(page.locator('#company-manager-tagline')).toHaveValue('Technology for welcoming workplaces');
    await expect(officeSection.locator('input[name$=".name"]').last()).toHaveValue('Engineering studio');
    await expect(page.locator('[name="privacy.employees_count"]')).not.toBeChecked();
});

test('employer uploads a real PDF from the company documents section', async ({ page }) => {
    await signIn(page, 'employer', '/employer/company');
    const documents = page.locator('section').filter({ has: page.getByRole('heading', { name: 'Company documents', exact: true }) }).last();
    await documents.getByRole('button', { name: 'Add document', exact: true }).click();
    await documents.getByRole('textbox').fill('Demo recruitment brochure');
    await documents.locator('input[type="file"]').setInputFiles({ name: 'brochure.pdf', mimeType: 'application/pdf', buffer: pdfDocument() });
    const saved = responseFor(page, 'POST', '/api/v1/employer/company/documents');
    await documents.locator('button[type="submit"]').click();
    await jsonFrom(await saved, 201);
    await expect(documents.getByRole('link', { name: 'Demo recruitment brochure', exact: true })).toBeVisible();
    await documents.getByRole('button', { name: 'Rename document · Demo recruitment brochure', exact: true }).click();
    const title = 'Recruitment brochure ' + Date.now();
    await documents.locator('[data-test="editable-input"]').fill(title);
    await documents.locator('[data-test="editable-save"]').click();
    await expect(documents.getByRole('link', { name: title, exact: true })).toBeVisible();
    await page.reload();
    await expect(documents.getByRole('link', { name: title, exact: true })).toBeVisible();
});
