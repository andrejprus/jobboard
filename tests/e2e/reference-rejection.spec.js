import { expect, test } from '@playwright/test';
import { signIn } from './helpers';
import { anonymousJob, audienceGet, jsonFrom, publishFixtureVacancy, responseFor } from './employer-helpers';

test('a recruiter selects a shared rejection reason and sees it in private history', async ({ page, browser, request, baseURL }) => {
    const title = 'Rejection catalog browser vacancy';
    await signIn(page, 'employer', '/employer/jobs/new');
    const job = await publishFixtureVacancy(page, title);
    const published = await anonymousJob(request, title);
    const candidate = await browser.newContext({ baseURL });
    try {
        const applicant = await candidate.newPage();
        await signIn(applicant, 'seeker', `/jobs/${published.slug}?action=apply`);
        const send = responseFor(applicant, 'POST', `/api/v1/candidate/jobs/${job.id}/apply`);
        await applicant.getByRole('checkbox', { name: 'I confirm that these details can be sent to this employer.' }).check();
        await applicant.getByRole('button', { name: 'Submit application' }).click();
        const { application } = await jsonFrom(await send, 201);

        await page.goto(`/employer/applications/${application.id}`);
        const selection = page.getByRole('combobox', { name: 'Stage', exact: true });
        await selection.selectOption({ label: 'Rejected' });
        await page.locator('#rejection-reason').selectOption('position_filled');
        const moved = responseFor(page, 'PATCH', `/api/v1/employer/applications/${application.id}/stage`);
        await page.getByRole('button', { name: 'Update stage' }).click();
        expect((await moved).ok()).toBe(true);

        const history = page.locator('section').filter({ has: page.getByRole('heading', { name: 'Stage history' }) });
        await expect(history.getByText('Position filled', { exact: false })).toBeVisible();
        const { data: detail } = await jsonFrom(await audienceGet(page, `/api/v1/employer/applications/${application.id}`));
        expect(detail.history[0].closing_reason_code).toBe('position_filled');
        await applicant.goto('/candidate/applications');
        await expect(applicant.getByText(title, { exact: true })).toBeVisible();
        await expect(applicant.getByText('Position filled', { exact: false })).toHaveCount(0);
    } finally {
        await candidate.close();
    }
});
