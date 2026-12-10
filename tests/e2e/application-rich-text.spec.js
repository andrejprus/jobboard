import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { signIn } from './helpers';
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
    const job = await publishFixtureVacancy(page, vacancy);
    const published = await anonymousJob(request, vacancy);

    const applicantContext = await browser.newContext({ baseURL, viewport: { width: 390, height: 844 } });
    try {
        const applicant = await applicantContext.newPage();
        await signIn(applicant, 'seeker', `/jobs/${published.slug}#apply`);
        await enterBold(applicant, 'Cover letter (optional)', letter);
        const sent = responseFor(applicant, 'POST', `/api/v1/candidate/jobs/${job.id}/apply`);
        await applicant.getByRole('checkbox', { name: 'I confirm that these details can be sent to this employer.' }).check();
        await applicant.getByRole('button', { name: 'Submit application' }).click();
        const { application } = await jsonFrom(await sent, 201);
        expect(application.cover_letter).toBe(letter);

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
        const audit = await new AxeBuilder({ page: applicant }).include('[data-test="candidate-application"]')
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
        expect(audit.violations).toEqual([]);

        await applicationCard.getByRole('button', { name: 'Withdraw application' }).click();
        const withdrawn = responseFor(applicant, 'PATCH', `/api/v1/candidate/applications/${application.id}/withdraw`);
        await applicant.getByRole('alertdialog').getByRole('button', { name: 'Confirm withdrawal' }).click();
        await jsonFrom(await withdrawn);
        await expect(timeline.getByText('Withdrawn', { exact: true })).toBeVisible();
        await expect(applicationCard.getByRole('button', { name: 'Withdraw application' })).toHaveCount(0);
    } finally {
        await applicantContext.close();
    }
});
