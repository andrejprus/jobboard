import { openJobPicker, applyJobPicker } from './job-picker.js';
import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { pdfDocument, signIn, horizontalOverflow } from './helpers';
import { pageAddress } from './page-address';

test('candidate settings offer a language preference and no time zone controls', async ({ page }) => {
    await signIn(page, 'seeker', '/candidate/settings');
    await expect(page.getByRole('heading', { name: 'Account settings' })).toBeVisible();
    await expect(page.getByLabel('Preferred language')).toBeVisible();
    await expect(page.getByText(/time zone|timezone|Europe\/Vilnius/i)).toHaveCount(0);
    await expect(page.locator('[name="timezone"], #timezone')).toHaveCount(0);
    const locale = page.getByLabel('Preferred language');
    const changed = await locale.inputValue() === 'lt' ? 'en' : 'lt';
    await locale.selectOption(changed);
    const back = page.getByTestId('back-to-site').first();
    await back.click();
    const prompt = page.getByRole('alertdialog', { name: 'Discard changes?' });
    await expect(prompt.getByRole('button', { name: 'Cancel' })).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(locale).toHaveValue(changed);
    await back.click();
    await prompt.getByRole('button', { name: 'Discard changes' }).click();
    await expect(page).toHaveURL('/');
});

test('job search applies a category and shows actual matching vacancies', async ({ page }) => {
    await page.goto('/jobs');
    const list = await page.request.get('/api/v1/public/jobs?search=Platform%20Engineer%20E2E');
    const [job] = (await list.json()).data;
    await page.getByRole('searchbox', { name: 'Profession or skill' }).fill('Platform Engineer E2E');
    await page.getByRole('search').getByRole('button', { name: 'Search', exact: true }).click();
    const dialog = await openJobPicker(page, page.locator('#category'));
    await dialog.getByRole('searchbox').fill(job.category);
    await dialog.getByRole('checkbox', { name: job.category, exact: true }).check();
    await applyJobPicker(dialog);
    await expect.poll(() => pageAddress(page.url()).searchParams.getAll('category_ids[]')).toEqual([String(job.category_id)]);
    await expect(page.getByRole('heading', { name: job.title })).toBeVisible();
    await expect(page.getByRole('link', { name: /view details/i })).toHaveCount(1);
});

