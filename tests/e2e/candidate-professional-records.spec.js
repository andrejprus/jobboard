import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { chooseCountry, pdfDocument, registerCandidate } from './helpers';
import { jsonFrom, responseFor } from './employer-helpers';

test('a candidate maintains professional records and picks several pieces of evidence on mobile', { tag: '@candidate-professional-records' }, async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await registerCandidate(page, 'professional-records@example.test');
    await page.goto('/candidate/profile?section=education');
    const main = page.getByRole('main');
    const field = (name) => main.getByLabel(new RegExp(`^${name}(?:\\s*\\*)?$`));
    const button = (name) => main.getByRole('button', { name, exact: true });
    const heading = (name) => main.getByRole('heading', { name, exact: true });
    const entries = '/api/v1/candidate/profile/entries';

    async function save(label) {
        const response = responseFor(page, 'POST', entries);
        await button(label).click();
        return (await jsonFrom(await response, 201)).data;
    }

    await button('Add education record').click();
    await expect(field('Institution')).toHaveAttribute('maxlength', '200');
    await field('Institution').fill('Institute of Interface Design');
    await field('Field of study').fill('Interaction design');
    await field('Start date').fill('2023-09-01');
    await field('End date').fill('2024-06-30');
    await field('I currently study here').check();
    await expect(field('End date')).toHaveCount(0);
    expect((await save('Save education record')).details).toMatchObject({
        institution_name: 'Institute of Interface Design', field_of_study: 'Interaction design', end_date: null,
    });
    await expect(heading('Institute of Interface Design')).toBeVisible();

    await main.getByRole('link', { name: 'Certifications', exact: true }).click();
    const pdf = { name: 'credential.pdf', mimeType: 'application/pdf', buffer: pdfDocument() };
    await button('Add certificate').click();
    await field('Certificate name').fill('Accessibility certificate');
    await field('Issuing organization').fill('Design Institute');
    await field('Issue date').fill('2024-05-01');
    await field('Does not expire').check();
    await field('Certificate document').setInputFiles(pdf);
    const first = await save('Save certificate');
    expect(first.details.does_not_expire).toBe(true);
    const download = page.waitForEvent('download');
    await main.getByRole('link', { name: 'Download certificate' }).click();
    expect((await download).suggestedFilename()).toBe('credential.pdf');
    await button('Add certificate').click();
    await field('Certificate name').fill('Engineering certificate');
    await field('Issuing organization').fill('Design Institute');
    const second = await save('Save certificate');

    await main.getByRole('link', { name: 'Portfolio', exact: true }).click();
    await button('Add project').click();
    await field('Project title').fill('Accessible hiring portal');
    await field('Project attachments').setInputFiles({ ...pdf, name: 'implementation.pdf' });
    const project = await save('Save project');
    expect(project.details.visibility).toBe('private');
    expect(project.assets[0].name).toBe('implementation.pdf');

    await main.getByRole('link', { name: 'Skills', exact: true }).click();
    await button('Add skill').click();
    const skill = main.getByRole('combobox', { name: /^Professional skills/ });
    await skill.fill('Laravel');
    await main.getByRole('option', { name: 'Laravel', exact: true }).click();
    await field('Proficiency').selectOption('advanced');
    const certificates = main.getByRole('combobox', { name: 'Supporting certificates', exact: true });
    await certificates.fill('Accessibility');
    await expect(main.getByRole('option', { name: 'Accessibility certificate', exact: true })).toBeVisible();
    await certificates.press('ArrowDown');
    await certificates.press('Enter');
    await expect(button('Remove Accessibility certificate')).toBeVisible();
    await certificates.fill('Engineering');
    await main.getByRole('option', { name: 'Engineering certificate', exact: true }).click();
    await chooseCountry(main, 'Supporting portfolio projects', 'Accessible hiring portal');
    const stored = await save('Save skill');
    expect(stored.details.related_certifications).toEqual([first.id, second.id]);
    expect(stored.details.related_portfolio_items).toEqual([project.id]);
    await button('Edit').click();
    await expect(button('Remove Engineering certificate')).toBeVisible();
    const accessibility = await new AxeBuilder({ page }).include('main')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(accessibility.violations).toEqual([]);
    await button('Cancel').click();

    await main.getByRole('link', { name: 'Languages', exact: true }).click();
    await button('Add language').click();
    await field('Language').selectOption('lt');
    await field('Overall language level').selectOption('native');
    await field('Writing').selectOption('C1');
    await chooseCountry(main, 'Linked certificate', 'Engineering certificate');
    const language = await save('Save language');
    expect(language.details).toMatchObject({ language_code: 'lt', proficiency_level: 'native', writing_level: 'C1', certificate_id: second.id });
    await page.reload();
    await expect(heading('Lithuanian')).toBeVisible();
    await expect(main.getByText('C1', { exact: true })).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(390);
});
