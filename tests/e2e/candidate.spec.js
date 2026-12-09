import { expect, test } from '@playwright/test';
import { pdfDocument, signIn } from './helpers';

test('candidate settings offer a language preference and no time zone controls', async ({ page }) => {
    await signIn(page, 'seeker', '/candidate/settings');
    await expect(page.getByRole('heading', { name: 'Account settings' })).toBeVisible();
    await expect(page.getByLabel('Preferred language')).toBeVisible();
    await expect(page.getByText(/time zone|timezone|Europe\/Vilnius/i)).toHaveCount(0);
    await expect(page.locator('[name="timezone"], #timezone')).toHaveCount(0);
});

test('job search applies a category and shows actual matching vacancies', async ({ page }) => {
    await page.goto('/jobs');
    const list = await page.request.get('/api/v1/public/jobs?search=Platform%20Engineer%20E2E');
    const [job] = (await list.json()).data;
    await page.getByLabel('Search').fill('Platform Engineer E2E');
    await page.getByLabel('Category').selectOption({ label: job.category });
    await expect(page.getByRole('heading', { name: job.title })).toBeVisible();
    await expect(page.getByRole('link', { name: /view details/i })).toHaveCount(1);
});

test('publishes the selected resume version in a candidate application', async ({ page }) => {
    await signIn(page, 'seeker', '/candidate/resumes');
    await page.getByRole('button', { name: 'Add resume' }).click();
    await page.getByLabel('Resume title').fill('Platform engineering CV');
    await page.locator('form input[type=file]').setInputFiles({ name: 'resume.pdf', mimeType: 'application/pdf', buffer: pdfDocument() });
    await page.getByRole('button', { name: 'Save resume' }).click();
    await expect(page.getByRole('heading', { name: 'Platform engineering CV' })).toBeVisible();
    await page.getByRole('button', { name: 'New version', exact: true }).click();
    await page.locator('form input[type=file]').setInputFiles({ name: 'resume-updated.pdf', mimeType: 'application/pdf', buffer: pdfDocument() });
    await page.getByRole('button', { name: 'Save resume' }).click();
    await expect(page.getByText('Version 2', { exact: true })).toBeVisible();

    const jobs = await page.request.get('/api/v1/public/jobs?search=Platform%20Engineer%20E2E');
    const [job] = (await jobs.json()).data;
    await page.goto(`/jobs/${job.slug}`);
    const picker = page.getByLabel('Submitted resume version');
    await picker.selectOption({ label: 'Platform engineering CV · Version 2' });
    const selected = Number(await picker.inputValue());
    const send = page.waitForResponse((response) => response.url().endsWith(`/api/v1/candidate/jobs/${job.id}/apply`));
    await page.getByRole('button', { name: 'Submit application' }).click();
    const response = await send;
    expect(response.status()).toBe(201);
    expect((await response.json()).application.resume_version_id).toBe(selected);
    await page.getByRole('link', { name: 'See all my applications' }).click();
    await expect(page).toHaveURL('/candidate/applications');
    await expect(page.getByText('Platform Engineer E2E').first()).toBeVisible();
});

test('slow and offline search renders loading and retry states', async ({ page, context }) => {
    await page.goto('/jobs');
    await expect(page.getByLabel('Search')).toBeVisible();
    await expect(page.getByText('Loading jobs...')).toBeHidden();
    let release;
    const holdRequest = new Promise((resolve) => { release = resolve; });
    await page.route(/\/api\/jobs\?.*search=Platform/, async (route) => {
        await holdRequest;
        await route.continue();
    });
    await page.getByLabel('Search').fill('Platform');
    await expect(page.getByText('Loading jobs...')).toBeVisible();
    release();
    await expect(page.getByText('Loading jobs...')).toBeHidden();
    await context.setOffline(true);
    await page.getByLabel('Search').fill('Platform failure');
    await expect(page.getByRole('button', { name: /try again/i })).toBeVisible();
    await context.setOffline(false);
    await page.getByRole('button', { name: /try again/i }).click();
    await expect(page.getByRole('button', { name: /try again/i })).toBeHidden();
});
