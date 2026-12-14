import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { chooseCountry, pdfDocument, registerCandidate, horizontalOverflow, selectInterfaceLanguage, expectPageReadyForContrast, flagAssetPattern } from './helpers';
import { jsonFrom, responseFor } from './employer-helpers';

test('a candidate maintains professional records and picks several pieces of evidence on mobile', { tag: '@candidate-professional-records' }, async ({ page }) => {
    test.setTimeout(75_000);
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
    await field('Degree title').fill('Bachelor of Arts');
    await field('Field of study').fill('Interaction design');
    await chooseCountry(main, 'Country', 'Lithuania');
    await field('Start date').fill('2023-09-01');
    await field('End date').fill('2024-06-30');
    await field('I currently study here').check();
    await expect(field('End date')).toHaveCount(0);
    expect((await save('Save education record')).details).toMatchObject({
        institution_name: 'Institute of Interface Design', degree: 'Bachelor of Arts', field_of_study: 'Interaction design',
        country_code: 'LT', end_date: null,
    });
    await expect(heading('Institute of Interface Design')).toBeVisible();
    const education = main.getByRole('listitem').filter({ hasText: 'Institute of Interface Design' });
    await expect(education.locator('img.ui-country-flag')).toHaveAttribute('src', flagAssetPattern('lt'));

    await main.getByRole('link', { name: 'Certifications', exact: true }).click();
    const pdf = { name: 'credential.pdf', mimeType: 'application/pdf', buffer: pdfDocument() };
    await button('Add certificate').click();
    const catalog = field('Certification from the catalog');
    await catalog.selectOption({ label: 'Project Management Professional (PMP)' });
    const certificationId = Number(await catalog.inputValue());
    expect(certificationId).toBeGreaterThan(0);
    await field('Certificate name').fill('Accessibility certificate');
    await field('Issuing organization').fill('Design Institute');
    await field('Issue date').fill('2024-05-01');
    await field('Expiration date').fill('2026-05-01');
    await field('Does not expire').check();
    await expect(field('Expiration date')).toHaveCount(0);
    await field('Credential ID').fill('A11Y-103');
    await field('Credential verification URL').fill('https://example.test/credentials/A11Y-103');
    await field('Certificate document').setInputFiles(pdf);
    const first = await save('Save certificate');
    expect(first.details).toMatchObject({
        certification_id: certificationId,
        does_not_expire: true, expiration_date: null, credential_id: 'A11Y-103',
        credential_url: 'https://example.test/credentials/A11Y-103',
    });
    await expect(main.getByText('Certification from the catalog · Project Management Professional (PMP)', { exact: true })).toBeVisible();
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
    await field('Project attachments').setInputFiles([{ ...pdf, name: 'scratch.pdf' }, { ...pdf, name: 'obsolete.pdf' }]);
    const replace = page.waitForEvent('filechooser');
    await button('Replace').click();
    await (await replace).setFiles([{ ...pdf, name: 'implementation.pdf' }, { ...pdf, name: 'obsolete.pdf' }]);
    await button('Remove obsolete.pdf').press('Enter');
    await expect(field('Project attachments')).toBeFocused();
    expect(await field('Project attachments').evaluate((input) => Array.from(input.files, ({ name }) => name))).toEqual(['implementation.pdf']);
    const project = await save('Save project');
    expect(project.details.visibility).toBe('private');
    expect(project.assets).toHaveLength(1);
    expect(project.assets[0].name).toBe('implementation.pdf');

    await main.getByRole('link', { name: 'Skills', exact: true }).click();
    await button('Add skill').click();
    const skill = main.getByRole('combobox', { name: /^Professional skills/ });
    await skill.focus();
    await expect(main.getByRole('listbox', { name: /^Professional skills/ }).getByRole('option').first()).toBeVisible();
    await skill.fill('Laravel');
    await main.getByRole('option', { name: 'Laravel', exact: true }).click();
    await field('Proficiency').selectOption('advanced');
    await field('Years of professional experience').fill('3.5');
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
    expect(Number(stored.details.years_of_experience)).toBe(3.5);
    expect(stored.details.related_certifications).toEqual([first.id, second.id]);
    expect(stored.details.related_portfolio_items).toEqual([project.id]);
    await expect(heading('Advanced')).toBeVisible();
    await button('Edit').click();
    await button('Remove Engineering certificate').press('Enter');
    await expect(certificates).toBeFocused();
    await expect(button('Remove Engineering certificate')).toHaveCount(0);
    await expect(button('Remove Accessibility certificate')).toBeVisible();
    await expect(main.getByRole('region', { name: 'Aistė Jonaitė', exact: true })).toBeVisible();
    await expectPageReadyForContrast(page);
    const accessibility = await new AxeBuilder({ page }).include('main')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(accessibility.violations).toEqual([]);
    await button('Cancel').click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Discard changes', exact: true }).click();
    await button('Add skill').click();
    await skill.fill('Laravel');
    await main.getByRole('option', { name: 'Laravel', exact: true }).click();
    const duplicateSkill = responseFor(page, 'POST', entries);
    await button('Save skill').click();
    expect((await jsonFrom(await duplicateSkill, 422)).errors.skill_id).toBeDefined();
    await expect(button('Remove Laravel')).toBeVisible();
    await button('Cancel').click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Discard changes', exact: true }).click();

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
    await expect(heading('Lithuanian').locator('img.ui-country-flag')).toHaveAttribute('src', flagAssetPattern('lt'));
    await expect(main.getByText('Native speaker', { exact: true })).toBeVisible();
    await expect(main.getByText('C1', { exact: true })).toBeVisible();
    await button('Add language').click();
    await field('Language').selectOption('lt');
    await field('Overall language level').selectOption('A1');
    const duplicateLanguage = responseFor(page, 'POST', entries);
    await button('Save language').click();
    expect((await jsonFrom(await duplicateLanguage, 422)).errors.language_code).toBeDefined();
    await expect(field('Language')).toHaveValue('lt');
    await page.setViewportSize({ width: 320, height: 844 });
    expect(await horizontalOverflow(page)).toBe(0);
    await button('Cancel').click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Discard changes', exact: true }).click();
    await selectInterfaceLanguage(page.getByTestId('interface-language'), 'lt');
    await expect(main.getByText('Gimtoji kalba', { exact: true })).toBeVisible();
    await expect(main.getByText('C1', { exact: true })).toBeVisible();
});
