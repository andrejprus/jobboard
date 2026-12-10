import { expect, test } from '@playwright/test';
import { pdfDocument, registerCandidate } from './helpers';
import { jsonFrom, responseFor } from './employer-helpers';

test('a newly registered candidate builds a profile and submits their uploaded resume', async ({ page }) => {
    test.setTimeout(75_000);
    await page.setViewportSize({ width: 390, height: 844 });
    await registerCandidate(page, 'career-lifecycle@example.test');
    await page.goto('/candidate/profile?section=professional');

    const main = page.getByRole('main');
    const press = (name) => main.getByRole('button', { name, exact: true }).click();
    const section = (name) => main.getByRole('navigation', { name: 'Profile sections' })
        .getByRole('link', { name, exact: true }).click();
    const saveEntry = async (label) => {
        const saved = responseFor(page, 'POST', '/api/v1/candidate/profile/entries');
        await press(label);
        return (await jsonFrom(await saved, 201)).data.details;
    };

    await main.getByLabel('Professional headline', { exact: true }).fill('Accessibility engineer');
    await press('Save changes');
    await expect(main.getByText('Accessibility engineer', { exact: true })).toBeVisible();

    await section('Work history');
    await press('Add position');
    await main.getByRole('textbox', { name: 'Company name', exact: true }).fill('Browser fixture studio');
    await main.getByRole('textbox', { name: 'Job title', exact: true }).fill('Frontend engineer');
    await main.getByLabel(/^Start date/).fill('2020-03-01');
    expect(await saveEntry('Save position')).toMatchObject({ company_name: 'Browser fixture studio' });

    await section('Education');
    await press('Add education record');
    await main.getByLabel(/^Institution/).fill('Fixture Institute');
    await main.getByLabel(/^Degree title/).fill('Bachelor of Arts');
    expect(await saveEntry('Save education record')).toMatchObject({ institution_name: 'Fixture Institute' });

    await section('Skills');
    await press('Add skill');
    await main.getByRole('combobox', { name: /^Professional skills/ }).fill('Laravel');
    await main.getByRole('option', { name: 'Laravel', exact: true }).click();
    await main.getByLabel(/^Proficiency/).selectOption('advanced');
    await saveEntry('Save skill');
    await expect(main.getByRole('heading', { name: 'Advanced', exact: true })).toBeVisible();

    await section('Languages');
    await press('Add language');
    await main.getByLabel(/^Language(?:\s*\*)?$/).selectOption('lt');
    await main.getByLabel(/^Overall language level/).selectOption('native');
    expect(await saveEntry('Save language')).toMatchObject({ language_code: 'lt', proficiency_level: 'native' });

    await section('My resumes');
    await press('Add resume');
    const upload = page.getByRole('dialog', { name: 'Add resume' });
    const resumeTitle = 'Accessibility engineer CV';
    await upload.getByLabel('Resume title').fill(resumeTitle);
    await upload.locator('input[type=file]').setInputFiles({
        name: 'career-resume.pdf', mimeType: 'application/pdf', buffer: pdfDocument(),
    });
    await upload.getByRole('button', { name: 'Save resume', exact: true }).click();
    await expect(main.getByRole('heading', { name: resumeTitle })).toBeVisible();

    await page.goto('/jobs');
    const vacancy = 'Platform Engineer E2E';
    await page.getByRole('searchbox', { name: 'Profession or skill' }).fill(vacancy);
    await page.getByRole('search').getByRole('button', { name: 'Search', exact: true }).click();
    const card = page.getByTestId('job-card').filter({ hasText: vacancy });
    await card.getByRole('link', { name: /view details/i }).click();
    await page.getByTestId('open-application').click();
    const application = page.getByRole('dialog', { name: 'Apply for this job' });
    const version = application.getByLabel('Submitted resume version');
    await version.selectOption({ label: `${resumeTitle} · Version 1` });
    const vacancyUrl = page.url();
    const versionId = Number(await version.inputValue());
    await application.getByRole('checkbox', { name: 'I confirm that these details can be sent to this employer.' }).check();
    const submitted = page.waitForResponse((response) =>
        response.request().method() === 'POST' && /\/api\/v1\/candidate\/jobs\/\d+\/apply$/.test(response.url()));
    await application.getByRole('button', { name: 'Submit application', exact: true }).click();
    expect((await jsonFrom(await submitted, 201)).application.resume_version_id).toBe(versionId);
    await main.getByRole('link', { name: 'See all my applications' }).click();
    await expect(main.getByTestId('candidate-application').filter({ hasText: vacancy })).toBeVisible();
    await page.goto(vacancyUrl);
    await expect(main.getByTestId('applied').getByRole('link', { name: 'See all my applications' })).toBeVisible();
    await expect(main.getByTestId('open-application')).toHaveCount(0);
});