test('keeps favorite and application state visible on shared vacancy cards', async ({ page }) => {
    await signIn(page, 'seeker', '/candidate/resumes');
    await page.getByRole('button', { name: 'Add resume' }).click();
    await page.getByLabel('Resume title').fill('Platform engineering CV');
    await page.locator('form input[type=file]').setInputFiles({ name: 'resume.pdf', mimeType: 'application/pdf', buffer: pdfDocument() });
    await page.getByRole('button', { name: 'Save resume' }).click();
    const resume = page.getByRole('listitem').filter({ has: page.getByRole('heading', { name: 'Platform engineering CV' }) });
    await expect(resume).toBeVisible();
    await resume.getByRole('button', { name: 'New version', exact: true }).click();
    await page.locator('form input[type=file]').setInputFiles({ name: 'resume-updated.pdf', mimeType: 'application/pdf', buffer: pdfDocument() });
    await page.getByRole('button', { name: 'Save resume' }).click();
    await expect(resume.getByText('Version 2', { exact: true })).toBeVisible();

    const jobs = await page.request.get('/api/v1/public/jobs?search=Platform%20Engineer%20E2E');
    const [job] = (await jobs.json()).data;
    await page.setViewportSize({ width: 390, height: 850 });
    await page.goto('/candidate/jobs?q=Platform+Engineer+E2E');
    const card = page.getByTestId('job-card').filter({ hasText: job.title });
    for (const text of ['Verified', 'Vilnius', 'Hybrid', 'Monthly', 'Gross', 'Senior', 'Laravel', 'Build accessible hiring tools.', 'New']) {
        await expect(card.getByText(text, { exact: text !== 'Monthly' && text !== 'Gross' })).toBeVisible();
    }
    const save = card.getByRole('button', { name: /^Save to favorites/ });
    await expect(save).toBeEnabled();
    await save.focus();
    await page.keyboard.press('Enter');
    await expect(card.getByRole('button', { name: /^Remove from favorites/ })).toHaveAttribute('aria-pressed', 'true');
    await card.getByRole('link', { name: 'Apply', exact: true }).click();
    await expect(page).toHaveURL(`/jobs/${job.slug}/_/action/apply`);
    const dialog = page.getByRole('dialog', { name: 'Apply for this job' });
    await expect(dialog.getByRole('heading', { level: 3 })).toBeFocused();
    await expect(dialog.getByRole('heading', { level: 3 })).toContainText(job.company.name);
    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
    await expect(page.getByTestId('apply-panel')).toBeFocused();
    await page.getByTestId('open-application').click();
    const picker = dialog.getByLabel('Submitted resume version');
    await picker.selectOption({ label: 'Platform engineering CV · Version 2' });
    const confirmation = dialog.getByRole('checkbox', { name: 'I confirm that these details can be sent to this employer.' });
    await expect(confirmation).toHaveAccessibleDescription(new RegExp(job.company.name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')));
    await dialog.getByRole('button', { name: 'Submit application' }).click();
    await expect(confirmation).toBeFocused();
    await confirmation.check();
    const formAudit = await new AxeBuilder({ page }).include('dialog')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(formAudit.violations).toEqual([]);
    const selected = Number(await picker.inputValue());
    const send = page.waitForResponse((response) => response.url().endsWith(`/api/v1/candidate/jobs/${job.id}/apply`));
    await dialog.getByRole('button', { name: 'Submit application' }).click();
    const response = await send;
    expect(response.status()).toBe(201);
    expect(response.request().headers()['idempotency-key']).toBeTruthy();
    expect((await response.json()).application.resume_version_id).toBe(selected);
    await page.getByRole('link', { name: 'See all my applications' }).click();
    await expect(page).toHaveURL('/candidate/applications');
    await expect(page.getByText('Platform Engineer E2E').first()).toBeVisible();

    await page.goto('/candidate/favorites');
    await expect(card.getByTestId('job-application-status')).toContainText('Pending');
    await expect(card.getByRole('link', { name: 'View application' })).toBeVisible();
    const audit = await new AxeBuilder({ page }).include('[data-test="job-card"]')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(audit.violations).toEqual([]);
    expect(await horizontalOverflow(page)).toBe(0);

    const stateRequests = [];
    const recordStateRequest = (request) => {
        if (new URL(request.url()).pathname === '/api/v1/candidate/jobs/card-states') stateRequests.push(request.url());
    };
    page.on('request', recordStateRequest);
    await page.goto('/candidate');
    await expect(card.getByTestId('job-application-status')).toContainText('Pending');
    await expect(card.getByRole('button', { name: /^Remove from favorites/ })).toBeEnabled();
    expect(stateRequests).toHaveLength(1);
    page.off('request', recordStateRequest);

    await page.getByRole('main').getByRole('link', { name: /Active applications/ }).click();
    await expect(page).toHaveURL('/candidate/applications/_/status_group/active');
    const historyEntry = page.getByTestId('candidate-application').filter({ hasText: job.title });
    await expect(historyEntry.getByText(job.company.name)).toBeVisible();
    await expect(historyEntry.getByText('Last update')).toBeVisible();
    await expect(historyEntry.getByRole('button', { name: 'Withdraw application' })).toBeEnabled();

    await page.goto(`/companies/${job.company.slug}`);
    await page.getByRole('tab', { name: 'Open vacancies' }).click();
    await expect(page.getByRole('tabpanel', { name: 'Open vacancies' })).toBeVisible();
    await expect(card.getByTestId('job-application-status')).toContainText('Pending');
    await expect(card.getByRole('button', { name: /^Remove from favorites/ })).toBeEnabled();
    await card.getByRole('button', { name: /^Remove from favorites/ }).click();
    await expect(card.getByRole('button', { name: /^Save to favorites/ })).toBeEnabled();

    await page.goto('/candidate/recommendations');
    await expect(page.getByTestId('job-card').first()).toBeVisible();
    await expect(page.getByTestId('job-card').first().getByRole('button', { name: /^Save to favorites/ })).toBeEnabled();
});

test('slow and offline search renders loading and retry states', async ({ page, context }) => {
    await page.goto('/jobs');
    await expect(page.getByRole('searchbox', { name: 'Profession or skill' })).toBeVisible();
    await expect(page.getByText('Loading jobs...')).toBeHidden();
    let release;
    const holdRequest = new Promise((resolve) => { release = resolve; });
    await page.route(/\/api\/jobs\?.*q=Platform/, async (route) => {
        await holdRequest;
        await route.continue();
    });
    await page.getByRole('searchbox', { name: 'Profession or skill' }).fill('Platform');
    await page.getByRole('search').getByRole('button', { name: 'Search', exact: true }).click();
    await expect(page.getByText('Loading jobs...')).toBeVisible();
    release();
    await expect(page.getByText('Loading jobs...')).toBeHidden();
    await context.setOffline(true);
    await page.getByRole('searchbox', { name: 'Profession or skill' }).fill('Platform failure');
    await page.getByRole('search').getByRole('button', { name: 'Search', exact: true }).click();
    await expect(page.locator('[data-state="offline"]')).toBeVisible();
    await expect(page.getByRole('button', { name: /try again/i })).toBeVisible();
    await context.setOffline(false);
    await page.getByRole('button', { name: /try again/i }).click();
    await expect(page.getByRole('button', { name: /try again/i })).toBeHidden();
});
