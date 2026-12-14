import { expect, test } from '@playwright/test';
import { signIn } from './helpers';
import { anonymousJob, jsonFrom, publishFixtureVacancy, responseFor } from './employer-helpers';

async function writeBold(page, label, text) {
    const editor = page.getByRole('textbox', { name: label, exact: true });
    await editor.fill(text);
    await editor.press('ControlOrMeta+a');
    await page.locator('.form-field').filter({ has: editor }).getByRole('button', { name: 'Bold', exact: true }).click();
    await expect(editor.locator('strong')).toHaveText(text);
    return editor;
}

function localDate(days, hours = 12) {
    const date = new Date();
    date.setDate(date.getDate() + days);
    date.setHours(hours, 0, 0, 0);
    return new Date(date.getTime() - date.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
}

test('a recruitment task keeps its formatted description when completed', { tag: '@recruitment-rich-text' }, async ({ page }) => {
    const title = 'Review interview preparation materials';
    const content = 'Check the accessibility of the shared exercise.';
    await signIn(page, 'employer', '/employer/tasks');
    await page.getByRole('textbox', { name: 'Title', exact: true }).fill(title);
    await writeBold(page, 'Description', content);
    const save = responseFor(page, 'POST', '/api/v1/employer/tasks');
    await page.getByRole('button', { name: 'Save task' }).click();
    const { data: task } = await jsonFrom(await save, 201);
    expect(task.description).toBe(content);

    const row = page.getByRole('row').filter({ hasText: title });
    await expect(row.locator('.rich-text strong')).toHaveText(content);
    const completion = responseFor(page, 'PATCH', `/api/v1/employer/tasks/${task.id}`);
    await row.getByRole('button', { name: 'Complete' }).click();
    expect((await jsonFrom(await completion)).data.description_document).toEqual(task.description_document);
    await page.reload();
    await expect(row.getByText('Done', { exact: true })).toBeVisible();
    await expect(row.locator('.rich-text strong')).toHaveText(content);
});

test('interview instructions reach the candidate and the talent-pool note stays in the employer workspace', { tag: '@recruitment-rich-text' }, async ({ page, browser, request, baseURL }) => {
    const title = 'Documented interview browser vacancy';
    const preparation = 'Bring a short walkthrough of a recent project.';
    const note = 'Consider the candidate for a future platform vacancy.';
    await signIn(page, 'employer', '/employer/calendar');
    const job = await publishFixtureVacancy(page, title);
    const publicJob = await anonymousJob(request, title);

    const context = await browser.newContext({ baseURL });
    try {
        const applicant = await context.newPage();
        await signIn(applicant, 'seeker', `/jobs/${publicJob.slug}?action=apply`);
        const send = responseFor(applicant, 'POST', `/api/v1/candidate/jobs/${job.id}/apply`);
        await applicant.getByRole('checkbox', { name: 'I confirm that these details can be sent to this employer.' }).check();
        await applicant.getByRole('button', { name: 'Submit application' }).click();
        const { application } = await jsonFrom(await send, 201);

        await page.goto(`/employer/calendar?application_id=${application.id}`);
        await page.getByLabel(/Interview title/).fill(title);
        await page.getByLabel(/Meeting link/).fill('https://meet.example.test/preparation');
        await page.getByLabel(/Start/).fill(localDate(3));
        await page.getByLabel(/End/).fill(localDate(3, 13));
        const editor = await writeBold(page, 'Preparation instructions', preparation);
        const invitation = responseFor(page, 'POST', '/api/v1/employer/interviews');
        await page.getByRole('button', { name: 'Send invitation' }).click();
        const { data: interview } = await jsonFrom(await invitation, 201);
        expect(interview.instructions).toBe(preparation);
        const calendarEntry = page.getByRole('listitem').filter({ has: page.getByText(title, { exact: true }) });
        await expect(calendarEntry.locator('.rich-text strong')).toHaveText(preparation);

        await calendarEntry.getByRole('button', { name: 'Reschedule', exact: true }).click();
        await expect(editor.locator('strong')).toHaveText(preparation);
        await page.getByLabel(/Start/).fill(localDate(4));
        await page.getByLabel(/End/).fill(localDate(4, 13));
        const reschedule = responseFor(page, 'PATCH', `/api/v1/employer/interviews/${interview.id}`);
        await page.getByRole('button', { name: 'Send new time' }).click();
        expect((await jsonFrom(await reschedule)).data.instructions_document).toEqual(interview.instructions_document);
        await applicant.goto('/candidate/applications');
        const history = applicant.getByRole('listitem').filter({ has: applicant.getByRole('link', { name: title, exact: true }) });
        await history.getByText('Application details', { exact: true }).click();
        const upcoming = history.locator(`a[href="/candidate/interviews/_/interview_id/${interview.id}"]`);
        await expect(upcoming).toBeVisible();
        await upcoming.click();
        await expect(applicant).toHaveURL(`/candidate/interviews/_/interview_id/${interview.id}`);
        await expect(applicant.locator('.rich-text strong')).toHaveText(preparation);

        await page.goto('/employer/talent-pool');
        await page.getByRole('textbox', { name: 'Name', exact: true }).fill('Browser candidate list');
        const listSave = responseFor(page, 'POST', '/api/v1/employer/talent-pool');
        await page.getByRole('button', { name: 'Create list' }).click();
        const { data: list } = await jsonFrom(await listSave, 201);
        await page.getByRole('combobox', { name: 'Application', exact: true }).selectOption(String(application.id));
        await writeBold(page, 'Recruitment note', note);
        await page.locator('input[name="retain_until"]').fill(localDate(14).slice(0, 10));
        const save = responseFor(page, 'PUT', `/api/v1/employer/talent-pool/${list.id}/applications/${application.id}`);
        await page.getByRole('button', { name: 'Save applicant' }).click();
        expect((await jsonFrom(await save)).data.note).toBe(note);
        await page.reload();
        await page.getByRole('button', { name: 'Browser candidate list', exact: true }).click();
        await expect(page.locator('.rich-text strong')).toHaveText(note);
        await expect(applicant.getByText(note, { exact: true })).toHaveCount(0);
    } finally {
        await context.close();
    }
});
