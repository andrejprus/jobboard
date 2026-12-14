import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { expectPageReadyForContrast, currentAccount, sessionHeaders, signIn } from './helpers';
import { anonymousJob, jsonFrom, publishFixtureVacancy, responseFor } from './employer-helpers';

async function enterBold(scope, label, content) {
    const textbox = scope.getByRole('textbox', { name: label, exact: true });
    await textbox.fill(content);
    await textbox.press('ControlOrMeta+a');
    await scope.getByRole('button', { name: 'Bold', exact: true }).click();
    await expect(textbox.locator('strong')).toHaveText(content);
}

test('a formatted cover letter is shared with the hiring team and formatted assessments stay private', async ({ page, browser, request, baseURL }) => {
    const vacancy = 'Formatted Application Browser Vacancy';
    const letter = 'Experience with accessible editing tools';
    const note = 'Private follow-up about accessibility checks';
    const comment = 'Practical example matched the rubric';
    await signIn(page, 'employer', '/employer/pipeline');
    const job = await publishFixtureVacancy(page, vacancy, {
        screening_questions: [
            { id: 'travel', label: 'Can you travel?', type: 'boolean', required: true },
            { id: 'experience', label: 'Years of interface experience', type: 'number', required: true, min: 0, max: 10 },
            { id: 'areas', label: 'Areas of experience', type: 'multiple', required: true, choices: ['Testing', 'Localization', 'Research'] },
        ],
    });
    const published = await anonymousJob(request, vacancy);

    const applicantContext = await browser.newContext({ baseURL, viewport: { width: 390, height: 844 } });
    try {
        const applicant = await applicantContext.newPage();
        await signIn(applicant, 'seeker', `/jobs/${published.slug}?action=apply`);
        const applicantName = (await currentAccount(applicant)).name;
        await enterBold(applicant, 'Cover letter (optional)', letter);
        const dialog = applicant.getByRole('dialog', { name: 'Apply for this job' });
        await dialog.getByLabel('Can you travel?').selectOption('0');
        await dialog.getByLabel('Years of interface experience').fill('4.5');
        await dialog.getByLabel('Areas of experience').selectOption(['Testing', 'Localization']);
        await applicant.getByRole('checkbox', { name: 'I confirm that these details can be sent to this employer.' }).check();
        const path = `/api/v1/candidate/jobs/${job.id}/apply`;
        const url = `**${path}`;
        const issue = 'The employer updated the questionnaire.';
        let attempts = 0;
        await applicant.route(url, async (route) => {
            attempts += 1;
            await route.fulfill({ status: 422, json: { message: issue, errors: { screening_answers: [issue] } } });
        });
        const rejected = responseFor(applicant, 'POST', path);
        const submit = dialog.getByRole('button', { name: 'Submit application' });
        await submit.evaluate((button) => {
            button.click();
            button.click();
        });
        const invalid = await rejected;
        expect(invalid.status()).toBe(422);
        expect(attempts).toBe(1);
        const questions = dialog.getByRole('group', { name: 'Screening questions' });
        await expect(questions.getByText(issue, { exact: true })).toBeVisible();
        await dialog.getByRole('button', { name: issue, exact: true }).press('Enter');
        await expect(questions).toBeFocused();
        await expect(dialog.getByLabel('Can you travel?')).toHaveValue('0');
        await expect(dialog.getByRole('textbox', { name: 'Cover letter (optional)', exact: true })).toHaveText(letter);
        await applicant.unroute(url);

        const sent = responseFor(applicant, 'POST', path);
        await submit.click();
        const success = await sent;
        expect(success.request().headers()['idempotency-key']).toBe(invalid.request().headers()['idempotency-key']);
        const { application } = await jsonFrom(success, 201);
        expect(application.cover_letter).toBe(letter);
        expect(application.answers).toEqual(expect.arrayContaining([
            expect.objectContaining({ id: 'travel', answer: false }),
            expect.objectContaining({ id: 'experience', answer: 4.5 }),
            expect.objectContaining({ id: 'areas', answer: ['Testing', 'Localization'] }),
        ]));

        const starts = Date.now() + 14 * 86400000;
        const { value: csrf } = (await page.context().cookies()).find(({ name }) => name === 'XSRF-TOKEN');
        await jsonFrom(await page.request.post('/api/v1/employer/interviews', {
            headers: { ...sessionHeaders(page), 'X-XSRF-TOKEN': decodeURIComponent(csrf) },
            data: {
                application_id: application.id, format: 'remote', location: 'https://meeting.example/pipeline',
                starts_at: new Date(starts).toISOString(), ends_at: new Date(starts + 3600000).toISOString(),
            },
        }), 201);

        await page.goto(`/employer/applications/${application.id}`);
        await expect(page.locator('strong', { hasText: letter })).toBeVisible();
        await enterBold(page, 'New note', note);
        const noteCreated = responseFor(page, 'POST', `/api/v1/employer/applications/${application.id}/notes`);
        await page.getByRole('button', { name: 'Add note', exact: true }).click();
        await jsonFrom(await noteCreated, 201);
        await expect(page.locator('strong', { hasText: note })).toBeVisible();

        await page.getByRole('button', { name: 'Add template', exact: true }).click();
        await page.getByLabel('Template name').fill('Formatted feedback rubric');
        await page.getByLabel('Criteria (one per line)').fill('Accessibility');
        await page.getByRole('button', { name: 'Save template' }).click();
        const criterion = page.getByRole('group', { name: 'Accessibility', exact: true });
        await enterBold(criterion, 'Comment', comment);
        const scoreSaved = responseFor(page, 'PUT', `/api/v1/employer/applications/${application.id}/scorecards`);
        await page.getByRole('button', { name: 'Save assessment' }).click();
        await jsonFrom(await scoreSaved);
        await page.reload();
        await expect(page.locator('strong', { hasText: comment })).toBeVisible();
        await expect(page.locator('strong', { hasText: note })).toBeVisible();

        await page.goto(`/employer/pipeline?job_id=${job.id}&view=table`);
        await page.getByRole('button', { name: applicantName, exact: true }).click();
        const preview = page.getByRole('dialog', { name: applicantName });
        await expect(preview.locator('strong', { hasText: letter })).toBeVisible();
        await expect(preview.getByText('Areas of experience', { exact: true })).toBeVisible();
        await expect(preview.getByText('Invitation pending', { exact: true })).toBeVisible();
        await expect(preview.locator('strong', { hasText: note })).toBeVisible();
        await page.keyboard.press('Escape');

        await applicant.goto('/candidate/applications');
        const applicationCard = applicant.getByRole('listitem').filter({ has: applicant.getByRole('link', { name: vacancy, exact: true }) });
        await expect(applicationCard.getByTestId('status-badge')).toHaveText('Submitted');
        await expect(applicationCard.getByText('Applied on', { exact: true })).toBeVisible();
        await expect(applicationCard.getByText('Last update', { exact: true })).toBeVisible();
        await applicationCard.getByText('Application details', { exact: true }).click();
        await expect(applicationCard.locator('strong', { hasText: letter })).toBeVisible();
        const timeline = applicationCard.getByRole('list', { name: 'Status history' });
        await expect(timeline.getByText('Viewed', { exact: true })).toBeVisible();
        await expect(timeline.getByText('Submitted', { exact: true })).toBeVisible();
        await expect(applicant.getByText(note, { exact: true })).toHaveCount(0);
        await expect(applicant.getByText(comment, { exact: true })).toHaveCount(0);
        await expectPageReadyForContrast(applicant);
        const audit = await new AxeBuilder({ page: applicant }).include('[data-test="candidate-application"]')
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
        expect(audit.violations).toEqual([]);

        await applicationCard.getByRole('button', { name: 'Withdraw application' }).click();
        const withdrawn = responseFor(applicant, 'PATCH', `/api/v1/candidate/applications/${application.id}/withdraw`);
        await applicant.getByRole('alertdialog').getByRole('button', { name: 'Confirm withdrawal' }).click();
        await jsonFrom(await withdrawn);
        await expect(timeline.getByText('Withdrawn', { exact: true })).toBeVisible();
        await expect(applicationCard.getByRole('button', { name: 'Withdraw application' })).toHaveCount(0);

        await page.reload();
        const withdrawnRow = page.getByRole('table', { name: 'Recruitment pipeline' }).getByRole('row').filter({ hasText: applicantName });
        await expect(withdrawnRow.getByText('Withdrawn', { exact: true })).toBeVisible();
        await expect(withdrawnRow.getByRole('combobox', { name: /Update stage/ })).toHaveCount(0);
    } finally {
        await applicantContext.close();
    }
});
